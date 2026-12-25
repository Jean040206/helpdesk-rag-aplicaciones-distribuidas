/*
Renderiza un HTML local a PDF A4 con Chromium (Playwright Core).

Uso:
    node docs/render_pdf_u3.mjs <entrada.html> <salida.pdf> [cabecera_html] [pie_html]

Si se pasan cabecera y pie, se activan con displayHeaderFooter (el pie puede
usar <span class="pageNumber"></span>). Usa el Chrome/Edge instalado en el
sistema, igual que el E2E del proyecto.
*/

import fs from 'node:fs';
import path from 'node:path';
import process from 'node:process';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { chromium } from 'playwright-core';

const [htmlPath, pdfPath, headerTemplate, footerTemplate] = process.argv.slice(2);

if (!htmlPath || !pdfPath) {
    console.error('Uso: node render_pdf_u3.mjs <entrada.html> <salida.pdf> [cabecera] [pie]');
    process.exit(2);
}

const rutaNavegador = () => {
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

    throw new Error('No se encontro Chrome ni Edge. Defina CHROME_PATH.');
};

const conCabeceraPie = Boolean(headerTemplate && footerTemplate);
const navegador = await chromium.launch({
    executablePath: rutaNavegador(),
    headless: true,
    args: ['--no-sandbox', '--disable-dev-shm-usage', '--allow-file-access-from-files'],
});

try {
    const contexto = await navegador.newContext({ locale: 'es-PE' });
    const pagina = await contexto.newPage();
    await pagina.goto(pathToFileURL(path.resolve(htmlPath)).href, { waitUntil: 'load' });
    await pagina.emulateMedia({ media: 'print' });
    await pagina.evaluate(() => document.fonts.ready);

    await pagina.pdf({
        path: path.resolve(pdfPath),
        format: 'A4',
        printBackground: true,
        displayHeaderFooter: conCabeceraPie,
        headerTemplate: conCabeceraPie ? headerTemplate : '<span></span>',
        footerTemplate: conCabeceraPie ? footerTemplate : '<span></span>',
        margin: { top: '2.1cm', bottom: '2.0cm', left: '2.2cm', right: '2.2cm' },
        preferCSSPageSize: false,
    });
} finally {
    await navegador.close();
}

console.log(`PDF generado: ${path.resolve(pdfPath)} (${fs.statSync(path.resolve(pdfPath)).size} bytes)`);
