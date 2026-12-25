# Manual técnico — HelpDesk RAG (Avance U3)

**Proyecto:** HelpDesk RAG — Plataforma web para gestión inteligente de tickets y soporte TI  
**Curso:** Aplicaciones Distribuidas I — T1 — Grupo 02 — Universidad Nacional del Santa  
**Fecha de actualización:** 25/12/2026  
**Alcance:** instalación, operación, comandos de experimentación, pruebas, mantenimiento y solución de problemas del entorno local. La guía de usuario final está en [`manual_usuario.md`](manual_usuario.md).

## 1. Visión general

HelpDesk RAG es una aplicación web monolítica **Laravel 13** (arquitectura MVC + servicios + políticas) con **PHP 8.3+** (probado con PHP 8.5.12), **MariaDB 10.11.16** (XAMPP), **Blade + Bootstrap 5** (CDN) y **Google Gemini** como proveedor LLM. La documentación de arquitectura está en [`arquitectura.md`](arquitectura.md); el modelo de datos en [`erd.md`](erd.md) y la operación de la base en [`base_de_datos.md`](base_de_datos.md).

Capacidades principales:

- Autenticación, sesión, roles (Solicitante, Técnico, Supervisor, Administrador) y auditoría.
- Ciclo de vida de tickets, asignación, evidencias, seguimiento, historial y dashboard con tickets por servicio.
- Base de conocimiento con búsqueda FULLTEXT e importación de manuales PDF/Markdown fragmentados por secciones.
- Asistente RAG con tres métodos: `Asistente_RAG` (recuperación + LLM), `LLM_Sin_Contexto` (comparación sin recuperación) y `Recuperacion_KB` (artículo principal sin LLM).
- Aplicación validada de sugerencias de clasificación (human-in-the-loop) y decisión humana Aceptada/Modificada/Descartada.
- Dataset sintético versionado, experimento reproducible (`rag:experiment`), métricas (`rag:metrics`), validación (`rag:validar`), evaluación humana ciega (`rag:evaluacion-humana`) y paquete de reproducibilidad (`rag:reproducibilidad`).

El entorno de trabajo es **local** (XAMPP, decisión E1: sin remoto ni CI en este avance). La instalación desplegada en `GRUPO_02/HelpDesRAG/htdocs` es histórica y **no debe modificarse** desde este flujo; ver [`despliegue.md`](despliegue.md).

## 2. Requisitos

| Componente | Requisito / versión probada |
|---|---|
| PHP | `^8.3`; probado con **8.5.12** (extensiones habituales de Laravel: `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `curl`, `dom`, `xml`, `zip`) |
| Composer | 2.x (probado con **2.11.1**) |
| Base de datos | MySQL/MariaDB; probado con **MariaDB 10.11.16** de XAMPP, InnoDB, `utf8mb4_unicode_ci` |
| Node.js / npm | Solo para E2E: probado con **Node 22.23.4 / npm 10.9.9** |
| Navegador | Google Chrome o Microsoft Edge instalado para el E2E (Playwright Core no descarga navegadores) |
| PHPUnit | 12.5.x vía Composer (dev) |
| Formato | Laravel Pint (vía Composer, dev) |

La aplicación no requiere compilar assets con Vite: Bootstrap, Bootstrap Icons y los estilos propios se cargan sin build de frontend.

## 3. Instalación local paso a paso

```powershell
cd GRUPO_02\Avance_U3

composer install
Copy-Item .env.example .env
php artisan key:generate
```

Editar `.env` (solo local, nunca versionar) con los datos de la BD y, si se va a usar IA real, la clave de Gemini:

```dotenv
APP_NAME="HelpDesk RAG"
APP_ENV=local
APP_DEBUG=true
APP_URL=http://127.0.0.1:8000
APP_TIMEZONE=America/Lima

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=helpdesk_rag_db
DB_USERNAME=root
DB_PASSWORD=

SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=false

GEMINI_API_KEY=
GEMINI_MODEL=gemini-4-hydrogen
GEMINI_MODEL_FALLBACK=gemini-helium
GEMINI_TIMEOUT=45
GEMINI_TEMPERATURE=0.2
GEMINI_MAX_OUTPUT_TOKENS=2048
```

Notas:

- `GEMINI_API_KEY` solo debe existir en `.env` (ignorado por Git). En `.env.example` queda vacía.
- Si se omite la clave, la aplicación **no simula** respuestas: registra `estado = error` en la evaluación RAG y lo muestra al usuario.
- El modelo se puede sobrescribir por variables de entorno del proceso (por ejemplo `$env:GEMINI_MODEL='gemini-3.5-flash-lite'`) sin editar `.env` ni el código.
- Después de cambiar `.env`: `php artisan config:clear`.

Crear la base (si no existe) e inicializar:

```powershell
& 'C:\xampp\mysql\bin\mysql.exe' -u root -e "CREATE DATABASE IF NOT EXISTS helpdesk_rag_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
php artisan migrate:fresh --seed
php artisan serve
```

Abrir `http://127.0.0.1:8000`. Si MariaDB no está activo (XAMPP):

```powershell
Start-Process 'C:\xampp\mysql\bin\mysqld.exe' -ArgumentList '--defaults-file=C:\xampp\mysql\bin\my.ini' -WindowStyle Hidden
```

## 4. Estructura técnica

| Ruta | Responsabilidad |
|---|---|
| `app/Http/Controllers` | Controladores de Auth, Dashboard, Tickets, Base de Conocimiento, Documento KB, Asistente RAG, Admin y Auditoría. |
| `app/Http/Requests` | Validación del servidor de formularios y reglas de negocio de entrada. |
| `app/Http/Middleware` | `EnsureUserIsActive`, `RoleMiddleware`, cabeceras de seguridad. |
| `app/Models` | Eloquent: `Usuario`, `Ticket`, `BaseConocimiento`, `EvaluacionRag`, `AsistenteRagFuente`, `Auditoria`, catálogos, etc. |
| `app/Policies` | `TicketPolicy`, `BaseConocimientoPolicy`, `EvaluacionRagPolicy`. |
| `app/Services/Rag` | `KnowledgeRetriever`, `AsistenteRagService`, `Evaluacion/*` (métricas, validación, evaluación humana, reproducibilidad, dataset). |
| `app/Services/Llm` | `GeminiClient`, `LlmResponse`, `LlmException`; contrato en `app/Contracts/LlmClient.php`. |
| `app/Services/Kb` | Extracción y fragmentación de manuales PDF/MD. |
| `app/Console/Commands` | `ia:verificar-modelo`, `rag:experiment`, `rag:metrics`, `rag:validar`, `rag:evaluacion-humana`, `rag:reproducibilidad`. |
| `database/migrations` | 8 migraciones; fuente de verdad del esquema. |
| `database/seeders` | Catálogos, usuarios, artículos demo, tickets de ejemplo; `EvaluacionRagSeeder` (solo base de evaluación). |
| `database/data/evaluacion_rag` | `corpus_v1.json` (18 artículos `KB-EVAL-*`) y `casos_v1.json` (30 casos `EVAL-*`) con hashes SHA-256. |
| `database/dump.sql`, `database/script_sql.sql` | Respaldo con datos semilla y esquema consolidado, respectivamente. |
| `e2e/` | Runner Playwright Core, preparación de BD aislada y stub local de Gemini. |
| `tests/` | Suite PHPUnit (Feature y Unit). |
| `docs/` | Documentación técnica, evidencias, manuales e informe. |

## 5. Configuración de IA (Gemini)

Variables relevantes (`.env.example`):

| Variable | Descripción |
|---|---|
| `GEMINI_API_KEY` | Clave de Google AI Studio. Solo en `.env`. |
| `GEMINI_MODEL` | Modelo principal (por defecto `gemini-4-hydrogen`). |
| `GEMINI_MODEL_FALLBACK` | Modelo de respaldo (por defecto `gemini-helium`). |
| `GEMINI_TIMEOUT` | Timeout HTTP en segundos (por defecto 45; en corridas reales se usó 120 por variables de entorno). |
| `GEMINI_TEMPERATURE` | Temperatura (por defecto 0.2). |
| `GEMINI_MAX_OUTPUT_TOKENS` | Límite de tokens de salida (por defecto 2048). |
| `GEMINI_BASE_URL` | URL base opcional de la API (por defecto `https://generativelanguage.googleapis.com/v1beta`); el E2E la usa para apuntar a un stub local. |

Comportamiento del cliente (`app/Services/Llm/GeminiClient.php`):

1. Llama al modelo configurado con cabecera `x-goog-api-key`.
2. Usa el respaldo automáticamente **solo** si el principal responde HTTP 404, HTTP 400 con mensaje de modelo inexistente/no soportado, o HTTP 503 (alta demanda).
3. **No** usa respaldo ante errores de autenticación (401/403), cuota (429), timeout de red (cURL 28) u otros 5xx.
4. Extrae la primera parte de texto visible de la respuesta e ignora partes con `thought: true`.
5. Si no hay clave o todos los intentos fallan, lanza la excepción que el servicio registra como `estado = error` con el mensaje y código HTTP, sin inventar recomendaciones.

Verificación sin consumir cuota de generación y con llamada controlada:

```powershell
php artisan ia:verificar-modelo --solo-listar   # lista modelos compatibles con generateContent
php artisan ia:verificar-modelo                 # una llamada real de verificación
```

Evidencias reales: [`evidencias/F2_modelo_gemini.md`](evidencias/F2_modelo_gemini.md) y [`evidencias/F3_seguridad_validacion.md`](evidencias/F3_seguridad_validacion.md).

## 6. Comandos Artisan relevantes

### 6.1 Experimento comparativo

Preparar la base aislada de evaluación (deja solo el corpus `KB-EVAL-001..018` y cero evaluaciones):

```powershell
$env:DB_DATABASE = 'helpdesk_rag_eval_db'
php artisan migrate:fresh --seed --no-interaction
php artisan db:seed --class=EvaluacionRagSeeder --no-interaction
& 'C:\xampp\mysql\bin\mysql.exe' -u root -e "DELETE FROM helpdesk_rag_eval_db.base_conocimiento WHERE codigo_articulo NOT LIKE 'KB-EVAL-%'; DELETE FROM helpdesk_rag_eval_db.asistente_rag_evaluaciones;"
```

Ejecutar el experimento (30 casos por defecto; puede filtrarse con `--casos`):

```powershell
php artisan rag:experiment `
  --metodo=Asistente_RAG,LLM_Sin_Contexto,Recuperacion_KB `
  --casos=EVAL-001,EVAL-003,EVAL-007,EVAL-009,EVAL-012,EVAL-015,EVAL-017,EVAL-025,EVAL-030 `
  --intentos=1 --espera-ms=0 --pausa-ms=2500 --repeticiones=1 `
  --run-id=u3-formal-reducido-flashlite-2026-12-21
```

Opciones principales: `--intentos` (3 por defecto), `--espera-ms` (1500), `--repeticiones` (1), `--pausa-ms` (250), `--run-id`, `--salida` (por defecto `storage/app/private/experimentos/rag/{run_id}`), `--permitir-corpus-mixto` (solo si se acepta contaminar la recuperación con artículos fuera de `KB-EVAL-*`).

El comando falla si faltan artículos `KB-EVAL-*`, si hay artículos extra sin `--permitir-corpus-mixto` o si se pide un método LLM sin `GEMINI_API_KEY`. Cada intento se persiste en `asistente_rag_evaluaciones` con `es_dato_sintetico = true`. Exporta `resultados.json` y `resultados.csv`.

### 6.2 Métricas

```powershell
php artisan rag:metrics storage/app/private/experimentos/rag/<run-id>/resultados.json
```

Calcula accuracy de servicio, categoría y prioridad (los errores y valores nulos cuentan como incorrectos en el denominador), macro Precision/Recall/F1 por categoría, F1 por categoría, accuracy por dificultad, Precision@5, Recall@5, MRR, Hit@1 y Hit@5 (solo métodos con recuperación), latencias (media, mediana, P95, mín/máx), tokens, confianza, tasa de éxito/error y modelos. Guarda `metricas.json` junto a `resultados.json` (usar `--sin-guardar` para no escribir; `--salida` para otra ruta).

### 6.3 Validación del experimento

```powershell
php artisan rag:validar storage/app/private/experimentos/rag/<run-id>/resultados.json --estricto --guardar
```

Verifica: dataset versionado y hash del corpus; combinaciones caso×método×repetición esperadas; integridad de filas (etiquetas, fuentes, intentos, tokens, reglas por método); resumen del manifiesto; coherencia de `resultados.csv`; recálculo de métricas contra `metricas.json`. Con `--estricto`, la ausencia de `metricas.json` es error. Con `--guardar`, escribe `validacion.json`.

### 6.4 Evaluación humana ciega

```powershell
php artisan rag:evaluacion-humana exportar --resultados=storage/app/private/experimentos/rag/<run-id>/resultados.json
# Tras recibir hojas calificadas por evaluadores reales:
php artisan rag:evaluacion-humana consolidar --hoja=<ruta>/cuadernillo_evaluacion.csv
```

Genera en `storage/app/private/evaluacion_humana/{run_id}/`: `cuadernillo_evaluacion.csv` (ítems ciegos `EV-###`, sin método), `mapa_metodos.csv` (confidencial, no se comparte) y `LEEME.txt`. Omite las filas con estado distinto de `exitosa`. La rúbrica 1–5 y el procedimiento están en [`evaluacion/rubrica_evaluacion_humana.md`](evaluacion/rubrica_evaluacion_humana.md). **No se simulan notas humanas.**

### 6.5 Paquete de reproducibilidad

```powershell
php artisan rag:reproducibilidad --resultados=storage/app/private/experimentos/rag/<run-id>/resultados.json
```

Empaqueta dataset, configuración saneada (sin API key), prompts, respuestas crudas, resultados y métricas en `storage/app/private/reproducibilidad/rag/{run_id}/` con manifiesto y hashes. Debe ejecutarse con la BD del experimento que aun conserva sus evaluaciones; de lo contrario el comando advierte que faltan prompts/respuestas.

### 6.6 Índice de comandos

| Comando | Función |
|---|---|
| `php artisan ia:verificar-modelo [--solo-listar]` | Lista modelos o realiza llamada controlada de verificación. |
| `php artisan rag:experiment` | Ejecuta el experimento y exporta JSON/CSV. |
| `php artisan rag:metrics [archivo]` | Calcula y guarda métricas. |
| `php artisan rag:validar [archivo] [--estricto] [--guardar]` | Valida integridad y coherencia. |
| `php artisan rag:evaluacion-humana exportar|consolidar` | Cuadernillo ciego / consolidación con notas reales. |
| `php artisan rag:reproducibilidad --resultados=...` | Paquete reproducible con hashes. |

No hay tareas programadas ni jobs en cola: `routes/console.php` no registra `schedule`, `QUEUE_CONNECTION=sync` y `CACHE_STORE=file` en el entorno local. El envío de correo no se usa en los flujos actuales (`MAIL_MAILER=log`).

## 7. Pruebas

### 7.1 Suite PHPUnit

```powershell
php artisan test
# Suites o filtros concretos
php artisan test --filter=SeguridadMatrizTest
php artisan test --filter=ValidacionExperimentoRagTest
php artisan test --filter='ExperimentoRagTest|MetricasRagTest'
```

- `phpunit.xml` fija `DB_DATABASE=helpdesk_rag_db_test`, `CACHE_STORE=array`, `SESSION_DRIVER=array`, `QUEUE_CONNECTION=sync`, `BCRYPT_ROUNDS=4`.
- Las pruebas usan `Http::fake()` y `Http::preventStrayRequests()`; **no necesitan `GEMINI_API_KEY` ni consumen cuota**.
- Resultado vigente: **219 pruebas / 1769 aserciones**, 0 fallos (189,24 s en la ejecución de cierre del 25/12/2026; referencia previa 129,53 s). Ver [`pruebas.md`](pruebas.md).

### 7.2 E2E de navegador

```powershell
npm install        # solo la primera vez (instala playwright-core)
npm run e2e        # node e2e/run.mjs
```

- Base aislada `helpdesk_rag_db_e2e`; servidor Laravel real en puerto libre; Chrome/Edge del sistema; stub HTTP local de Gemini vía `GEMINI_BASE_URL`.
- Resultado de referencia (25/12/2026, re-ejecutado tras corregir la CSP): `resultado: ok`, 17 pasos, **90 613 ms**, 1 llamada al stub, 0 errores JavaScript, CSRF sin token 419, `/admin` como Solicitante 403.
- Sitio público: `https://u3-helpdeskrag.infinityfree.me/login` (login y dashboard de Administrador verificados con navegador real el 25/12/2026, 0 errores JavaScript; cuentas por rol en `PRODUCTO/IMPORTANTE.txt`, privado; no se probaron flujos de escritura ni el resto de roles en producción).
- Evidencias: `docs/evidencias/e2e/resultados_e2e.json` y 10 capturas PNG.

### 7.3 Formato de código

```powershell
vendor\bin\pint --test
vendor\bin\pint
```

## 8. Respaldo, despliegue y mantenimiento

El procedimiento de respaldo/restauración de BD, las variables de entorno, la verificación posterior y el rollback están en [`despliegue.md`](despliegue.md). El detalle del esquema y los scripts SQL están en [`base_de_datos.md`](base_de_datos.md).

Mantenimiento recomendado:

- Limpiar configuraciones/cachés tras cambios de `.env` o código: `php artisan config:clear`, `php artisan route:clear`, `php artisan view:clear`.
- No ejecutar `migrate:fresh` sobre bases con evidencias que se quieran conservar (`helpdesk_rag_db` de demostración, `_eval_db` durante una corrida).
- No versionar `storage/app/private/*` (resultados, cuadernillos, paquetes de reproducibilidad, logs), `vendor/`, `node_modules/`, `.env` ni archivos temporales.
- Rotar cualquier clave que haya podido exponerse; nunca imprimir `.env` en capturas o logs.

## 9. Solución de problemas

| Síntoma | Causa probable | Acción |
|---|---|---|
| `SQLSTATE[HY000] [2002] No se pudo establecer conexión` | MariaDB detenida | Iniciar `mysqld.exe` de XAMPP (comando en la sección 3) y verificar el puerto 3306. |
| Las pruebas usan o borran la base equivocada | `DB_DATABASE` del entorno sobrescribe `phpunit.xml` | Abrir una terminal nueva o quitar `$env:DB_DATABASE`; confirmar que apunta a `helpdesk_rag_db_test`. |
| `Gemini no aceptó el modelo configurado ... [HTTP 503]` | Alta demanda del modelo (frecuente en `gemini-4-hydrogen` y modelos gratuitos) | Reintentar más tarde; el fallback solo aplica a 404/400-modelo/503. Verificar con `ia:verificar-modelo`. |
| `HTTP 429` / `Generate content requests per day limit exceeded` | Cuota diaria gratuita agotada por modelo (p. ej. 20 solicitudes/día) | Esperar el restablecimiento o usar otro modelo por variable de entorno con contingencia documentada; no cambiar el código de fallback sin decisión. |
| `cURL error 28: Operation timed out` | Latencia del proveedor o red lenta | Aumentar `GEMINI_TIMEOUT` por variable de entorno o reintentar; no se debe confundir con error de modelo. |
| `rag:experiment` rechaza el corpus | Hay artículos fuera de `KB-EVAL-*` en la BD de evaluación | Limpiar `base_conocimiento` como en la sección 6.1 o usar `--permitir-corpus-mixto` solo de forma deliberada. |
| `rag:validar --estricto` falla por métricas | Falta `metricas.json` o no coincide | Ejecutar primero `rag:metrics` sobre el `resultados.json` y revisar que no se haya editado el CSV/JSON. |
| Faltan prompts en `rag:reproducibilidad` | La BD actual no contiene las evaluaciones de esa corrida | Ejecutar el empaquetado con la misma BD que ejecutó el experimento o repetir la corrida. |
| `npm run e2e` no encuentra navegador | Chrome/Edge fuera de las rutas esperadas | Instalar Chrome/Edge o ajustar la detección de navegador del runner; Playwright Core no descarga navegadores. |
| El login redirige o falla la sesión tras cambiar `.env` | Configuración cacheada o `APP_KEY` distinta | `php artisan config:clear`; no rotar `APP_KEY` sin asumir el cierre de sesiones. |

## 10. Referencias

- [`arquitectura.md`](arquitectura.md) — arquitectura, módulos y diagramas.
- [`erd.md`](erd.md) — modelo entidad-relación y diccionario.
- [`base_de_datos.md`](base_de_datos.md) — bases dedicadas, migraciones, SQL y respaldo.
- [`despliegue.md`](despliegue.md) — instalación reproducible, verificación y rollback.
- [`seguridad.md`](seguridad.md) — controles, pruebas y riesgos.
- [`pruebas.md`](pruebas.md) — estrategia, suites y resultados.
- [`asistente_rag.md`](asistente_rag.md) — métodos, prompts, experimento y evaluación.
- [`trazabilidad.md`](trazabilidad.md) — requisitos frente a módulos y pruebas.
- [`manual_usuario.md`](manual_usuario.md) — guía por rol.
