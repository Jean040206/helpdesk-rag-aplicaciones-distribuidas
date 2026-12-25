# Arquitectura — HelpDesk RAG (Avance U3)

**Proyecto:** HelpDesk RAG — Plataforma web para gestión inteligente de tickets y soporte TI  
**Curso:** Aplicaciones Distribuidas I — T1  
**Grupo:** 02  
**Árbol de trabajo:** `GRUPO_02/Avance_U3`  
**Fecha de actualización:** 25/12/2026

Este documento describe la arquitectura implementada en el Avance U3 a partir del código real (`app/`, `routes/`, `config/`, `database/`, `resources/views/`) y de la documentación y evidencias U3. No describe funcionalidades que no existan en el árbol de trabajo. El modelo de datos y su diccionario se detallan en [`erd.md`](erd.md); la operación de base de datos, en [`base_de_datos.md`](base_de_datos.md).

## 1. Contexto y alcance

HelpDesk RAG es una aplicación web monolítica Laravel 13 (PHP ≥ 8.3; entorno local PHP 8.5.12) para registrar, clasificar, asignar y resolver tickets de soporte TI. Sobre ese flujo incorpora una base de conocimiento con búsqueda FULLTEXT y un asistente RAG que recupera artículos y genera una recomendación con Google Gemini, sujeta a decisión humana obligatoria. En U3 se añadieron la gestión administrativa completa, la importación de manuales PDF/Markdown, la aplicación de sugerencias RAG al ticket, la evaluación comparativa de métodos de IA y los instrumentos de validación y reproducibilidad.

| Elemento | Decisión de alcance |
|---|---|
| Despliegue | Local en XAMPP (Apache/MySQL-MariaDB) y sitio público `https://u3-helpdeskrag.infinityfree.me/login`, verificado el 25/12/2026 en login y dashboard de Administrador (0 errores JavaScript); flujos de escritura y demás roles no probados en producción. |
| Repositorio | Git local, rama `u3`, **sin remoto ni CI** (decisión E1). |
| Prueba de carga | **Fuera de alcance**: k6 no se ejecutó ni se modificó `AUDITORIA_K6`. |
| IA | Dependencia externa de Google Gemini (`generateContent`); la ausencia o falla de la API se registra como error y no se inventa una recomendación. |
| Evaluación | Los comandos experimentales son CLI y no modifican el flujo operativo del ticket. |
| Datos | Usuarios, tickets, artículos y dataset de evaluación son sintéticos. |

### Actores y roles

| Actor | Uso principal |
|---|---|
| Solicitante | Registra tickets con evidencias, consulta los propios, comenta mientras no estén cerrados, edita un ticket propio mientras esté Abierto y cierra el suyo cuando está Resuelto. |
| Supervisor | Ve la operación global, asigna técnico y prioridad, avanza estados, consulta/gestiona la base de conocimiento, genera y decide recomendaciones RAG y aplica sugerencias. |
| Técnico | Ve sus tickets asignados, comenta, avanza el estado de sus tickets sin saltos, consulta artículos activos, genera y decide recomendaciones RAG y aplica sugerencias en sus tickets. |
| Administrador | Gestiona usuarios, roles y servicios del catálogo, consulta auditoría y la bitácora RAG, y conserva las capacidades de supervisión sobre tickets y conocimiento. |
| Ejecutor experimental (CLI) | Investiga métricas y reproducibilidad con `rag:experiment`, `rag:metrics`, `rag:validar`, `rag:evaluacion-humana` y `rag:reproducibilidad`. |

La matriz completa de permisos y su verificación están en [`trazabilidad.md`](trazabilidad.md) y [`pruebas.md`](pruebas.md).

## 2. Vista de contexto

```mermaid
flowchart LR
    USR["Usuarios web<br/>Solicitante, Supervisor, Técnico, Administrador"] -->|HTTP local| APP["HelpDesk RAG<br/>Laravel 13 / PHP"]
    OPE["Operador CLI<br/>comandos rag:*"] --> APP
    APP -->|Eloquent / PDO| DB[("MariaDB 10.11<br/>XAMPP local")]
    APP -->|documentos y artefactos| FS[("storage/app/private")]
    APP -->|HTTPS generateContent| GEM["Google Gemini API"]
    E2E["Suite E2E Playwright<br/>(fuera de la app)"] -.->|HTTP local| APP
    E2E -.->|stub HTTP local| STUB["Stub de Gemini"]
    APP -.->|en pruebas HTTP simuladas| FAKE["Http::fake()"]
```

- La aplicación web y los comandos CLI comparten el mismo código de dominio y la misma base de datos local.
- El navegador nunca recibe la API key. La clave vive solo en `.env` local (ignorado por Git) y se envía a Gemini en la cabecera `x-goog-api-key`.
- La suite PHPUnit usa `helpdesk_rag_db_test` y simulaciones HTTP; el E2E usa `helpdesk_rag_db_e2e` y un stub local de Gemini. La evidencia real de Gemini se documenta aparte en `docs/evidencias/F2_modelo_gemini.md` y `docs/evidencias/F3_seguridad_validacion.md`.

## 3. Vista de contenedores y componentes

```mermaid
flowchart TB
    subgraph Navegador["Navegador del usuario"]
        VIEW["Vistas Blade + Bootstrap 5<br/>formularios, navegación, panel RAG"]
    end

    subgraph Laravel["Aplicación Laravel (app/) "]
        ROUTES["routes/web.php"]
        MW["Middleware<br/>SecurityHeaders, EnsureUserIsActive, role, auth, throttle"]
        CTRL["Controladores<br/>Ticket, AsistenteRag, KB, DocumentoKb, Admin, Auditoría..."]
        REQ["Form Requests + validaciones"]
        POL["Políticas<br/>TicketPolicy, BaseConocimientoPolicy, EvaluacionRagPolicy"]
        SVC["Servicios de dominio<br/>AsistenteRagService, KnowledgeRetriever, GeminiClient, DocumentoManualExtractor"]
        EVAL["Servicios de evaluación<br/>Dataset, Experimento, Métricas, Evaluación humana, Validador"]
        MODEL["Modelos Eloquent"]
        CMD["Comandos CLI<br/>rag:experiment, rag:metrics, rag:validar, rag:evaluacion-humana, rag:reproducibilidad, ia:verificar-modelo"]
    end

    subgraph Datos["Persistencia local"]
        DB[("MariaDB: helpdesk_rag_db / *_test / *_eval / *_e2e")]
        PRIV[("storage/app/private<br/>ticket_evidencias, documentos_kb, importaciones_kb, experimentos, reproducibilidad")]
    end

    GEM["Google Gemini API<br/>generateContent"]
    BROW["Navegador"]

    BROW --> VIEW
    VIEW -->|HTTP local + CSRF| ROUTES --> MW --> CTRL
    CTRL --> REQ
    CTRL --> POL
    CTRL --> SVC
    CMD --> EVAL
    EVAL --> SVC
    EVAL --> MODEL
    SVC --> MODEL
    CTRL --> MODEL
    MODEL --> DB
    CTRL --> PRIV
    CMD --> PRIV
    SVC -->|HTTPS con timeout| GEM
```

| Contenedor / componente | Responsabilidad |
|---|---|
| Navegador | Interfaz Blade con Bootstrap 5, navegación por rol, formularios con CSRF, panel RAG en el detalle del ticket y bitácora de evaluaciones. |
| `routes/web.php` | Define las rutas web, agrupadas por `guest`, `auth` y `role:Administrador`; no existe capa API REST ni SPA. |
| Middleware | Seguridad transversal: cabeceras/CSP, bloqueo y cierre de sesión de usuarios inactivos, control de rol por alias `role`, autenticación y límite de tasa en la generación RAG. |
| Controladores | Orquestan la petición HTTP, autorizan con políticas, validan con Form Requests, persisten mediante modelos/servicios y registran auditoría. |
| Form Requests | Validación de entrada y reglas de negocio de formato (categoría perteneciente al servicio, evidencias, decisiones RAG, etc.). |
| Políticas | Autorización por rol, propiedad, asignación y estado del ticket; también para la KB y las evaluaciones RAG. |
| Servicios de dominio | Recuperación FULLTEXT, orquestación RAG, cliente Gemini, extracción/fragmentación de manuales PDF/Markdown. |
| Servicios de evaluación | Dataset versionado, ejecución del experimento, cálculo de métricas, evaluación humana y validación del experimento. |
| Modelos Eloquent | Acceso a las 14 tablas de negocio, relaciones, *casts*, alcances de visibilidad y registro de auditoría. |
| Comandos CLI | Instrumentos de verificación de modelo, experimento, métricas, validación, evaluación humana y empaquetado reproducible. |
| MariaDB/InnoDB | Persistencia relacional local con índices BTREE, FULLTEXT y restricciones referenciales. |
| `storage/app/private` | Evidencias de tickets, documentos KB importados, temporales de importación, resultados experimentales y paquetes de reproducibilidad (fuera de Git). |
| Google Gemini API | Servicio externo de generación de texto/JSON. |

No se utilizan colas asíncronas, trabajos en segundo plano ni WebSockets: `QUEUE_CONNECTION=sync`, las peticiones RAG son síncronas y los comandos experimentales se ejecutan en primer plano.

## 4. Capas MVC, servicios y políticas

### 4.1 Enrutamiento, middleware y controles transversales

`routes/web.php` contiene las rutas de la aplicación. Los comandos Artisan de `app/Console/Commands` se registran automáticamente por Laravel; `routes/console.php` solo conserva el comando de ejemplo `inspire`.

| Grupo / ruta | Prefijo o nombre | Middleware / control |
|---|---|---|
| Login / logout | `GET /login`, `POST /login`, `POST /logout` | `guest` para login; `auth` para logout; límite de 5 intentos por 60 s y bloqueo temporal en `AuthController`. |
| Dashboard y tickets | `/dashboard`, `/tickets` (resource), `tickets.assign`, `tickets.status`, `tickets.comment`, `tickets.evidence.download` | `auth`, CSRF, `EnsureUserIsActive`; autorización por política en cada acción. |
| Generación RAG | `POST /tickets/{ticket}/rag` (`tickets.rag.generate`) | `auth` + `throttle:6,1` (6 solicitudes/minuto) + `TicketPolicy::generateRag`. |
| Decisión y aplicación RAG | `POST /tickets/{ticket}/rag/{evaluacion}/decision` (`tickets.rag.decision`), `POST .../aplicar` (`tickets.rag.apply`) | `auth` + `TicketPolicy::decideRag`; validación de pertenencia evaluación-ticket. |
| Bitácora RAG | `GET /rag/evaluaciones` (`rag.index`), `GET /rag/evaluaciones/{evaluacion}` (`rag.show`) | `auth` + `EvaluacionRagPolicy` (global para Supervisor/Administrador; técnico solo detalle de sus tickets asignados). |
| Base de conocimiento | `/kb` (resource `kb`), `/kb/{articulo}/documento` (`kb.documento.download`) | `auth` + `BaseConocimientoPolicy`. |
| Importación de manuales | `GET/POST /kb/importar`, `POST /kb/importar/confirmar` | `auth` + `BaseConocimientoPolicy::create` (Supervisor/Administrador). |
| Administración | `/admin`, `/admin/auditoria` y grupo `/admin` (`usuarios.*`, `servicios.*` con prefijo `admin.`) | `auth` + `role:Administrador`. |

Controles transversales:

- **`SecurityHeaders` (global):** aplica `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy`, `Permissions-Policy`, `Cross-Origin-Opener-Policy`, `Cross-Origin-Resource-Policy`, `Cache-Control: no-store`/`Pragma`/`Expires`, `X-Permitted-Cross-Domain-Policies` y una CSP que permite `self` y el CDN de Bootstrap (`cdn.jsdelivr.net`). Solo añade HSTS e `upgrade-insecure-requests` cuando la petición es HTTPS (en local HTTP no rompe el acceso).
- **`EnsureUserIsActive` (grupo web):** si el usuario autenticado fue desactivado, registra `SESION_INACTIVA`, cierra sesión, invalida la sesión y regenera el token CSRF.
- **`RoleMiddleware` (alias `role`):** comprueba `Usuario::hasRole()`, audita `ACCESO_DENEGADO` y responde HTTP 403.
- **Sesión y CSRF:** sesiones en archivo cifradas (`SESSION_ENCRYPT=true`), token CSRF en formularios y metaetiqueta; el límite de intentos de login usa `RateLimiter`.
- **Pruebas de seguridad:** `SecurityHardeningTest` y `SeguridadMatrizTest` cubren cabeceras, CSP, IDOR entre solicitantes/técnicos, rutas de evidencias, comodines de búsqueda y CSRF real (HTTP 419). El E2E verifica además 419 sin token y 403 en `/admin` para un Solicitante.

### 4.2 Controladores y vistas

| Controlador | Acciones principales | Responsabilidad |
|---|---|---|
| `AuthController` | `create`, `store`, `destroy` | Login con límite de intentos, bloqueo temporal, cierre de sesión y auditoría (`LOGIN_EXITOSO`, `LOGIN_FALLIDO`, `LOGIN_BLOQUEADO`, `LOGOUT`). |
| `DashboardController` | `index` | Totales de tickets visibles según rol (`scopeVisiblesPara`), estados abiertos/en atención/resueltos, últimos tickets, artículos activos y agrupación por servicio. |
| `TicketController` | `index`, `create`, `store`, `show`, `edit`, `update`, `destroy`, `assign`, `updateStatus`, `comment`, `downloadEvidence` | Ciclo de vida del ticket, filtros y búsqueda escapada, paginación de 10, carga de hasta 5 evidencias (JPG/JPEG/PNG/PDF/DOCX, máx. 2 MB c/u) en `storage/app/private/ticket_evidencias/{id_ticket}`, transacciones con historial y auditoría, y descarga autorizada. |
| `AsistenteRagController` | `generate`, `decide`, `apply`, `index`, `show` | Generación RAG (método opcional validado por `MetodoIa`), decisión humana, aplicación de sugerencias de servicio/categoría/prioridad, bitácora y detalle de evaluaciones. |
| `BaseConocimientoController` | `index`, `create`, `store`, `show`, `edit`, `update`, `destroy` | CRUD de artículos, búsqueda FULLTEXT, filtros y protección contra eliminación de artículos con evaluaciones o fuentes RAG (se desactivan). |
| `DocumentoKbController` | `create`, `preview`, `confirm`, `download` | Importación de manuales PDF/Markdown (máx. 5 MB, hasta 30 fragmentos), verificación de hash, creación transaccional de artículos y descarga autorizada del documento original. |
| `AdminController` | `index` | Vista de roles y usuarios con conteo de usuarios por rol. |
| `UsuarioController` | `create`, `store`, `edit`, `update`, `toggle` | Alta/edición de usuarios, hash bcrypt con `Hash::make`, cambio de rol y activación/desactivación auditada. |
| `ServicioController` | `index`, `create`, `store`, `edit`, `update`, `toggle` | Gestión del catálogo de servicios y activación/desactivación auditada. |
| `AuditoriaController` | `index` | Bitácora filtrable por acción, usuario y ticket, con detalle de eventos. |

Las vistas están en `resources/views`: `layouts/app.blade.php`, `auth/login.blade.php`, `dashboard.blade.php`, `tickets/*` (incluye el parcial `tickets/_rag.blade.php` con el panel RAG), `kb/*` (incluye `importar` e `importar_preview`), `rag/index.blade.php`, `rag/show.blade.php`, `admin/*` y `errors/403.blade.php`. La interfaz usa Blade con Bootstrap 5 e iconos de Bootstrap Icons desde CDN, más recursos locales en `public/assets`.

### 4.3 Form Requests y validación

| Clase | Uso y reglas relevantes |
|---|---|
| `TicketRequest` | Servicio existente, categoría existente y perteneciente al servicio (`Rule::exists` con `id_servicio_default`), prioridad existente, asunto 5–180, descripción 20–5000, hasta 5 evidencias con `mimes:jpg,jpeg,png,pdf,docx` y máximo 2048 KB cada una. |
| `AssignTicketRequest` | Asignación de técnico activo con rol Técnico y prioridad del catálogo. |
| `UpdateTicketStatusRequest` | Nuevo estado, diagnóstico, solución aplicada y observación; la regla de solución obligatoria al resolver se refuerza en el controlador. |
| `TicketCommentRequest` | Comentario de seguimiento con tipo permitido (`Comentario`, `Diagnostico`, `Solucion`). |
| `BaseConocimientoRequest` | Artículo KB: servicio, categoría coherente con el servicio, tipo de documento permitido, título, síntomas, pasos, palabras clave y `activo`; el alta manual no asigna campos de documento. |
| `RagDecisionRequest` | Decisión `Aceptada`, `Modificada` o `Descartada`; `Modificada` exige `solucion_final_tecnico`; `Descartada` exige `comentario_tecnico`. |
| `ServicioRequest` | Código y nombre únicos, descripción y estado activo. |
| `UsuarioRequest` | Código institucional y correo únicos, rol existente, nombre, dependencia, especialidad opcional, contraseña y estado. |

Además, `DocumentoKbController` valida directamente la carga de manuales (`archivo`: file, máx. 5120 KB, extensiones `pdf,md`, MIME PDF/texto) y el formulario de confirmación (token UUID, servicio, categoría coherente, tipo de documento, síntomas, palabras clave y 1–30 fragmentos con contenido de 20 a 9000 caracteres). `AsistenteRagController::generate` valida `metodo_ia` contra el enum `MetodoIa`.

### 4.4 Políticas y autorización

Las políticas se registran en `AppServiceProvider::boot()` mediante `Gate::policy(...)`:

| Política | Métodos | Regla implementada |
|---|---|---|
| `TicketPolicy` | `viewAny`, `view`, `create`, `update`, `delete`, `assign`, `updateStatus`, `comment`, `viewRag`, `generateRag`, `decideRag` | `view`: Administrador/Supervisor, solicitante o técnico asignado. `update`: Administrador o solicitante propio con ticket Abierto. `delete`: solo Administrador. `assign`: Administrador/Supervisor y ticket no Resuelto/Cerrado. `updateStatus`: Administrador/Supervisor con reglas de no reapertura, no retorno a Abierto y técnico asignado para estados posteriores; Técnico asignado solo `Asignado→En Proceso` o `En Proceso→Resuelto`; Solicitante solo cierra su ticket `Resuelto→Cerrado`. `comment`: no Cerrado y Administrador/Supervisor, solicitante o técnico asignado. `viewRag`: Administrador/Supervisor o técnico asignado; `generateRag`/`decideRag`: igual y ticket no Cerrado. |
| `BaseConocimientoPolicy` | `viewAny`, `view`, `create`, `update`, `delete` | Consulta: Administrador, Supervisor o Técnico (los artículos inactivos solo los ven Administrador/Supervisor). Gestión e importación: solo Administrador/Supervisor. |
| `EvaluacionRagPolicy` | `viewAny`, `view` | Bitácora global y cualquier detalle: Administrador/Supervisor. Técnico: solo detalle de evaluaciones cuyo ticket tenga asignado. |

### 4.5 Servicios de dominio y clases de apoyo

| Componente | Responsabilidad |
|---|---|
| `App\Contracts\LlmClient` | Contrato `generate(string $prompt, array $options = []): LlmResponse`; desacopla el proveedor de IA. |
| `App\Services\Llm\GeminiClient` | Implementación HTTP real de Gemini: valida la clave, construye el payload (`contents`, `systemInstruction`, `generationConfig`), envía `POST {base_url}/models/{modelo}:generateContent`, aplica respaldo de modelo y extrae la primera parte de texto visible ignorando partes `thought`. |
| `App\Services\Llm\LlmResponse` / `LlmException` | DTO de respuesta (contenido, modelo reportado, tokens, JSON crudo) y excepción del proveedor. |
| `App\Services\Rag\KnowledgeRetriever` | Recupera hasta `MAX_FUENTES = 5` artículos activos: FULLTEXT en el servicio del ticket → FULLTEXT global → respaldo por categoría y servicio. Normaliza la consulta (términos ≥ 3 caracteres, máximo 15), usa `MATCH ... AGAINST (? IN BOOLEAN MODE)` y ordena por score, fecha y ID. |
| `App\Services\Rag\AsistenteRagService` | Orquesta los tres métodos de `MetodoIa`, construye el prompt con instrucciones de sistema, ticket, artículos, catálogo de referencia y contrato JSON; llama al `LlmClient`, parsea y valida la respuesta (`posible_causa` y `solucion_recomendada` obligatorios) y persiste evaluación y fuentes en una transacción. |
| `App\Enums\MetodoIa` | Valores `Asistente_RAG`, `LLM_Sin_Contexto`, `Recuperacion_KB`; expone etiquetas, descripción y si usa recuperación/LLM. |
| `App\Services\Rag\RagException` | Error de contrato o parseo de la respuesta del modelo. |
| `App\Services\Kb\DocumentoManualExtractor` | Extrae texto de PDF (con `smalot/pdfparser`) o Markdown, valida firma `%PDF-` y contenido mínimo, sugiere título/palabras clave y fragmenta por secciones Markdown o bloques de hasta 9000 caracteres. Los PDF escaneados sin OCR no se importan. |
| `DatasetEvaluacionRag` | Carga y valida `casos_v1.json` y `corpus_v1.json`, versiones, hash SHA-256 del corpus, estratificación y coherencia casos-corpus. |
| `ExperimentoRagService` | Ejecuta casos × métodos × repeticiones sobre la BD del experimento: prepara tickets sintéticos `EVAL-RAG-###`, llama al servicio en modo ciego y sintético, registra cada intento y exporta `resultados.json`/`resultados.csv`. |
| `MetricasRagService` | Calcula accuracy de servicio/categoría/prioridad, macro Precision/Recall/F1, métricas de recuperación (P@5, R@5, MRR, Hit@1, Hit@5), latencias (media, mediana, P95, mín/máx), tokens, confianza y tasa de éxito/error; los errores cuentan en el denominador. |
| `EvaluacionHumanaRagService` | Exporta el cuadernillo ciego y el mapa confidencial de métodos; consolida notas humanas 1–5, promedios, distribución, índice de calidad y acuerdo entre evaluadores. |
| `ValidadorExperimentoRagService` | Verifica dataset, combinaciones esperadas, integridad de filas y CSV, resumen del manifiesto, coherencia de métricas y recalcula denominadores; puede guardar `validacion.json`. |

`AppServiceProvider::register()` enlaza `LlmClient::class` con `GeminiClient::class`. Los servicios se inyectan por constructor en controladores y comandos.

### 4.6 Modelos, persistencia y archivos

- **Modelos Eloquent:** `Rol`, `Servicio`, `Categoria`, `Prioridad`, `Estado`, `Usuario`, `Ticket`, `TicketEvidencia`, `TicketSeguimiento`, `TicketHistorial`, `BaseConocimiento`, `EvaluacionRag`, `AsistenteRagFuente`, `Auditoria`.
- **Claves y *casts* relevantes:** `EvaluacionRag` convierte `respuesta_estructurada` y `parametros` a `array`, `es_dato_sintetico` a booleano y `confianza` a flotante; `BaseConocimiento` convierte `activo` y `archivo_tamano`; `Ticket::scopeVisiblesPara()` restringe la consulta según rol (Administrador/Supervisor ven todo; Solicitante ve sus tickets; Técnico ve los asignados).
- **Auditoría:** `Auditoria::registrar()` se invoca en login/logout, tickets, asignación, cambio de estado, seguimiento, KB, importación, usuarios, servicios, RAG y decisiones; guarda módulo, acción, descripción, usuario y datos de la petición (IP y *user agent*).
- **Archivos privados:** el disco `local` apunta a `storage/app/private`. Rutas usadas:
  - `ticket_evidencias/{id_ticket}/...`: evidencias de tickets.
  - `documentos_kb/{sha256}.{pdf|md}`: documento original importado.
  - `importaciones_kb/{uuid}.{ext}` y `importaciones_kb/{uuid}.json`: temporales y metadatos de la vista previa de importación.
  - `experimentos/rag/{run_id}/`: `resultados.json`, `resultados.csv`, `metricas.json`, `validacion.json`.
  - `evaluacion_humana/{run_id}/`: cuadernillo ciego, mapa de métodos y `LEEME.txt`.
  - `reproducibilidad/rag/{run_id}/`: paquete reproducible con hashes.
- Las operaciones de base de datos críticas (creación de ticket, actualización, asignación, cambio de estado, persistencia RAG, confirmación de importación) usan `DB::transaction`. Los archivos físicos se escriben en disco y no participan de la transacción SQL; si una transacción falla después de escribir un archivo puede quedar un archivo huérfano (limitación conocida).

## 5. Módulos y requerimientos funcionales (RF01–RF12)

La correspondencia resumida con el código es la siguiente. El detalle de casos, pruebas y brechas está en [`trazabilidad.md`](trazabilidad.md) y [`pruebas.md`](pruebas.md).

| RF | Módulo / dominio | Componentes principales | Estado documentado |
|---|---|---|---|
| RF01 | Autenticación (M2) | `AuthController`, `EnsureUserIsActive`, `RoleMiddleware`, vista de login | Cumplido. Login por correo/contraseña, bloqueo de intentos, usuario activo, sesión regenerada y auditoría. |
| RF02 | Tickets (M3) | `TicketController::store`, `TicketRequest`, `Ticket`, `TicketEvidencia` | Cumplido con ajuste: se excluye `TXT` por seguridad; JPG/JPEG/PNG/PDF/DOCX, máx. 5 archivos de 2 MB; código `TKT-AAAA-NNNN`, estado inicial Abierto, historial y auditoría en transacción. |
| RF03 | Tickets (M3) | `TicketController::index`, `Ticket::scopeVisiblesPara` | Cumplido: búsqueda escapada, filtros combinables por servicio/estado/prioridad, paginación de 10 y alcance por rol. |
| RF04 | Tickets (M3) | `TicketController::show`, vistas `tickets/show` y parcial RAG | Cumplido: datos, evidencias, técnico, seguimiento, historial, panel RAG y acciones según rol. |
| RF05 | Tickets (M3) | `TicketController::updateStatus`, `TicketController::comment`, `UpdateTicketStatusRequest`, `TicketCommentRequest` | Cumplido: resolver exige solución aplicada; comentarios en `ticket_seguimiento`. |
| RF06 | Tickets (M3) | `TicketController::assign`, `TicketPolicy::updateStatus`, `TicketHistorial` | Cumplido: asignación y flujo Abierto → Asignado → En Proceso → Resuelto → Cerrado con historial. |
| RF07 | Dashboard (M2/M3) | `DashboardController`, `dashboard.blade.php` | Cumplido: totales, pendientes/asignados/en proceso, artículos y tickets agrupados por servicio. |
| RF08 | Base de conocimiento (M4) | `BaseConocimientoController`, `BaseConocimientoRequest`, `BaseConocimiento`, `KnowledgeRetriever`, `DocumentoManualExtractor`, `DocumentoKbController` | Cumplido con ajuste: Técnico consulta; Supervisor/Administrador crean, editan, desactivan e importan manuales PDF/MD. Búsqueda FULLTEXT en 4 columnas. |
| RF09 | Administración (M2) | `AdminController`, `UsuarioController`, `ServicioController`, `UsuarioRequest`, `ServicioRequest`, vistas `admin/*` | Cumplido: CRUD de usuarios/roles y de servicios, con activación/desactivación, validaciones y auditoría. |
| RF10 | Auditoría transversal | `Auditoria::registrar`, `AuditoriaController`, panel `/admin/auditoria` | Cumplido: acciones relevantes en historial/auditoría, pantalla filtrable por acción/usuario/ticket y auditoría de `APLICAR_SUGERENCIAS_RAG`. |
| RF11 | RAG (M5) | `KnowledgeRetriever`, `AsistenteRagController::decide`, `RagDecisionRequest`, `EvaluacionRagPolicy` | Cumplido: hasta 5 fuentes, decisión humana Aceptada/Modificada/Descartada persistida y auditada. `Recuperacion_KB` permite consultar el artículo principal sin LLM. |
| RF12 | RAG (M5) | `AsistenteRagService`, `GeminiClient`, `LlmClient`, `EvaluacionRag`, `AsistenteRagFuente` | Cumplido: recomendación con Gemini real desde artículos recuperados, fuentes y validación humana. En pruebas se simula HTTP; la llamada real está evidenciada aparte. |

## 6. Flujo operativo del ticket

### 6.1 Estados y transiciones

```mermaid
stateDiagram-v2
    direction LR
    state "Abierto (1)" as Abierto
    state "Asignado (2)" as Asignado
    state "En Proceso (3)" as EnProceso
    state "Resuelto (4)" as Resuelto
    state "Cerrado (5)" as Cerrado

    [*] --> Abierto: registro del ticket
    Abierto --> Asignado: asignación de técnico y prioridad
    Asignado --> EnProceso: técnico asignado inicia
    EnProceso --> Resuelto: técnico asignado resuelve con solución
    Resuelto --> Cerrado: solicitante cierra su ticket
    Cerrado --> [*]
```

Reglas adicionales implementadas en `TicketPolicy::updateStatus()`:

- Un ticket Cerrado no se reabre ni permite comentarios, generación RAG o decisión RAG.
- El Técnico solo actúa sobre sus tickets asignados y no puede saltar estados (`Asignado→En Proceso`, `En Proceso→Resuelto`).
- El Solicitante solo puede cerrar su propio ticket cuando está Resuelto.
- Supervisor y Administrador pueden corregir el flujo y avanzar estados, pero no reabrir un ticket Cerrado ni devolverlo a Abierto; para estados posteriores a Abierto el ticket debe tener técnico asignado.
- La asignación exige técnico activo con rol `Tecnico`; registra `id_supervisor_asignador`, `fecha_asignacion`, historial y auditoría. Al resolver se registra `fecha_resolucion` y se exige `solucion_aplicada`.

### 6.2 Secuencia de registro y seguimiento

```mermaid
sequenceDiagram
    actor U as Usuario autenticado
    participant W as routes/web.php + middleware
    participant C as TicketController
    participant P as TicketPolicy
    participant DB as MariaDB
    participant FS as storage/app/private

    U->>W: POST /tickets (servicio, categoría, prioridad, asunto, descripción, evidencias)
    W->>W: auth + CSRF + EnsureUserIsActive + SecurityHeaders
    W->>C: store(TicketRequest)
    C->>P: authorize('create', Ticket)
    C->>DB: inicia DB::transaction
    DB-->>C: ticket creado (TKT-AAAA-NNNN, estado 1)
    C->>DB: ticket_historial (creación)
    C->>FS: guardar evidencias en ticket_evidencias/{id_ticket} (si hay)
    C->>DB: filas ticket_evidencias dentro de la transacción
    C->>DB: auditoría REGISTRO_TICKET
    DB-->>C: commit
    C-->>U: redirect a tickets.show

    U->>W: POST /tickets/{ticket}/asignar o /estado o /seguimiento
    W->>C: assign / updateStatus / comment
    C->>P: authorize según acción y estado
    C->>DB: transacción: actualizar ticket, ticket_historial, ticket_seguimiento, auditoría
    C-->>U: redirect al detalle del ticket
```

Otras acciones del módulo:

- **Bandeja (`index`):** aplica `scopeVisiblesPara`, búsqueda por código o asunto con comodines escapados, filtros por servicio, estado y prioridad, y paginación de 10.
- **Edición/eliminación:** solo el Administrador o el solicitante (edición mientras el ticket está Abierto). La eliminación es exclusiva del Administrador, borra primero las evidencias físicas y luego el ticket; las tablas dependientes se eliminan en cascada.
- **Evidencias:** extensión permitida, nombre saneado, ruta relativa confinada a `ticket_evidencias/{id_ticket}/`; la descarga vuelve a autorizar la vista del ticket, valida la pertenencia de la evidencia y sirve el archivo desde el disco privado.
- **Bitácora:** `ticket_historial` conserva cada cambio de estado; `auditoria` registra altas, actualizaciones, asignaciones, cambios de estado, seguimientos, eliminaciones y descargas no (la descarga no genera evento de auditoría).

## 7. Flujo operativo RAG y decisión humana

### 7.1 Secuencia de generación

```mermaid
sequenceDiagram
    actor U as Técnico asignado / Supervisor / Administrador
    participant C as AsistenteRagController
    participant P as TicketPolicy
    participant S as AsistenteRagService
    participant R as KnowledgeRetriever
    participant L as LlmClient (GeminiClient)
    participant G as Google Gemini API
    participant DB as MariaDB

    U->>C: POST /tickets/{ticket}/rag (metodo_ia opcional)
    C->>P: authorize('generateRag', ticket)
    Note over P: rol autorizado, ticket no Cerrado y técnico asignado cuando aplica
    C->>S: generar(ticket, usuario, metodo, esDatoSintetico=false, incluirClasificacionActual=true)
    S->>R: recuperar(ticket, límite=5)
    R->>R: FULLTEXT en el servicio → FULLTEXT global → respaldo por categoría/servicio
    R-->>S: hasta 5 artículos activos con score
    S->>S: construye prompt (sistema + ticket + artículos + catálogo + contrato JSON)
    S->>L: generate(prompt, system, temperature=0.2, max_output_tokens=2048, response_json=true)
    L->>G: POST /v1beta/models/{modelo}:generateContent (x-goog-api-key)
    alt HTTP 404/503 o 400 de modelo no disponible
        L->>G: reintento con modelo de respaldo configurado
    end
    G-->>L: JSON (texto, usageMetadata, modelVersion)
    L-->>S: LlmResponse
    S->>S: parsea JSON y exige posible_causa y solucion_recomendada
    S->>DB: transacción: asistente_rag_evaluaciones + asistente_rag_fuentes
    C->>DB: auditoría GENERAR_RECOMENDACION_RAG o ERROR_RECOMENDACION_RAG
    C-->>U: redirect al detalle del ticket con la evaluación
```

Detalles del comportamiento:

- **Recuperación:** `KnowledgeRetriever::recuperar()` usa la consulta compuesta por asunto, descripción, categoría y servicio del ticket; descarta términos menores de 3 caracteres, conserva hasta 15 términos y consulta solo artículos con `activo = 1`. Si el score proviene de FULLTEXT se guarda en `asistente_rag_fuentes.score`; si proviene del respaldo por catálogo puede ser nulo. `MAX_FUENTES = 5`.
- **Persistencia:** cada generación crea una fila en `asistente_rag_evaluaciones` con método, proveedor, modelo, sugerencias, causa, solución, latencia, tokens, confianza, `prompt_enviado`, `respuesta_cruda`, `respuesta_estructurada`, `parametros` y estado (`exitosa` o `error`). Por cada artículo recuperado crea una fila en `asistente_rag_fuentes` con posición 1..5, score y fragmento (título + síntomas, hasta 700 caracteres). La evaluación y sus fuentes se guardan en una transacción.
- **Errores:** si falta la clave, Gemini no responde, devuelve HTTP de error, la respuesta no contiene texto visible, el JSON es inválido o faltan `posible_causa`/`solucion_recomendada`, se persiste `estado = error`, `solucion_recomendada` queda nula y se registra `ERROR_RECOMENDACION_RAG` en auditoría. La clave se sustituye por `[API_KEY_OCULTA]` en mensajes de error.
- **Métodos disponibles:** la ruta acepta opcionalmente `metodo_ia` (`Asistente_RAG` por defecto). `LLM_Sin_Contexto` no recupera artículos y `Recuperacion_KB` no invoca al LLM: toma el artículo principal recuperado y completa `servicio_sugerido`, `categoria_sugerida`, `posible_causa` (síntomas) y `solucion_recomendada` (pasos), con `prioridad_sugerida` y `confianza` nulas, sin tokens ni modelo; si no hay artículos, registra `estado = error`. El flujo operativo recomendado es `Asistente_RAG`; los otros métodos existen para comparación y pruebas. Los métodos distintos de `Asistente_RAG` auditan `GENERAR_RECOMENDACION_IA`/`ERROR_RECOMENDACION_IA`.
- **Límite de tasa:** `POST /tickets/{ticket}/rag` está limitada a 6 solicitudes por minuto por usuario/IP (`throttle:6,1`).

### 7.2 Decisión humana y aplicación de sugerencias

```mermaid
flowchart LR
    A["Evaluación RAG exitosa<br/>decision_tecnico = Pendiente"] --> B["POST /tickets/{ticket}/rag/{evaluacion}/decision"]
    B --> C["RagDecisionRequest<br/>y TicketPolicy::decideRag"]
    C --> D{"Decisión"}
    D -->|Aceptada| E["Guarda solución final<br/>si está vacía usa solucion_recomendada"]
    D -->|Modificada| F["Exige solucion_final_tecnico"]
    D -->|Descartada| G["Exige comentario_tecnico"]
    E --> H["Actualiza evaluación y fecha_decision<br/>Auditoría DECISION_RAG"]
    F --> H
    G --> H
    H --> I["POST .../aplicar<br/>TicketPolicy::decideRag"]
    I --> J{"¿Evaluación exitosa,<br/>no Descartada y con<br/>servicio, categoría y prioridad?"}
    J -->|No| K["Mensaje de error<br/>sin cambios en el ticket"]
    J -->|Sí| L["Valida catálogos activos<br/>y categoría del servicio"]
    L --> M["Actualiza id_servicio,<br/>id_categoria e id_prioridad del ticket"]
    M --> N["Auditoría APLICAR_SUGERENCIAS_RAG"]
```

Reglas de la decisión:

- Solo el técnico asignado, un Supervisor o un Administrador pueden decidir; un ticket Cerrado no permite decidir ni aplicar.
- La evaluación debe pertenecer al ticket de la ruta (si no, HTTP 404) y tener `estado = exitosa`.
- La decisión se registra una sola vez: si `decision_tecnico` ya no es `Pendiente`, la operación se rechaza con mensaje.
- Al decidir se actualiza `id_tecnico_evaluador` con el usuario que valida, `fecha_decision`, `solucion_final_tecnico` y `comentario_tecnico`.
- La aplicación de sugerencias exige que la evaluación no esté Descartada, que existan los tres nombres sugeridos y que correspondan a catálogos válidos: servicio activo, categoría con `id_servicio_default` igual al servicio y prioridad existente. Si el ticket ya tiene esa clasificación, no hay cambios. La aplicación actualiza la clasificación del ticket y registra `APLICAR_SUGERENCIAS_RAG`; no crea un registro en `ticket_historial`.

## 8. Flujo experimental F2/F3 (CLI)

La instrumentación experimental no forma parte de la interfaz web. Los comandos comparten los servicios de dominio y el modelo de datos, pero trabajan sobre una base dedicada (`helpdesk_rag_eval_db` en la corrida formal) y archivos en `storage/app/private`.

```mermaid
flowchart TD
    DS["Dataset versionado<br/>database/data/evaluacion_rag/casos_v1.json (30)<br/>corpus_v1.json (18)"] --> SEED["EvaluacionRagSeeder<br/>siembra KB-EVAL-001..018 en BD de evaluación"]
    SEED --> EXP["rag:experiment<br/>casos × métodos × repeticiones<br/>prompt ciego, es_dato_sintetico=true"]
    EXP --> RES["resultados.json + resultados.csv<br/>storage/app/private/experimentos/rag/{run_id}/"]
    RES --> MET["rag:metrics"] --> METJ["metricas.json"]
    RES --> VAL["rag:validar --estricto --guardar"] --> VALJ["validacion.json"]
    METJ --> VAL
    RES --> HUM["rag:evaluacion-humana exportar"] --> CUA["cuadernillo_evaluacion.csv + mapa_metodos.csv<br/>(cuadernillo ciego)"]
    CUA --> EVALH["Evaluadores reales<br/>(pendiente, GAP-03)"]
    EVALH --> CONS["rag:evaluacion-humana consolidar"] --> HUMJ["evaluacion_humana.json"]
    RES --> REP["rag:reproducibilidad"] --> PKG["Paquete con dataset, prompts, respuestas crudas,<br/>configuración saneada, resultados, métricas,<br/>cuadernillo y MANIFEST_SHA256.txt"]
```

### 8.1 `rag:experiment`

- Uso: `php artisan rag:experiment [--metodo=...] [--casos=...] [--intentos=3] [--espera-ms=1500] [--repeticiones=1] [--pausa-ms=250] [--run-id=...] [--salida=...] [--permitir-corpus-mixto]`.
- Por defecto ejecuta los tres métodos sobre los 30 casos del dataset, con 1 repetición. Crea o actualiza un ticket sintético `EVAL-RAG-###` por caso, asignado al técnico evaluador.
- Exige que el corpus `KB-EVAL-001..018` esté sembrado y que no existan artículos ajenos salvo que se indique `--permitir-corpus-mixto`.
- Llama a `AsistenteRagService::generar(..., esDatoSintetico: true, incluirClasificacionActual: false)`. El prompt ciego omite servicio, categoría y prioridad actuales del ticket para evitar fuga de etiquetas; la recuperación sí usa los metadatos reales del ticket.
- Ante `estado = error` en métodos con LLM reintenta hasta `--intentos` (espera lineal `--espera-ms * intento`). Cada intento queda persistido como evaluación; el resultado de la fila corresponde al último intento y conserva `intentos_historial`. `Recuperacion_KB` no reintenta.
- En `parametros.experimento` de cada evaluación guarda `run_id`, `caso_id`, `metodo`, `repeticion`, `intento`, `intentos_maximos`, `prompt_ciego` y `corpus_version`.
- Exporta `resultados.json` (manifiesto con dataset, configuración, resumen por método y filas detalladas) y `resultados.csv` (una fila por caso × método × repetición). Por defecto el directorio es `storage/app/private/experimentos/rag/{run_id}/`.

### 8.2 `rag:metrics`

- Uso: `php artisan rag:metrics [archivo] [--salida=...] [--sin-guardar]`. Sin argumento toma la ejecución más reciente con `resultados.json`.
- Calcula por método:
  - **Clasificación:** accuracy de servicio, categoría y prioridad; macro Precision/Recall/F1 por categoría (6 clases), F1 por categoría y accuracy por dificultad. Los errores y valores nulos cuentan como predicción incorrecta.
  - **Recuperación** (solo métodos con recuperación): Precision@5, Recall@5, MRR, Hit@1 y Hit@5 usando `articulos_relevantes` del dataset y el orden de las fuentes; para `LLM_Sin_Contexto` se marca `aplica = false`.
  - **Eficiencia y errores:** latencia media, mediana, P95, mínima y máxima; tokens de entrada/salida totales y promedio; confianza promedio; tasa de éxito/error y modelos usados.
- Escribe `metricas.json` junto a `resultados.json` salvo `--sin-guardar` o `--salida=`. Los errores permanecen en el denominador de las métricas.

### 8.3 `rag:validar`

- Uso: `php artisan rag:validar [archivo] [--guardar] [--estricto]`.
- Comprueba:
  1. **Dataset y manifiesto:** versiones, hash SHA-256 del corpus, número de artículos y casos contra `database/data/evaluacion_rag/`.
  2. **Combinaciones esperadas:** casos × métodos × repeticiones, sin filas faltantes, duplicadas ni no configuradas.
  3. **Integridad de filas:** campos obligatorios, `run_id`, estados `exitosa`/`error`, etiquetas esperadas, artículos relevantes y puntos clave, fuentes dentro de `KB-EVAL-*`, coherencia de `fuentes_detalle`, intentos/historial, tokens/modelos/confianza y reglas por método (`LLM_Sin_Contexto` sin fuentes; `Recuperacion_KB` sin modelo/tokens).
  4. **Resumen del manifiesto:** total general y por método, exitosas, errores, fuentes, tiempos, tokens y modelos recalculados desde las filas.
  5. **CSV:** encabezado, número de filas y cada valor de `resultados.csv` contra `resultados.json`.
  6. **Métricas y denominadores:** recalcula con `MetricasRagService` y compara `metricas.json` (incluidos `run_id`, dataset, configuración y definiciones). Sin `--estricto`, la ausencia de `metricas.json` es advertencia; con `--estricto` es error.
- `--guardar` escribe `validacion.json` junto a `resultados.json`.

### 8.4 Evaluación humana

- `php artisan rag:evaluacion-humana exportar [--resultados=...] [--directorio=...]` genera un cuadernillo ciego `cuadernillo_evaluacion.csv` (ítems `EV-###` con caso, clasificación sugerida, posible causa, solución, puntos clave de referencia y columnas en blanco para notas), un mapa confidencial `mapa_metodos.csv` y `LEEME.txt`. El orden es determinista a partir del `run_id`; los resultados no exitosos se omiten.
- `php artisan rag:evaluacion-humana consolidar --hoja=<csv> [--mapa=...] [--salida=...]` valida ítems y notas enteras 1–5 en las dimensiones `relevancia`, `fidelidad` y `utilidad`, rechaza duplicados por evaluador y calcula promedios por método/dimensión, índice de calidad, distribución 1–5, promedios por ítem y acuerdo entre evaluadores (coincidencia exacta y diferencia media absoluta). Escribe `evaluacion_humana.json`.
- La rúbrica está en [`evaluacion/rubrica_evaluacion_humana.md`](evaluacion/rubrica_evaluacion_humana.md). No hay notas humanas reales cargadas en el repositorio; el instrumento está probado con `EvaluacionHumanaRagTest`, pero la evaluación con evaluadores reales queda pendiente (GAP-03). No se simulan puntuaciones.

### 8.5 Reproducibilidad

- `php artisan rag:reproducibilidad [--resultados=<ruta>] [--salida=<directorio>]` genera un paquete autocontenido en `storage/app/private/reproducibilidad/rag/{run_id}/` (por defecto toma la ejecución más reciente con `resultados.json`; rechaza un directorio de salida existente y no vacío).
- Contenido: copia de `dataset/casos_v1.json` y `dataset/corpus_v1.json` con hashes SHA-256; `config_snapshot.json` con configuración del experimento y del entorno sin API key (solo `gemini_api_key_presente` booleano); `prompts/prompts.jsonl` y `raw/evaluaciones.jsonl` con prompts, fuentes, respuestas crudas, tokens, latencia y parámetros recuperados de la base de datos para los `id_evaluacion_rag` del manifiesto; `raw/resultados.json`, `raw/resultados.csv` y `resultados/metricas.json` recalculado; `evaluacion_humana/` con el cuadernillo ciego si hay filas exitosas; `metadata.json`, `README.md` y `MANIFEST_SHA256.txt` con el hash de cada archivo.
- Si la base de datos consultada no contiene las evaluaciones referenciadas en el manifiesto, el paquete se genera igualmente con una advertencia y los JSONL quedan vacíos. Para el paquete formal debe ejecutarse contra la misma base del experimento.

### 8.6 Estado de la evidencia experimental

- **Corrida principal:** `u3-formal-reducido-flashlite-2026-12-21`, con artefactos en `storage/app/private/experimentos/rag/u3-formal-reducido-flashlite-2026-12-21/` (fuera de Git): `resultados.json`, `resultados.csv`, `metricas.json`, `validacion.json`, `intervalos.json` y `tabla_intervalos.md`. Configuración: 9 casos × 3 métodos × 1 repetición = 27 filas; `intentos=1`, `GEMINI_MODEL=gemini-3.5-flash-lite`, `GEMINI_MODEL_FALLBACK=gemini-3.5-flash`, `GEMINI_TIMEOUT=120`, `pausa=2500 ms`. Resultado: 24 exitosas / 3 errores; `rag:validar --estricto --guardar` reporta 6/6 verificaciones OK. Cuadernillo ciego de 24 ítems y paquete de reproducibilidad completo (27/27 prompts).
- **Corrida de incidencia:** `u3-formal-reducido-2026-12-21` (10 casos × 3 métodos = 30 filas; `GEMINI_MODEL=gemini-helium`, `GEMINI_TIMEOUT=45`, `intentos=1`): 16 exitosas / 14 errores (7 HTTP 503, 6 timeouts, 1 HTTP 429). También validada (6/6 OK) y conservada como evidencia de la inestabilidad del proveedor, no como referencia de calidad.
- **Corridas sin producto:** el intento de 30 casos (`u3-formal-2026-12-20`) se interrumpió por cuota gratuita (HTTP 429) y HTTP 503 del modelo principal; `u3-formal-reducido-flash-2026-12-21` se detuvo tras 6 filas por latencias y errores. Ninguna generó `resultados.json`.
- Por el tamaño reducido (n = 9 en la corrida principal) y el uso de un único modelo efectivo por corrida, los resultados son **exploratorios** y no permiten afirmar superioridad estadística. Los comandos `rag:*` no se ejecutaron de nuevo para redactar este documento; las cifras provienen de los artefactos validados.

## 9. Dependencia de Gemini y respaldo

Configuración en `config/services.php` (variables en `.env` local; `.env.example` documenta los nombres):

| Variable | Valor por defecto | Uso |
|---|---|---|
| `GEMINI_API_KEY` | sin valor | Obligatoria para generación real; nunca se versiona ni se imprime. |
| `GEMINI_MODEL` | `gemini-4-hydrogen` | Modelo principal. |
| `GEMINI_MODEL_FALLBACK` | `gemini-helium` | Modelo de respaldo. |
| `GEMINI_BASE_URL` | `https://generativelanguage.googleapis.com/v1beta` | URL base de la API; en E2E se apunta a un stub local. |
| `GEMINI_TIMEOUT` | `45` (mínimo efectivo 5 s) | Timeout HTTP de la solicitud. |
| `GEMINI_TEMPERATURE` | `0.2` | Temperatura enviada en `generationConfig`. |
| `GEMINI_MAX_OUTPUT_TOKENS` | `2048` | Límite de tokens de salida. |

Comportamiento de `GeminiClient`:

- La clave viaja en la cabecera `x-goog-api-key`; la conexión usa timeout de conexión de 10 s y `timeout` configurable. Los mensajes de error reemplazan cualquier aparición de la clave por `[API_KEY_OCULTA]`.
- El payload envía `contents` con el prompt de usuario, `systemInstruction` con las instrucciones de sistema separadas, `generationConfig` (`temperature`, `maxOutputTokens`, `responseMimeType: application/json`) y `force_ip_resolve: v4`.
- **Respaldo automático:** si el modelo principal falla con HTTP 404, HTTP 503 o HTTP 400 cuyo mensaje indique modelo no encontrado/no disponible/no soportado (`not found`, `not supported`, `no longer available`, `not available`, `unsupported model`), reintenta una vez con `fallback_model` siempre que esté configurado y sea distinto del principal. No usa respaldo ante errores de autenticación u otras solicitudes inválidas. Si ambos fallan, lanza `LlmException` con ambos códigos y detalles saneados.
- **Extracción de texto:** ignora partes marcadas con `thought: true` y toma la primera parte con texto visible. Si no hay texto, informa bloqueo (`promptFeedback.blockReason`) o ausencia de contenido.
- **Respuesta:** `LlmResponse` conserva `content`, `model` (prioriza `modelVersion` reportado por la API; si no, el modelo usado), tokens de entrada/salida y el JSON crudo. Esa información se persiste en la evaluación; si no hay respuesta, `modelo_utilizado` registra el modelo configurado.
- **Evidencia real:** `php artisan ia:verificar-modelo` consultó la lista de modelos (HTTP 200, 54 modelos con `generateContent`); `gemini-4-hydrogen` respondió HTTP 503 por alta demanda y `gemini-helium` respondió HTTP 200 con `modelVersion: gemini-helium` (ver `docs/evidencias/F2_modelo_gemini.md`). En el experimento F3.5, `gemini-helium` presentó 14 errores en 30 filas (503/timeout/429), mientras que `gemini-3.5-flash-lite` (verificado con HTTP 200, `modelVersion=gemini-3.5-flash-lite`) completó la corrida principal con 24 éxitos y 3 errores en 27 filas. La cuota gratuita limita a 20 solicitudes diarias por modelo, lo que motivó la corrida reducida.
- **Pruebas:** la suite automatizada usa `Http::fake()`; el E2E usa un stub HTTP local vía `GEMINI_BASE_URL`. Ninguna prueba automatizada consume cuota real de Gemini.

## 10. Decisiones de diseño

| Decisión | Justificación |
|---|---|
| Migraciones Laravel como fuente de verdad del esquema | Versionan el esquema y permiten `migrate:fresh --seed`; `database/script_sql.sql` es un script de esquema alternativo (ver [`base_de_datos.md`](base_de_datos.md)). |
| Monolito MVC con capa de servicios y políticas | Mantiene los controladores delgados, centraliza reglas de autorización en políticas y la lógica RAG/KB/evaluación en servicios reutilizables por web y CLI. |
| `LlmClient` como contrato enlazado a `GeminiClient` | Permite sustituir el proveedor sin cambiar controladores/servicios y simular HTTP en pruebas. |
| Sin recomendaciones ni evaluaciones ficticias | Si Gemini falla, la evaluación queda en `error`; los seeders no crean evaluaciones RAG. Las evaluaciones sintéticas solo las crea el ejecutor experimental con `es_dato_sintetico = true`. |
| Recuperación léxica con FULLTEXT InnoDB | No requiere servicios externos de vectores ni embeddings; se apoya en el índice `idx_kb_busqueda_rag` de MariaDB local. |
| Prompt ciego en el experimento | Evita fuga de la clasificación actual del ticket hacia el modelo y hace comparables los métodos con y sin contexto. |
| Tres métodos en `MetodoIa` | Permite comparar el asistente RAG, un LLM sin contexto y la recuperación sin LLM; el flujo operativo mantiene `Asistente_RAG` por defecto. |
| Bases dedicadas para prueba, evaluación y E2E | Aíslan datos y evitan que el corpus sintético o los datos de navegador se mezclen con la base de demostración. |
| Instrumentación experimental por comandos CLI | Evita exponer herramientas de investigación en la interfaz y facilita la reproducibilidad y la validación automática. |
| Persistencia privada de archivos | Evidencias y documentos KB quedan fuera del directorio público y se sirven solo tras autorización. |
| Seguridad por defecto | Políticas por rol/propiedad, Form Requests, CSRF, `throttle`, cabeceras/CSP, hash bcrypt, sesiones cifradas y auditoría transversal. |
| Alcance local sin remoto/CI ni k6 | Decisión E1 y alcance F3: el grupo publica al finalizar; k6 no se tocó y RNF09 queda parcial. |

## 11. Riesgos y limitaciones

| Riesgo / limitación | Impacto | Mitigación o estado |
|---|---|---|
| Disponibilidad y cuota de Gemini (HTTP 503/429, 20 solicitudes/día/modelo en plan gratuito) | Generación RAG en `error` o corridas incompletas | Respaldo configurado, persistencia del error sin inventar solución, dos corridas reducidas documentadas (principal con `gemini-3.5-flash-lite`: 24/27 exitosas; incidencia con `gemini-helium`: 16/30); resultados exploratorios (GAP-08, GAP-10). |
| Dependencia de un proveedor externo | Sin conexión o clave no hay recomendación real | Contrato `LlmClient`, errores explícitos, botón de generación deshabilitado si no hay clave; no hay proveedor local implementado. |
| Prompt injection o contenido no confiable en ticket/artículos | El modelo podría desviarse de las instrucciones | Instrucciones de sistema que tratan ticket y artículos como datos no confiables; mitigación parcial, no garantía absoluta. |
| Dataset sintético y pequeño (n = 30; corrida principal reducida n = 9) | Resultados no generalizables ni estadísticamente concluyentes | Limitación declarada; no se afirma superioridad; ampliación sujeta a datos/cuota (GAP-04, GAP-10). |
| Evaluación humana pendiente | Falta juicio humano real de relevancia, fidelidad y utilidad | Cuadernillo ciego, consolidación y pruebas listos; no se simulan notas (GAP-03). |
| PDF escaneado sin OCR | No se puede importar el manual | `DocumentoManualExtractor` informa el error; solo PDF con texto y Markdown son soportados. |
| Sin prueba de carga/concurrencia formal (k6 fuera de alcance) | RNF09 parcial | Se reportan latencias del experimento y duración E2E, sin extrapolar a carga; `AUDITORIA_K6` intacto (GAP-01). |
| Sin porcentaje de cobertura de código | No se mide cobertura | GAP-02: no hay Xdebug/PCOV configurado; la cobertura funcional se evidencia por suites. |
| Sin remoto ni CI (decisión E1) | RNF11 parcial | Git local en rama `u3`; publicación a cargo del grupo (GAP-07). |
| E2E con stub local de Gemini | No prueba la API real en navegador | Determinismo y ahorro de cuota; llamada real evidenciada en F2.1 y experimento F3.5 (GAP-05). |
| Archivos físicos fuera de la transacción SQL | Posibles archivos huérfanos si falla la transacción | Limitación conocida; compensación manual de archivos en `storage/app/private`. |
| Almacenamiento local en XAMPP sin respaldo automático | Pérdida de evidencias o evaluaciones ante fallo del equipo | Respaldo manual de BD y de `storage/app/private`; `database/dump.sql` validado en restauración sobre base temporal (15 tablas, 8 migraciones, datos semilla) y `database/script_sql.sql` validado como esquema (`docs/base_de_datos.md`, `docs/despliegue.md`). |
| Documentación con estados desactualizados o referencias sin archivo | Confusión sobre el script SQL, la corrida experimental o los nombres de clases | Riesgo mitigado en la revisión F5: `docs/pruebas.md` (secciones 9.2, 9.3 y 12.3), `docs/arquitectura.md`, `docs/asistente_rag.md`, `docs/trazabilidad.md` y `docs/evidencias/F3_seguridad_validacion.md` se alinearon con las corridas A (incidencia) y B (principal), con `docs/base_de_datos.md`, `docs/despliegue.md` y `docs/manual_tecnico.md` creados/actualizados, y con los nombres reales de controladores y servicios. En el cierre del 25/12/2026 se añadieron la corrección CSP (`public/assets/js/kb-importar.js`), el sitio público verificado y la actualización de resultados (E2E 90 613 ms; suite 219 passed / 1769 assertions, 189,24 s). |
| Dependencia de MariaDB/InnoDB para FULLTEXT | SQLite no reproduce el comportamiento | Entorno de pruebas fijado en MariaDB 10.11.16 (GAP-06). |

## 12. Responsabilidades por carpeta

| Ruta | Responsabilidad | Archivos representativos |
|---|---|---|
| `app/Http/Controllers/` | Atender peticiones HTTP, autorizar, orquestar servicios y auditar. | `TicketController`, `AsistenteRagController`, `BaseConocimientoController`, `DocumentoKbController`, `DashboardController`, `AdminController`, `UsuarioController`, `ServicioController`, `AuditoriaController`, `AuthController`. |
| `app/Http/Middleware/` | Controles transversales de seguridad y sesión. | `SecurityHeaders`, `EnsureUserIsActive`, `RoleMiddleware`. |
| `app/Http/Requests/` | Validación de entrada y reglas de formato. | `TicketRequest`, `AssignTicketRequest`, `UpdateTicketStatusRequest`, `TicketCommentRequest`, `BaseConocimientoRequest`, `RagDecisionRequest`, `ServicioRequest`, `UsuarioRequest`. |
| `app/Policies/` | Autorización por rol, propiedad, asignación y estado. | `TicketPolicy`, `BaseConocimientoPolicy`, `EvaluacionRagPolicy`. |
| `app/Models/` | Entidades Eloquent, relaciones, *casts*, alcances y auditoría. | `Ticket`, `Usuario`, `BaseConocimiento`, `EvaluacionRag`, `AsistenteRagFuente`, `Auditoria`, catálogos. |
| `app/Contracts/` | Contrato del proveedor LLM. | `LlmClient.php`. |
| `app/Enums/` | Métodos de IA disponibles. | `MetodoIa.php`. |
| `app/Services/Rag/` | Recuperación FULLTEXT, orquestación RAG y errores de dominio. | `KnowledgeRetriever`, `AsistenteRagService`, `RagException`. |
| `app/Services/Rag/Evaluacion/` | Dataset, experimento, métricas, evaluación humana y validación. | `DatasetEvaluacionRag`, `ExperimentoRagService`, `MetricasRagService`, `EvaluacionHumanaRagService`, `ValidadorExperimentoRagService`. |
| `app/Services/Llm/` | Cliente HTTP de Gemini, DTO y excepción. | `GeminiClient`, `LlmResponse`, `LlmException`. |
| `app/Services/Kb/` | Extracción y fragmentación de manuales PDF/Markdown. | `DocumentoManualExtractor`. |
| `app/Console/Commands/` | Comandos CLI de verificación, experimento, métricas, validación, evaluación humana y reproducibilidad. | `VerificarModeloIa`, `EjecutarExperimentoRag`, `CalcularMetricasRag`, `ValidarExperimentoRag`, `EvaluarCalidadHumanaRag`, `EmpaquetarReproduccionRag`. |
| `app/Providers/` | Enlace `LlmClient → GeminiClient`, registro de políticas y paginación Bootstrap. | `AppServiceProvider`. |
| `routes/` | Definición de rutas web y comando de ejemplo de consola. | `web.php`, `console.php`. |
| `bootstrap/` | Configuración de la aplicación, middleware global/web y alias. | `app.php`. |
| `config/` | Configuración de servicios, base de datos, sesión, etc. | `services.php` (sección `gemini`), `database.php`. |
| `resources/views/` | Interfaz Blade por módulo. | `layouts/app.blade.php`, `tickets/*`, `kb/*`, `rag/*`, `admin/*`, `auth/*`, `errors/403.blade.php`. |
| `public/assets/` | Recursos estáticos locales (CSS, imágenes). | `assets/css/styles.css`, `assets/img/logo.svg`. |
| `database/migrations/` | Fuente de verdad del esquema (8 migraciones). | `2026_11_09_000001`–`000007`, `2026_12_20_000008_add_documento_fields_to_base_conocimiento_table`. |
| `database/seeders/` | Datos sintéticos de catálogo, usuarios, KB y tickets; corpus de evaluación explícito. | `DatabaseSeeder`, `CatalogoSeeder`, `UsuarioSeeder`, `BaseConocimientoSeeder`, `TicketDemoSeeder`, `EvaluacionRagSeeder`. |
| `database/data/evaluacion_rag/` | Dataset versionado del experimento. | `casos_v1.json` (30 casos), `corpus_v1.json` (18 artículos). |
| `database/script_sql.sql` | Script SQL consolidado de esquema (alternativo a migraciones). | Cabecera U3, 15 tablas, 8 filas en `migrations`, columnas documentales e índices; sin datos ni secretos. |
| `database/dump.sql` | Respaldo SQL consolidado de esquema + datos semilla (generado desde `migrate:fresh --seed`). | Cabecera U3, 15 tablas, 12 `INSERT INTO` (incluye `migrations` y tablas con datos; sin evaluaciones RAG ni evidencias). |
| `storage/app/private/` | Archivos privados generados en ejecución (fuera de Git). | `ticket_evidencias/`, `documentos_kb/`, `importaciones_kb/`, `experimentos/`, `evaluacion_humana/`, `reproducibilidad/`. |
| `tests/` | Suite PHPUnit (Feature, Unit y trait de limpieza para FULLTEXT). | 219 pruebas / 1769 aserciones según `docs/pruebas.md`; `tests/Concerns/ResetsTruncatedDatabase.php`. |
| `e2e/` | Prueba E2E de navegador con Playwright Core, servidor Laravel real, stub de Gemini y preparación de BD aislada. | `e2e/run.mjs`, `e2e/preparar_db.php`. |
| `docs/` | Documentación por módulo, arquitectura, ERD, pruebas, seguridad, trazabilidad y evidencias. | `arquitectura.md`, `erd.md`, `base_de_datos.md`, `asistente_rag.md`, `pruebas.md`, `trazabilidad.md`, `evidencias/*`. |

## 13. Documentos relacionados

- [`erd.md`](erd.md): ERD, relaciones, claves, índices, diccionario de datos, integridad y normalización.
- [`base_de_datos.md`](base_de_datos.md): operación de base de datos, migraciones, script SQL, bases dedicadas y respaldo.
- [`asistente_rag.md`](asistente_rag.md): métodos de IA, comandos, configuración de Gemini y persistencia.
- [`pruebas.md`](pruebas.md): estrategia, suites, resultados E2E y brechas conocidas.
- [`trazabilidad.md`](trazabilidad.md): matriz requisito–módulo–prueba.
- [`seguridad.md`](seguridad.md): controles de seguridad y matriz de pruebas.
- [`evaluacion/rubrica_evaluacion_humana.md`](evaluacion/rubrica_evaluacion_humana.md): rúbrica ciega de calidad.
- `docs/evidencias/F2_dataset.md`, `docs/evidencias/F2_modelo_gemini.md`, `docs/evidencias/F3_seguridad_validacion.md`, `docs/evidencias/e2e/resultados_e2e.json`.
