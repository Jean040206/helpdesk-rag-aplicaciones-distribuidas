// Prueba E2E de flujos críticos de HelpDesk RAG (U3, F3.4).
//
// Usa Playwright Core con el Chrome/Edge instalado en el sistema (no descarga
// navegadores) y un servidor local que imita la respuesta JSON de Gemini, de
// modo que la prueba sea determinista y no consuma cuota ni API real.
//
// Requisitos: PHP, MySQL/MariaDB local activo, dependencias Composer y npm
// instaladas. Ejecutar con: npm run e2e

import assert from 'node:assert/strict';
import { spawn, spawnSync } from 'node:child_process';
import fs from 'node:fs';
import http from 'node:http';
import path from 'node:path';
import process from 'node:process';
import { fileURLToPath } from 'node:url';
import { chromium } from 'playwright-core';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const raiz = path.resolve(__dirname, '..');
const dirEvidencias = path.join(raiz, 'docs', 'evidencias', 'e2e');
const archivoReporte = path.join(dirEvidencias, 'resultados_e2e.json');
const baseDatos = process.env.E2E_DB_DATABASE || 'helpdesk_rag_db_e2e';

fs.mkdirSync(dirEvidencias, { recursive: true });

const pasos = [];
let servidorApp = null;
let servidorStub = null;
let navegador = null;
let stubLlamadas = 0;
const inicio = Date.now();

function registrarPaso(nombre) {
    pasos.push({ paso: nombre, hora: new Date().toISOString() });
    console.log(`[E2E] ${nombre}`);
}

function dormir(ms) {
    return new Promise((resolve) => setTimeout(resolve, ms));
}

function envArchivo(rutaEnv) {
    const valores = {};

    if (!fs.existsSync(rutaEnv)) {
        return valores;
    }

    for (const linea of fs.readFileSync(rutaEnv, 'utf8').split(/\r?\n/)) {
        const coincidencia = linea.match(/^([A-Z0-9_]+)=(.*)$/);

        if (coincidencia) {
            valores[coincidencia[1]] = coincidencia[2].trim().replace(/^["']|["']$/g, '');
        }
    }

    return valores;
}

function ejecutar(comando, args, env, descripcion) {
    const resultado = spawnSync(comando, args, {
        cwd: raiz,
        env,
        encoding: 'utf8',
        timeout: 180000,
        shell: process.platform === 'win32',
    });

    if (resultado.status !== 0) {
        throw new Error(
            `${descripcion} falló (código ${resultado.status}).\nSTDOUT:\n${resultado.stdout || ''}\nSTDERR:\n${resultado.stderr || ''}`
        );
    }

    return resultado.stdout || '';
}

function rutaNavegador() {
    const candidatos = [
        process.env.CHROME_PATH,
        'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe',
        'C:\\Program Files (x86)\\Google\\Chrome\\Application\\chrome.exe',
        'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe',
        'C:\\Program Files\\Microsoft\\Edge\\Application\\msedge.exe',
        '/usr/bin/google-chrome',
        '/usr/bin/chromium',
        '/usr/bin/chromium-browser',
    ].filter(Boolean);

    for (const candidato of candidatos) {
        if (fs.existsSync(candidato)) {
            return candidato;
        }
    }

    throw new Error('No se encontró Chrome ni Edge. Defina CHROME_PATH.');
}

function puertoLibre() {
    return new Promise((resolve, reject) => {
        const sonda = http.createServer();
        sonda.once('error', reject);
        sonda.listen(0, '127.0.0.1', () => {
            const { port } = sonda.address();
            sonda.close(() => resolve(port));
        });
    });
}

function iniciarStubGemini(puerto) {
    const respuestaJson = {
        servicio_sugerido: 'Redes y Conectividad',
        categoria_sugerida: 'Caída de Conectividad / Sin Internet',
        prioridad_sugerida: 'Alta',
        posible_causa: 'Conflicto de dirección IP en la red de oficina.',
        solucion_recomendada: '1. Ejecutar ipconfig /release y ipconfig /renew.\n2. Validar el enlace en la roseta y el switch.\n3. Confirmar la VLAN asignada al puerto.',
        confianza: 88,
        articulos_relevantes: ['KB-2026-003'],
    };

    servidorStub = http.createServer((req, res) => {
        if (req.method !== 'POST' || !req.url.includes(':generateContent')) {
            res.writeHead(404, { 'Content-Type': 'application/json' });
            res.end(JSON.stringify({ error: { message: 'Ruta no simulada' } }));

            return;
        }

        let cuerpo = '';
        req.on('data', (trozo) => { cuerpo += trozo; });
        req.on('end', () => {
            stubLlamadas++;
            res.writeHead(200, { 'Content-Type': 'application/json' });
            res.end(JSON.stringify({
                candidates: [{
                    content: {
                        parts: [{ text: JSON.stringify(respuestaJson) }],
                    },
                }],
                usageMetadata: {
                    promptTokenCount: 120,
                    candidatesTokenCount: 90,
                },
                modelVersion: 'gemini-e2e-stub',
            }));
        });
    });

    return new Promise((resolve, reject) => {
        servidorStub.once('error', reject);
        servidorStub.listen(puerto, '127.0.0.1', resolve);
    });
}

async function esperarServidor(url, intentos = 80) {
    for (let i = 0; i < intentos; i++) {
        try {
            const respuesta = await fetch(url, { redirect: 'manual' });

            if (respuesta.status < 500) {
                return;
            }
        } catch {
            // El servidor aún no acepta conexiones.
        }

        await dormir(350);
    }

    throw new Error(`El servidor no respondió a tiempo en ${url}`);
}

async function textoVisible(page, texto, timeout = 15000) {
    await page.getByText(texto, { exact: false }).first().waitFor({ state: 'visible', timeout });
}

async function seleccionarPorTexto(page, selector, texto) {
    const valor = await page.locator(`${selector} option`).evaluateAll(
        (opciones, fragmento) => {
            const encontrada = opciones.find((opcion) => !opcion.disabled && (opcion.textContent || '').includes(fragmento));

            return encontrada ? encontrada.value : null;
        },
        texto
    );

    assert.ok(valor, `No se encontró la opción «${texto}» en ${selector}`);
    await page.selectOption(selector, valor);
}

async function iniciarSesion(page, baseUrl, email) {
    await page.goto(`${baseUrl}/login`, { waitUntil: 'domcontentloaded' });
    await page.fill('input[name="email"]', email);
    await page.fill('input[name="password"]', '123456');
    await Promise.all([
        page.waitForURL('**/dashboard', { timeout: 15000 }),
        page.locator('button[type="submit"]').click(),
    ]);
    await textoVisible(page, 'Dashboard de Soporte TI');
}

async function cerrarSesion(page) {
    await Promise.all([
        page.waitForURL('**/login', { timeout: 15000 }),
        page.locator('form[action$="/logout"] button[type="submit"]').click(),
    ]);
}

async function capturar(page, nombre) {
    await page.screenshot({ path: path.join(dirEvidencias, nombre), fullPage: true });
}

async function main() {
    const envLocal = envArchivo(path.join(raiz, '.env'));
    const envBase = {
        ...process.env,
        DB_HOST: process.env.DB_HOST || envLocal.DB_HOST || '127.0.0.1',
        DB_PORT: process.env.DB_PORT || envLocal.DB_PORT || '3306',
        DB_USERNAME: process.env.DB_USERNAME || envLocal.DB_USERNAME || 'root',
        DB_PASSWORD: process.env.DB_PASSWORD ?? envLocal.DB_PASSWORD ?? '',
    };

    registrarPaso('Preparar base de datos aislada de E2E');
    ejecutar('php', ['e2e/preparar_db.php'], { ...envBase, E2E_DB_DATABASE: baseDatos }, 'Creación de base de datos E2E');

    const puertoStub = await puertoLibre();
    const puertoApp = await puertoLibre();
    const baseUrl = `http://127.0.0.1:${puertoApp}`;
    await iniciarStubGemini(puertoStub);

    const envApp = {
        ...envBase,
        APP_ENV: 'local',
        APP_DEBUG: 'false',
        APP_URL: baseUrl,
        DB_CONNECTION: 'mysql',
        DB_DATABASE: baseDatos,
        GEMINI_API_KEY: 'clave-e2e-ficticia',
        GEMINI_BASE_URL: `http://127.0.0.1:${puertoStub}/v1beta`,
        GEMINI_MODEL: 'gemini-4-hydrogen',
        GEMINI_MODEL_FALLBACK: 'gemini-helium',
        GEMINI_TIMEOUT: '15',
        SESSION_DRIVER: 'file',
        CACHE_STORE: 'file',
        QUEUE_CONNECTION: 'sync',
        MAIL_MAILER: 'log',
    };

    ejecutar('php', ['artisan', 'migrate:fresh', '--seed', '--force', '--no-interaction'], envApp, 'Migración y siembra E2E');
    registrarPaso('Base de datos E2E migrada y sembrada');

    servidorApp = spawn('php', ['artisan', 'serve', '--host=127.0.0.1', `--port=${puertoApp}`, '--no-reload'], {
        cwd: raiz,
        env: envApp,
        stdio: ['ignore', 'pipe', 'pipe'],
        shell: process.platform === 'win32',
    });
    let logServidor = '';
    servidorApp.stdout.on('data', (dato) => { logServidor += dato.toString(); });
    servidorApp.stderr.on('data', (dato) => { logServidor += dato.toString(); });
    await esperarServidor(`${baseUrl}/login`);
    registrarPaso(`Servidor Laravel activo en ${baseUrl}`);

    navegador = await chromium.launch({
        executablePath: rutaNavegador(),
        headless: true,
        args: ['--no-sandbox', '--disable-dev-shm-usage'],
    });

    const contexto = await navegador.newContext({ viewport: { width: 1366, height: 900 }, locale: 'es-PE' });
    const page = await contexto.newPage();
    const erroresConsola = [];
    page.on('pageerror', (error) => erroresConsola.push(String(error)));
    page.on('dialog', (dialogo) => { dialogo.accept().catch(() => {}); });

    // 1. Solicitante: dashboard, alta de ticket, seguimiento y controles de seguridad.
    await iniciarSesion(page, baseUrl, 'docente.demo@demo.test');
    registrarPaso('Login de solicitante');
    await textoVisible(page, 'Tickets por servicio');
    await textoVisible(page, 'Dashboard de Soporte TI');
    await capturar(page, '01_dashboard_solicitante.png');

    await page.locator('a[href$="/tickets/create"]').first().click();
    await page.waitForURL('**/tickets/create', { timeout: 15000 });
    await page.selectOption('#id_servicio', { label: 'Sistemas Institucionales' });
    await page.selectOption('#id_categoria', { label: 'Acceso y Credenciales Incorrectas' });
    await seleccionarPorTexto(page, '#id_prioridad', 'Baja');
    await page.fill('#asunto', 'E2E: no puedo ingresar al sistema académico');
    await page.fill('#descripcion', 'Prueba de extremo a extremo: al ingresar mis credenciales el sistema académico muestra un error de acceso.');
    await Promise.all([
        page.waitForURL(/\/tickets\/\d+$/, { timeout: 15000 }),
        page.locator('button:has-text("Registrar ticket")').click(),
    ]);
    await textoVisible(page, 'Ticket registrado correctamente.');
    const ticketId = page.url().match(/\/tickets\/(\d+)$/)?.[1];
    assert.ok(ticketId, 'No se obtuvo el ID del ticket creado');
    const codigoTicket = (await page.locator('h3').first().innerText()).trim();
    assert.match(codigoTicket, /^TKT-\d{4}-\d{4}$/);
    await capturar(page, '02_ticket_creado.png');
    registrarPaso(`Ticket creado por solicitante: ${codigoTicket}`);

    await page.fill('#comentario', 'Comentario E2E del solicitante para seguimiento.');
    await page.locator('button:has-text("Publicar comentario")').click();
    await textoVisible(page, 'Comentario registrado correctamente.');
    await textoVisible(page, 'Comentario E2E del solicitante para seguimiento.');

    // Laravel 13 (PreventRequestForgery) acepta peticiones del navegador con
    // Sec-Fetch-Site: same-origin. Un cliente sin esa señal y sin token debe
    // recibir 419, incluso reutilizando la cookie de sesión autenticada.
    const respuestaCsrf = await contexto.request.post(`${baseUrl}/tickets/${ticketId}/seguimiento`, {
        form: { comentario: 'CSRF-sin-token' },
        headers: { 'Sec-Fetch-Site': 'cross-site' },
        maxRedirects: 0,
    });
    assert.equal(respuestaCsrf.status(), 419, `Un POST sin token CSRF debe ser rechazado con 419. Respuesta: ${respuestaCsrf.status()}`);
    const estadoCsrf = respuestaCsrf.status();
    const estadoAdmin = await page.evaluate(async (url) => {
        const respuesta = await fetch(url, { credentials: 'same-origin' });

        return respuesta.status;
    }, `${baseUrl}/admin`);
    assert.equal(estadoAdmin, 403, 'Un solicitante no debe acceder a /admin');
    await page.reload({ waitUntil: 'domcontentloaded' });
    assert.ok(!(await page.locator('body').innerText()).includes('CSRF-sin-token'), 'El comentario sin CSRF no debe persistirse');
    registrarPaso('Verificados CSRF (419) y control de rol (403) en el servidor real');
    await cerrarSesion(page);

    // 2. Supervisor: asignación, generación RAG (stub local), aplicación de sugerencias y decisión.
    await iniciarSesion(page, baseUrl, 'supervisor.demo@demo.test');
    await page.goto(`${baseUrl}/tickets/${ticketId}`, { waitUntil: 'domcontentloaded' });
    await textoVisible(page, codigoTicket);
    await seleccionarPorTexto(page, '#id_tecnico_asignado', 'Demo Uno');
    await seleccionarPorTexto(page, '#id_prioridad_asignacion', 'Alta');
    await page.fill('#observacion_asignacion', 'Asignación E2E al técnico de redes.');
    await page.locator('button:has-text("Guardar asignación")').click();
    await textoVisible(page, 'Ticket asignado correctamente.');
    await textoVisible(page, 'Asignado');
    await capturar(page, '03_asignacion_supervisor.png');
    registrarPaso('Supervisor asignó técnico y prioridad');

    await page.locator('button:has-text("Generar recomendación")').click();
    await textoVisible(page, 'Recomendación RAG generada correctamente.');
    await textoVisible(page, 'Conflicto de dirección IP en la red de oficina.');
    await textoVisible(page, 'Solución recomendada');
    assert.ok(stubLlamadas >= 1, 'El asistente RAG debe invocar el endpoint configurado de Gemini');
    await capturar(page, '04_rag_generado.png');
    registrarPaso(`Recomendación RAG generada mediante stub local (${stubLlamadas} llamada(s))`);

    await page.locator('button:has-text("Aplicar sugerencias al ticket")').click();
    await textoVisible(page, 'Clasificación del ticket actualizada con las sugerencias de la recomendación.');
    await textoVisible(page, 'Redes y Conectividad');
    await textoVisible(page, 'Caída de Conectividad / Sin Internet');
    await textoVisible(page, 'Prioridad Alta');
    await capturar(page, '05_sugerencias_aplicadas.png');

    await page.locator('#decision_Aceptada').check();
    await page.locator('button:has-text("Guardar decisión")').click();
    await textoVisible(page, 'Decisión registrada correctamente.');
    await textoVisible(page, 'Decisión: Aceptada');
    registrarPaso('Sugerencias RAG aplicadas al ticket y decisión Aceptada registrada');
    await cerrarSesion(page);

    // 3. Técnico: avance En Proceso -> Resuelto con solución.
    await iniciarSesion(page, baseUrl, 'tecnico1.demo@demo.test');
    await page.goto(`${baseUrl}/tickets/${ticketId}`, { waitUntil: 'domcontentloaded' });
    await textoVisible(page, 'Asistente RAG');
    await textoVisible(page, 'Recomendación generada');
    await seleccionarPorTexto(page, '#id_estado', 'En Proceso');
    await page.fill('#diagnostico_tecnico', 'Diagnóstico E2E: conflicto de dirección IP en el segmento de oficina.');
    await page.fill('#observacion_estado', 'Se inicia atención del ticket.');
    await page.locator('button:has-text("Confirmar cambio")').click();
    await textoVisible(page, 'Estado actualizado correctamente.');
    await textoVisible(page, 'En Proceso');

    await seleccionarPorTexto(page, '#id_estado', 'Resuelto');
    await page.fill('#solucion_aplicada', 'Solución E2E: se renovó la dirección IP y se validó la conectividad con el gateway.');
    await page.locator('button:has-text("Confirmar cambio")').click();
    await textoVisible(page, 'Estado actualizado correctamente.');
    await textoVisible(page, 'Resuelto');
    await capturar(page, '06_ticket_resuelto.png');
    registrarPaso('Técnico avanzó el ticket a En Proceso y Resuelto');
    await cerrarSesion(page);

    // 4. Solicitante: cierre del ticket resuelto.
    await iniciarSesion(page, baseUrl, 'docente.demo@demo.test');
    await page.goto(`${baseUrl}/tickets/${ticketId}`, { waitUntil: 'domcontentloaded' });
    await seleccionarPorTexto(page, '#id_estado', 'Cerrado');
    await page.locator('button:has-text("Confirmar cambio")').click();
    await textoVisible(page, 'Estado actualizado correctamente.');
    await textoVisible(page, 'Cerrado');
    registrarPaso('Solicitante cerró el ticket resuelto');
    await cerrarSesion(page);

    // 5. Administrador: KB, catálogo de servicios, panel de usuarios y auditoría.
    await iniciarSesion(page, baseUrl, 'admin.demo@demo.test');
    await page.locator('a[href$="/kb"]').first().click();
    await page.waitForURL(/\/kb$/, { timeout: 15000 });
    await textoVisible(page, 'Base de conocimiento');
    await page.fill('#q', 'Sistema Académico');
    await Promise.all([
        page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 15000 }),
        page.locator('#q').press('Enter'),
    ]);
    await textoVisible(page, 'Restablecimiento de acceso y desbloqueo en el Sistema Académico');
    await capturar(page, '07_kb_busqueda.png');
    await page.locator('tbody tr', { hasText: 'Restablecimiento de acceso y desbloqueo' })
        .locator('a', { hasText: 'KB-2026-001' })
        .first()
        .click();
    await page.waitForURL(/\/kb\/\d+$/, { timeout: 15000 });
    await textoVisible(page, 'KB-2026-001');
    await textoVisible(page, 'Pasos de solución');
    await textoVisible(page, 'Reiniciar el contador de intentos');
    registrarPaso('Búsqueda y detalle de artículo en base de conocimiento');

    await page.goto(`${baseUrl}/admin/servicios`, { waitUntil: 'domcontentloaded' });
    await textoVisible(page, 'Catálogo de servicios');
    await page.locator('a:has-text("Nuevo servicio")').click();
    await page.waitForURL('**/admin/servicios/crear', { timeout: 15000 });
    await page.fill('#codigo_servicio', 'SRV-E2E');
    await page.fill('#nombre', 'Soporte E2E');
    await page.fill('#descripcion', 'Servicio sintético creado por la prueba E2E.');
    await Promise.all([
        page.waitForURL(/\/admin\/servicios$/, { timeout: 15000 }),
        page.locator('button:has-text("Registrar servicio")').click(),
    ]);
    await textoVisible(page, 'Servicio registrado correctamente.');
    await textoVisible(page, 'SRV-E2E');
    await textoVisible(page, 'Soporte E2E');
    await capturar(page, '08_servicio_creado.png');
    registrarPaso('Administrador registró un servicio en el catálogo');

    await page.locator('a[href$="/admin"]').first().click();
    await page.waitForURL(/\/admin$/, { timeout: 15000 });
    await textoVisible(page, 'Usuarios y Roles');
    await textoVisible(page, 'Cuentas registradas');

    await page.locator('a[href$="/admin/auditoria"]').first().click();
    await page.waitForURL('**/admin/auditoria', { timeout: 15000 });
    await textoVisible(page, 'Auditoría del sistema');
    await page.fill('#q', 'APLICAR_SUGERENCIAS_RAG');
    await Promise.all([
        page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 15000 }),
        page.locator('#q').press('Enter'),
    ]);
    await page.locator('tbody').getByText('APLICAR_SUGERENCIAS_RAG').first().waitFor({ state: 'visible', timeout: 15000 });
    await capturar(page, '09_auditoria_filtrada.png');
    registrarPaso('Auditoría filtrada por acción APLICAR_SUGERENCIAS_RAG');

    await page.goto(`${baseUrl}/rag/evaluaciones`, { waitUntil: 'domcontentloaded' });
    await textoVisible(page, 'Evaluaciones RAG');
    await textoVisible(page, codigoTicket);
    registrarPaso('Historial de evaluaciones RAG muestra la evaluación del ticket');
    await cerrarSesion(page);
    await contexto.close();

    // 6. Revisión móvil básica: sin desbordamiento horizontal en el dashboard.
    const contextoMovil = await navegador.newContext({ viewport: { width: 390, height: 844 }, locale: 'es-PE' });
    const pageMovil = await contextoMovil.newPage();
    await iniciarSesion(pageMovil, baseUrl, 'docente.demo@demo.test');
    await textoVisible(pageMovil, 'Tickets por servicio');
    const desbordamiento = await pageMovil.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
    await capturar(pageMovil, '10_dashboard_movil.png');
    await contextoMovil.close();
    assert.ok(desbordamiento <= 1, `El dashboard móvil presenta desbordamiento horizontal de ${desbordamiento}px`);
    registrarPaso('Revisión móvil (390x844): dashboard sin desbordamiento horizontal');

    // 7. Accesibilidad básica del login: idioma, etiquetas y título.
    const contextoA11y = await navegador.newContext({ viewport: { width: 1366, height: 900 } });
    const pageA11y = await contextoA11y.newPage();
    await pageA11y.goto(`${baseUrl}/login`, { waitUntil: 'domcontentloaded' });
    assert.equal(await pageA11y.locator('html').getAttribute('lang'), 'es');
    assert.equal(await pageA11y.locator('label[for="email"]').count(), 1);
    assert.equal(await pageA11y.locator('label[for="password"]').count(), 1);
    assert.ok((await pageA11y.locator('button[type="submit"]').innerText()).trim().length > 0);
    await contextoA11y.close();
    registrarPaso('Revisión básica de accesibilidad del login (lang, labels, botón con nombre)');

    assert.equal(erroresConsola.length, 0, `Errores JavaScript en navegador: ${erroresConsola.join(' | ')}`);

    const reporte = {
        resultado: 'ok',
        generado_en: new Date().toISOString(),
        duracion_ms: Date.now() - inicio,
        base_url: baseUrl,
        base_datos: baseDatos,
        ticket: { id: Number(ticketId), codigo: codigoTicket },
        verificaciones_seguridad: {
            post_sin_csrf_http: estadoCsrf,
            acceso_admin_solicitante_http: estadoAdmin,
        },
        stub_gemini_llamadas: stubLlamadas,
        errores_javascript: erroresConsola,
        pasos,
        capturas: fs.readdirSync(dirEvidencias).filter((archivo) => archivo.endsWith('.png')).sort(),
        nota: 'Prueba determinista: Gemini se sustituye por un stub HTTP local; no se consume la API real.',
    };

    fs.writeFileSync(archivoReporte, JSON.stringify(reporte, null, 2) + '\n', 'utf8');
    console.log(`[E2E] OK — ${pasos.length} pasos verificados en ${reporte.duracion_ms} ms`);
    console.log(`[E2E] Reporte: ${archivoReporte}`);

    if (logServidor.trim() !== '') {
        fs.writeFileSync(path.join(__dirname, 'servidor_e2e.log'), logServidor, 'utf8');
    }
}

try {
    await main();
} catch (error) {
    console.error('[E2E] FALLO:', error);
    fs.writeFileSync(archivoReporte, JSON.stringify({
        resultado: 'fallo',
        generado_en: new Date().toISOString(),
        duracion_ms: Date.now() - inicio,
        error: String(error?.stack || error),
        pasos,
    }, null, 2) + '\n', 'utf8');
    process.exitCode = 1;
} finally {
    if (navegador) {
        await navegador.close().catch(() => {});
    }

    if (servidorStub) {
        await new Promise((resolve) => servidorStub.close(resolve));
    }

    if (servidorApp?.pid) {
        if (process.platform === 'win32') {
            spawnSync('taskkill', ['/pid', String(servidorApp.pid), '/T', '/F'], { stdio: 'ignore' });
        } else {
            servidorApp.kill('SIGTERM');
        }
    }
}
