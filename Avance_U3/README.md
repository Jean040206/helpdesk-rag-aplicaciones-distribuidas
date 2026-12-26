# HelpDesk RAG — Avance U3

Aplicación web para la gestión inteligente de tickets de soporte TI, construida con **Laravel 13 (MVC)** y **MySQL/MariaDB**. Incluye autenticación por roles, ciclo de vida de tickets, base de conocimiento con búsqueda FULLTEXT e importación de manuales PDF/Markdown, un asistente **RAG** con **Google Gemini**, registro persistente de cada interacción de IA y un marco experimental reproducible para comparar métodos de IA.

**Curso:** Aplicaciones Distribuidas I — T1  
**Grupo:** 02  
**Universidad Nacional del Santa**

## Estado

- Avance U2 completo y validado (M0–M8); `Avance_U3` parte de esa base (etiqueta local `u3-base`).
- **Avance U3 completado (F0–F6):**
  - **F1:** RF07 (tickets por servicio), RF09 (usuarios y catálogo de servicios), RF10 (auditoría filtrable), acción human-in-the-loop «Aplicar sugerencias» e importación de manuales PDF/MD.
  - **F2:** verificación de modelo y respaldo, métodos comparativos (`Asistente_RAG`, `LLM_Sin_Contexto`, `Recuperacion_KB`), dataset sintético versionado (30 casos / 18 artículos), ejecutor `rag:experiment`, métricas `rag:metrics`, evaluación humana `rag:evaluacion-humana`, reproducibilidad `rag:reproducibilidad` y repeticiones.
  - **F3:** matriz de seguridad (9 pruebas), E2E Playwright Core de 17 pasos y validación automática `rag:validar`.
  - **F4–F6:** documentación, SQL portable, informe, artículo, artefactos experimentales, entrega limpia en `Entregas/U3/` y copia `Respaldos/despliegue/HelpDesRAG_ENTREGA_LIMPIA.zip`.
- Suite de pruebas: **219 pruebas / 1769 aserciones**, 0 fallos (189,24 s, 25/12/2026). E2E: `resultado: ok`, 17 pasos, **90 613 ms**, 0 errores JavaScript (re-ejecutado el 25/12/2026 tras mover los scripts de importación a `public/assets/js/kb-importar.js`).
- **Sitio público verificado (25/12/2026):** <https://u3-helpdeskrag.infinityfree.me/login> — reto JavaScript del hosting superado, login de Administrador y dashboard con módulos U3, 0 errores JavaScript; evidencia en `docs/evidencias/despliegue_publico/`. Las cuentas de evaluación por rol están en `PRODUCTO/IMPORTANTE.txt` (privado, fuera de la entrega); no se publican contraseñas. Alcance verificado: solo login y dashboard de Administrador; los flujos de escritura y demás roles se verifican en local.
- Base de datos: **14 tablas de negocio** + `migrations` (8 migraciones). Scripts portables: `database/script_sql.sql` (esquema) y `database/dump.sql` (esquema + datos semilla), validados en bases temporales. La copia entregada de `dump.sql` es la versión versionada en Git (sintética).
- Experimento real (corrida principal `u3-formal-reducido-flashlite-2026-12-21`): 9 casos × 3 métodos = **27 filas**, 24 exitosas y 3 errores con `gemini-3.5-flash-lite`; validación **6/6 OK**. Se conserva además la corrida de incidencia con `gemini-helium` (30 filas, 16 exitosas / 14 errores). Resultados exploratorios (n = 9), sin notas humanas simuladas.
- El repositorio es local (rama `u3`); no se publicó en GitHub ni se configuró CI (decisión E1).
- `GRUPO_02/HelpDesRAG/htdocs/` y `GRUPO_02/HelpDesRAG.zip` permanecen intactos; k6 queda fuera de alcance y `AUDITORIA_K6` no se modificó.
- **API REST:** no aplica; la aplicación es MVC con rutas web y no expone endpoints REST.
- **Turnitin:** exceptuado por indicación del docente; no se adjunta comprobante y el punto de la rúbrica (1/20) se otorga a favor.

## Stack

| Componente | Versión / tecnología |
|---|---|
| Framework | Laravel 13.40.0 |
| Lenguaje | PHP 8.5.12 (requisito `^8.3`) |
| Base de datos | MySQL/MariaDB 10.11.16 (XAMPP), InnoDB, `utf8mb4_unicode_ci` |
| Vistas | Blade + Bootstrap 5 + Bootstrap Icons |
| Pruebas | PHPUnit 12 / Laravel Test Suite; Playwright Core + Chrome/Edge para E2E |
| IA | Google Gemini API (`generativelanguage.googleapis.com/v1beta`) |
| Formato | Laravel Pint |

## Requisitos

- PHP 8.3 o superior con extensiones habituales de Laravel (`pdo_mysql`, `mbstring`, `openssl`, `fileinfo`).
- Composer 2.x.
- XAMPP con MySQL/MariaDB iniciado en `127.0.0.1:3306`.
- Node.js 22 / npm 10 solo para el E2E (`npm install`); Chrome o Edge instalados en el sistema.
- Git (opcional, para revisar el historial local).

## Instalación

```bash
cd Avance_U3
composer install
copy .env.example .env
php artisan key:generate
php artisan migrate:fresh --seed
php artisan serve
```

Abrir `http://127.0.0.1:8000`. Sitio público de evaluación: `https://u3-helpdeskrag.infinityfree.me/login` (cuentas por rol en `PRODUCTO/IMPORTANTE.txt`, privado; no se publican contraseñas).

En Linux/macOS, reemplazar `copy` por `cp`. El proyecto no requiere compilación de assets: Bootstrap y los iconos se cargan desde CDN en el layout y los estilos propios viven en `public/assets`. La instalación limpia está disponible en `Entregas/U3/02_Codigo_Fuente/Avance_U3/` y en `Respaldos/despliegue/HelpDesRAG_ENTREGA_LIMPIA.zip` (sin `.env`, logs, `vendor/`, `node_modules/` ni `storage/app/private/`).

## Configuración de entorno

El archivo `.env` no se versiona. `.env.example` documenta todas las variables con los secretos vacíos:

```dotenv
APP_NAME="HelpDesk RAG"
APP_ENV=local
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

- `GEMINI_API_KEY` solo se guarda en `.env` local; nunca en Git, base de datos, auditoría, capturas ni entregables.
- `gemini-4-hydrogen` es el modelo configurado y `gemini-helium` el respaldo automático. El respaldo se usa **solo** ante HTTP 404, HTTP 400 con mensaje de modelo inexistente/no soportado, o HTTP 503; nunca ante 401/403, 429, timeouts u otros errores.
- Verificación: `php artisan ia:verificar-modelo [--solo-listar]`.
- Sin clave, la aplicación **no simula** recomendaciones: registra el error en la evaluación y lo muestra en el ticket.
- Después de editar `.env`, ejecutar `php artisan config:clear`.
- En el experimento F3.5 se usaron variables de entorno del proceso (`GEMINI_MODEL`, `GEMINI_MODEL_FALLBACK`, `GEMINI_TIMEOUT`) sin cambios en `.env` ni en el código. Evidencia: [`docs/evidencias/F2_modelo_gemini.md`](docs/evidencias/F2_modelo_gemini.md).

## Base de datos

Las migraciones son la fuente de verdad:

```bash
php artisan migrate:fresh --seed
php artisan migrate:status
```

Seeders incluidos: catálogos (4 roles, 6 servicios, 6 categorías, 4 prioridades y 5 estados), 6 usuarios sintéticos, 4 artículos de conocimiento y 3 tickets de demostración. No se siembran evaluaciones RAG. El corpus de evaluación `KB-EVAL-*` (18 artículos) se carga solo en `helpdesk_rag_eval_db` mediante `EvaluacionRagSeeder`.

Alternativas portables (validadas en bases temporales; no ejecutar sobre `helpdesk_rag_db` para no perder la evidencia RAG local):

```bash
# Solo esquema (15 tablas: 14 de negocio + migrations)
mysql -u root < database/script_sql.sql
php artisan db:seed

# Esquema + datos semilla en una base nueva
mysql -u root -e "CREATE DATABASE helpdesk_rag_db_u3 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql -u root helpdesk_rag_db_u3 < database/dump.sql
```

`database/script_sql.sql` contiene el esquema completo (índice FULLTEXT `idx_kb_busqueda_rag`, claves foráneas y campos `archivo_*`). `database/dump.sql` añade los datos semilla sintéticos. Diccionario, ERD e integridad: [`docs/erd.md`](docs/erd.md) y [`docs/base_de_datos.md`](docs/base_de_datos.md).

## Usuarios de demostración

Contraseña común: `123456`. Todos los datos son sintéticos.

| Rol | Correo | Código |
|---|---|---|
| Solicitante | `docente.demo@demo.test` | DOC-2026-01 |
| Solicitante | `registro.demo@demo.test` | ADM-2026-02 |
| Supervisor | `supervisor.demo@demo.test` | SUP-2026-01 |
| Técnico | `tecnico1.demo@demo.test` | TEC-2026-01 |
| Técnico | `tecnico2.demo@demo.test` | TEC-2026-02 |
| Administrador | `admin.demo@demo.test` | ADM-2026-99 |

La pantalla de login incluye botones para completar el formulario con cada cuenta.

## Roles y módulos

| Módulo | Rutas principales | Acceso |
|---|---|---|
| Autenticación | `/login`, `POST /login`, `POST /logout` | Público / autenticado |
| Dashboard | `/dashboard` | Todos, con métricas según rol (incluye tickets por servicio — RF07) |
| Tickets | `/tickets`, `/tickets/create`, `/tickets/{id}` | Visibilidad por rol |
| Asignación y estado | `POST /tickets/{ticket}/asignar`, `POST /tickets/{ticket}/estado` | Supervisor, Administrador; Técnico en asignados |
| Seguimiento | `POST /tickets/{ticket}/seguimiento` | Participantes del ticket |
| Evidencias | `GET /tickets/{ticket}/evidencias/{evidencia}` | Participantes del ticket |
| Base de conocimiento | `/kb` (CRUD), `/kb/importar`, `/kb/{articulo}/documento` | Consulta: Técnico, Supervisor, Administrador; gestión e importación: Supervisor y Administrador |
| Asistente RAG | `POST /tickets/{ticket}/rag`, `POST /tickets/{ticket}/rag/{evaluacion}/decision`, `POST /tickets/{ticket}/rag/{evaluacion}/aplicar` | Técnico asignado, Supervisor, Administrador |
| Bitácora RAG | `/rag/evaluaciones`, `/rag/evaluaciones/{id}` | Supervisor y Administrador (el Técnico solo el detalle de sus tickets) |
| Administración | `/admin`, `/admin/usuarios`, `/admin/servicios`, `/admin/auditoria` | Solo Administrador |

Reglas destacadas:

- El Solicitante solo ve sus tickets; el Técnico solo ve los asignados.
- Un ticket cerrado bloquea comentarios, generación, decisión y aplicación de sugerencias RAG.
- Resolver exige `solucion_aplicada`; una decisión `Modificada` exige solución final y `Descartada` exige comentario.
- La IA nunca reemplaza la decisión humana: aplicar sugerencias es una acción explícita, validada y auditada (`APLICAR_SUGERENCIAS_RAG`).

## Novedades U3

### F1 — Funcionalidades pendientes e ingesta documental

- **RF07 — Tickets por servicio:** el dashboard muestra una tabla agregada con la cantidad de tickets por servicio.
- **RF09 — Usuarios y catálogo de servicios:** el Administrador crea, edita y activa/desactiva usuarios (contraseña cifrada, sin borrado físico) y servicios. Se impide la auto-desactivación, el auto-cambio de rol y desactivar al último administrador activo. Toda acción queda auditada.
- **RF10 — Auditoría:** pantalla `/admin/auditoria` con filtros por texto, módulo, acción, usuario y rango de fechas, y paginación.
- **Aplicar sugerencias RAG (human-in-the-loop):** el botón «Aplicar sugerencias al ticket» actualiza servicio, categoría, prioridad y clasificación propuestas sobre un ticket no cerrado, valida la categoría del servicio y audita la acción.
- **Importación de manuales PDF/MD:** Supervisor y Administrador suben un archivo (máx. 5 MB), revisan la extracción y editan los fragmentos antes de confirmar. El `.md` se divide por encabezados `##` y el PDF por párrafos (máx. 30 fragmentos, 9000 caracteres cada uno). Al confirmar se crean artículos activos por fragmento, se guarda el original en almacenamiento privado (`storage/app/private/documentos_kb`) con hash SHA-256 y se registra `IMPORTAR_DOCUMENTO_KB`. El contenido queda disponible de inmediato para FULLTEXT y RAG, y el original solo se descarga con autorización.
- **Limitación:** no se aplica OCR; un PDF escaneado sin texto seleccionable debe convertirse antes. Tablas y formatos complejos pueden perder estructura. Los manuales públicos usados en la prueba están citados con autor, fuente, licencia y SHA-256 en [`docs/manuales/README.md`](docs/manuales/README.md).

### F2 — Modelo, métodos, dataset y herramientas experimentales

- **`App\Enums\MetodoIa`:** `Asistente_RAG` (operación), `LLM_Sin_Contexto` (sin recuperación) y `Recuperacion_KB` (artículo principal sin LLM, `prioridad_sugerida = null`).
- **Dataset sintético versionado (español, CC0-1.0):** `06_Investigacion/dataset/corpus_v1.json` (18 artículos `KB-EVAL-001..018`) y `casos_v1.json` (30 casos `EVAL-001..030`), con hashes SHA-256 verificados.
- **Comandos:**

```bash
php artisan ia:verificar-modelo [--solo-listar]

php artisan rag:experiment --metodo=Asistente_RAG,LLM_Sin_Contexto,Recuperacion_KB \
  --casos=EVAL-001,EVAL-003 --intentos=1 --espera-ms=0 --pausa-ms=2500 \
  --repeticiones=1 --run-id=mi-corrida

php artisan rag:metrics --run-id=mi-corrida
php artisan rag:validar --run-id=mi-corrida --estricto --guardar
php artisan rag:evaluacion-humana exportar --run-id=mi-corrida
php artisan rag:evaluacion-humana consolidar --run-id=mi-corrida --entrada=<csv>
php artisan rag:reproducibilidad --run-id=mi-corrida
```

Los detalles de opciones, salidas y formato están en [`docs/asistente_rag.md`](docs/asistente_rag.md) y [`06_Investigacion/resultados/README.md`](06_Investigacion/resultados/README.md).

### F3 — Seguridad, E2E y validación

- `SeguridadMatrizTest` (9 pruebas): IDOR entre solicitantes y entre técnicos, permisos de KB, bloqueo de rutas de administración e invitados y CSRF real (HTTP 419).
- E2E con Playwright Core + Chrome/Edge del sistema, stub HTTP local de Gemini vía `GEMINI_BASE_URL` y BD aislada `helpdesk_rag_db_e2e`: 17 pasos, 10 capturas PNG, `resultado: ok`, 0 errores JavaScript, 1 llamada al stub.
- `rag:validar`: 6/6 verificaciones OK en ambas corridas reales, con filas fallidas contadas en el denominador.

## Asistente RAG

1. `KnowledgeRetriever` recupera hasta 5 artículos activos con FULLTEXT sobre `titulo`, `sintomas_problema`, `pasos_solucion` y `palabras_clave`.
2. Prioriza el servicio del ticket, luego búsqueda global y finalmente respaldo por categoría/servicio.
3. `AsistenteRagService` construye el prompt con instrucciones, ticket, contexto y esquema JSON (o lo omite en `LLM_Sin_Contexto` / `Recuperacion_KB`).
4. `GeminiClient` llama a la API con timeout, temperatura y límite de tokens configurados; extrae la primera parte de texto visible e ignora `thought: true`.
5. Se persisten método, prompt, respuesta cruda, JSON validado, fuentes, scores, tokens, latencia, confianza, modelo y estado.
6. La recomendación queda `Pendiente` hasta la decisión del técnico.

Arquitectura, prompts, comandos y evidencia real: [`docs/asistente_rag.md`](docs/asistente_rag.md).

## Experimento y resultados U3

Corrida principal `u3-formal-reducido-flashlite-2026-12-21` (9 casos × 3 métodos × 1 repetición = 27 filas; `gemini-3.5-flash-lite`, respaldo `gemini-3.5-flash`): **24 exitosas / 3 errores**, `validacion.json` **6/6 OK**.

| Método | n | Exitosas | Acc. servicio/categoría | Acc. prioridad | Macro F1 | P@5 | R@5 | MRR | Latencia mediana (ms) |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| `Asistente_RAG` | 9 | 9 | 100,0 % | 22,2 % | 100,0 % | 0,267 | 1,000 | 1,000 | 7 278 |
| `LLM_Sin_Contexto` | 9 | 6 | 66,7 % | 0,0 % | 72,2 % | — | — | — | 8 278 |
| `Recuperacion_KB` | 9 | 9 | 100,0 % | 0,0 % | 100,0 % | 0,267 | 1,000 | 1,000 | 52 |

- Los errores de `LLM_Sin_Contexto` (EVAL-001 y EVAL-015 con HTTP 503; EVAL-017 con timeout de 120 s) se cuentan como fallo.
- La corrida de incidencia `u3-formal-reducido-2026-12-21` con `gemini-helium` (10 casos, 30 filas, 16 exitosas / 14 errores: 7 HTTP 503, 6 timeouts y 1 HTTP 429) se conserva como evidencia de la inestabilidad del proveedor y no como referencia de calidad.
- **Limitaciones:** resultados exploratorios con n = 9, un modelo efectivo por corrida e intervalos de confianza amplios; la cuota gratuita de Gemini (20 solicitudes/día/modelo) impidió ampliar a 30 casos. No se afirma superioridad estadística. **No hay notas humanas reales**: los cuadernillos ciegos (24 y 16 ítems) están listos, pero no se simularon puntuaciones (GAP-03).

Artefactos públicos (resultados, métricas, validación, intervalos, cuadernillos sin mapa, verificaciones de modelo y reproducibilidad sin `mapa_metodos.csv`): [`06_Investigacion/resultados/README.md`](06_Investigacion/resultados/README.md). Informe: [`docs/HelpDesk_RAG_Informe_Final_Grupo02`](docs/HelpDesk_RAG_Informe_Final_Grupo02.pdf). Artículo: [`06_Investigacion/articulo.md`](06_Investigacion/HelpDeskRAG-ArticuloU3.pdf).

## Pruebas

La suite usa una base separada para no tocar los datos de demostración:

```bash
mysql -u root -e "CREATE DATABASE IF NOT EXISTS helpdesk_rag_db_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
php artisan test
vendor\bin\pint --test
```

Resultado vigente: **219 pruebas / 1769 aserciones**, 0 fallos (referencia: 129,53 s el 21/12/2026; 189,24 s en la ejecución de cierre del 25/12/2026).

- `RefreshDatabase` en la mayoría de suites.
- `DatabaseTruncation` + `ResetsTruncatedDatabase` en las suites que dependen de FULLTEXT, porque InnoDB no refleja de forma fiable filas insertadas dentro de una transacción abierta.
- Suites U3 nuevas o ampliadas: `DashboardTest`, `AuditoriaPanelTest`, `AdminUsuariosTest`, `AdminServiciosTest`, `RagApplySuggestionsTest`, `ImportacionDocumentoKbTest`, `AsistenteRagMetodosTest`, `GeminiClientTest`, `EvaluacionRagDatasetTest`, `ExperimentoRagTest`, `MetricasRagTest`, `EvaluacionHumanaRagTest`, `PaqueteReproducibilidadRagTest`, `ValidacionExperimentoRagTest` y `SeguridadMatrizTest`.
- Gemini se prueba con `Http::fake()` y `Http::preventStrayRequests()`: mismo flujo de aplicación, sin llamadas reales ni costo.
- E2E de navegador (determinista):

```bash
npm install
npm run e2e
```

Usa Playwright Core con Chrome/Edge del sistema, un stub HTTP local de Gemini (`GEMINI_BASE_URL`), la BD aislada `helpdesk_rag_db_e2e` y evita tocar la BD de demostración. Reporte y capturas: `docs/evidencias/e2e/`.

Estrategia, 40 casos representativos y brechas: [`docs/pruebas.md`](docs/pruebas.md). Matriz requisito–módulo–prueba: [`docs/trazabilidad.md`](docs/trazabilidad.md).

## Seguridad

- Login con rate limiting (5 intentos / 60 s), verificación de usuario activo y regeneración de sesión.
- Políticas por recurso y middleware de roles.
- Form Requests con validación del servidor; escape Blade y CSRF (verificado con HTTP 419 real).
- Eloquent/Query Builder con bindings; comodines `LIKE` escapados.
- Evidencias con extensión y tamaño permitidos, nombre saneado, ruta confinada y validación de pertenencia.
- Middleware global `SecurityHeaders` con CSP, `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, `Permissions-Policy` y `Cache-Control`.
- HSTS solo en producción con HTTPS.
- Sesiones cifradas y cookies `HttpOnly` / `SameSite=Lax`.
- `.env` ignorado por Git; sin claves ni contraseñas reales en el repositorio. `.env.example` mantiene vacíos `APP_KEY`, `GEMINI_API_KEY` y `DB_PASSWORD`.
- Documentos originales importados en almacenamiento privado con descarga autorizada.
- Matriz de roles y CSRF: `SeguridadMatrizTest` (9 pruebas); E2E con `POST` sin CSRF → 419 y Solicitante en `/admin` → 403.

Detalle y checklist de producción: [`docs/seguridad.md`](docs/seguridad.md). Verificación final de entrega: [`docs/evidencias/verificacion_final.md`](docs/evidencias/verificacion_final.md).

## Estructura

```text
Avance_U3/
├── app/
│   ├── Console/Commands/     # ia:verificar-modelo, rag:experiment, rag:metrics, rag:validar,
│   │                         # rag:evaluacion-humana, rag:reproducibilidad
│   ├── Contracts/            # LlmClient
│   ├── Enums/                # MetodoIa
│   ├── Http/                 # Controllers, Middleware, Requests
│   ├── Models/               # Modelos Eloquent
│   ├── Policies/             # Autorización por recurso
│   ├── Providers/            # Bind LlmClient → GeminiClient
│   └── Services/
│       ├── Kb/               # DocumentoManualExtractor (PDF/MD)
│       ├── Llm/              # GeminiClient, LlmResponse, LlmException
│       └── Rag/              # AsistenteRagService, KnowledgeRetriever, Evaluacion/*
├── database/
│   ├── migrations/           # 8 migraciones (incluye campos de documento en KB)
│   ├── seeders/              # Catálogos, datos sintéticos, EvaluacionRagSeeder
│   ├── script_sql.sql        # Esquema consolidado U3 (15 tablas)
│   └── dump.sql              # Esquema + datos semilla
├── docs/                     # Documentación técnica, informe U3, evidencias, manuales, sustentación e historico_U2
├── e2e/                      # Playwright Core: run.mjs, preparar_db.php
├── 06_Investigacion/         # Artículo, dataset, figuras, resultados y reproducibilidad
├── resources/views/          # Blade
├── routes/web.php
├── tests/                    # 219 pruebas
├── README.md
└── phpunit.xml
```

## Documentación

| Documento | Contenido |
|---|---|
| [`docs/HelpDesk_RAG_Informe_Final_Grupo02`](docs/HelpDesk_RAG_Informe_Final_Grupo02.pdf) · [DOCX](docs/HelpDesk_RAG_Informe_Final_Grupo02.docx) · [PDF](docs/HelpDesk_RAG_Informe_Final_Grupo02.pdf) | Informe del Tercer Avance (F0–F6). |
| [`06_Investigacion/articulo.md`](06_Investigacion/HelpDeskRAG-ArticuloU3.md) · [PDF](06_Investigacion/HelpDeskRAG-ArticuloU3.pdf) | Artículo científico experimental y anexos de reproducción. |
| [`docs/arquitectura.md`](docs/arquitectura.md) | Arquitectura, capas, flujos, despliegue y decisiones. |
| [`docs/erd.md`](docs/erd.md) · [`docs/base_de_datos.md`](docs/base_de_datos.md) | ERD, diccionario de datos, integridad, scripts SQL y validación. |
| [`docs/seguridad.md`](docs/seguridad.md) | Controles, pruebas, OWASP y checklist de producción. |
| [`docs/pruebas.md`](docs/pruebas.md) · [`docs/trazabilidad.md`](docs/trazabilidad.md) | Estrategia y resultados de pruebas; requisito–módulo–prueba y brechas. |
| [`docs/asistente_rag.md`](docs/asistente_rag.md) | RAG, métodos, prompts, configuración, comandos y evidencia real. |
| [`docs/manual_tecnico.md`](docs/manual_tecnico.md) · [`docs/manual_usuario.md`](docs/manual_usuario.md) · [`docs/despliegue.md`](docs/despliegue.md) | Guía técnica, guía de usuario por rol e instalación/restauración. |
| [`docs/historico_U2/autenticacion.md`](docs/historico_U2/autenticacion.md) · [`docs/historico_U2/tickets.md`](docs/historico_U2/tickets.md) · [`docs/historico_U2/base_conocimiento.md`](docs/historico_U2/base_conocimiento.md) | Documentos de módulo del Avance U2 (históricos; ver estado vigente en `docs/seguridad.md`, `docs/trazabilidad.md` e `docs/informe_u3.md`). |
| [`docs/evidencias/F1_manuales_reales.md`](docs/evidencias/F1_manuales_reales.md) · [`docs/evidencias/F2_dataset.md`](docs/evidencias/F2_dataset.md) · [`docs/evidencias/F2_modelo_gemini.md`](docs/evidencias/F2_modelo_gemini.md) · [`docs/evidencias/F3_seguridad_validacion.md`](docs/evidencias/F3_seguridad_validacion.md) | Evidencias técnicas F1–F3. |
| [`docs/evidencias/verificacion_final.md`](docs/evidencias/verificacion_final.md) | Verificación final de calidad, artefactos, secretos y protección de rutas. |
| [`docs/evaluacion/rubrica_evaluacion_humana.md`](docs/evaluacion/rubrica_evaluacion_humana.md) | Rúbrica 1–5, procedimiento ciego y consolidación (sin notas simuladas). |
| [`docs/manuales/README.md`](docs/manuales/README.md) | Procedencia, licencia y SHA-256 de los manuales públicos de muestra. |
| [`docs/sustentacion/guion_demo.md`](docs/sustentacion/guion_demo.md) · [`docs/sustentacion/checklist.md`](docs/sustentacion/checklist.md) · [`docs/sustentacion/ensayo_demo.md`](docs/sustentacion/ensayo_demo.md) | Guion de demostración, checklist de entrega/sustentación y registro del ensayo de demo. |
| [`docs/sustentacion/Presentacion_Final.pptx`](docs/sustentacion/Presentacion_Final.pptx) | Presentación final de sustentación (arquitectura, flujos, seguridad, IA, resultados y límites). |
| [`06_Investigacion/resultados/README.md`](06_Investigacion/resultados/README.md) | Índice, hashes y regeneración de los artefactos experimentales. |
| [`docs/00_inventario.md`](docs/00_inventario.md) · [`docs/00_politica_entregables.md`](docs/00_politica_entregables.md) · [`docs/00_riesgos_secretos.md`](docs/00_riesgos_secretos.md) | Inventario, política de entregables y riesgos de secretos. |
| [`docs/historico_U2/`](docs/historico_U2/) | Material histórico del Avance U2 (`informe_u2.md`, DOCX/PDF, capturas, `Documentacion.zip`, `md_a_docx.py` y docs de módulo), conservado como referencia sin rotularlo como actual. |
| [`docs/md_a_docx_u3.py`](docs/md_a_docx_u3.py) | Script auxiliar de conversión Markdown → DOCX de U3. |
| [`docs/md_a_pdf_u3.py`](docs/md_a_pdf_u3.py) · [`docs/render_pdf_u3.mjs`](docs/render_pdf_u3.mjs) | Generación de los PDF de U3 desde Markdown (portada + HTML + Chromium/Playwright). |

## Limitaciones conocidas

- **Alcance de requisitos:** 12/12 RF cumplidos (RF02 sin TXT por seguridad; RF08 con gestión para Supervisor/Administrador y consulta para Técnico) y 10/12 RNF cumplidos; **RNF09** (sin prueba de carga formal; k6 fuera de alcance) y **RNF11** (Git local sin remoto/CI) son parciales.
- **RF09:** usuarios y servicios se crean, editan y activan/desactivan; no hay borrado físico ni reseteo masivo de contraseñas (decisión D1).
- **Importación de manuales:** sin OCR; PDF escaneados deben convertirse antes. Tablas y formatos complejos pueden perder estructura.
- **Experimento:** n = 9 en la corrida principal, un modelo efectivo y cuota gratuita de 20 solicitudes/día/modelo; resultados exploratorios con intervalos amplios y sin afirmar superioridad estadística. La ampliación a 30 casos queda sujeta a cuota.
- **Evaluación humana:** sin notas de evaluadores reales; el instrumento y la consolidación están probados, pero no se simulan puntuaciones (GAP-03).
- **E2E y suite:** usan un stub HTTP local de Gemini; las llamadas reales se evidencian aparte en las verificaciones de modelo y en las corridas F3.5.
- **Dependencias:** `composer audit --locked` (21/12/2026) reporta 73 avisos en 12 paquetes (10 alta, 51 media, 12 baja); no se actualizaron dependencias en U3.
- **CSP:** corregida el 25/12/2026; el filtro de categorías por servicio de la importación se carga desde `public/assets/js/kb-importar.js` y el E2E posterior cerró con 0 errores JavaScript. La validación del servidor se mantiene.
- **Despliegue público:** sitio `https://u3-helpdeskrag.infinityfree.me/login` verificado en login y dashboard de Administrador (25/12/2026, 0 errores JavaScript); no se probaron flujos de escritura ni el resto de roles en producción. No se tocó `GRUPO_02/HelpDesRAG/htdocs/` ni se sobrescribió `GRUPO_02/HelpDesRAG.zip`.
- **API REST:** no aplica; monolito MVC con rutas web y sin endpoints REST.
- **Turnitin:** exceptuado por el docente; punto de rúbrica otorgado a favor; sin comprobante.
- **k6:** fuera de alcance de U3; `AUDITORIA_K6` y `helpers/report.js` permanecen intactos.
- **Repositorio:** local, rama `u3`, sin push ni CI; la publicación la realiza el grupo al finalizar.

El detalle de brechas y su justificación está en [`docs/trazabilidad.md`](docs/trazabilidad.md) y [`docs/pruebas.md`](docs/pruebas.md).
