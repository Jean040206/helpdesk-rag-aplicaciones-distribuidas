# Seguridad de la aplicación — Avance U3

**Fecha de revisión:** 25/12/2026 (cierre U3)  
**Alcance:** `GRUPO_02/Avance_U3` (Laravel 13.40.0, PHP 8.5.12, MariaDB 10.11.16; rama local `u3`, sin remoto ni CI; sitio público `https://u3-helpdeskrag.infinityfree.me/login` verificado en login y dashboard de Administrador).  
**Línea base:** revisión M6 documentada en `Avance_U2`; este documento la actualiza con el estado real de U3.

Este documento resume los controles de seguridad implementados, las pruebas automatizadas y de navegador, los hallazgos vigentes y la configuración recomendada para producción. Es una revisión interna y documental: **no sustituye una auditoría externa ni un pentest** y tampoco afirma que el sistema esté libre de vulnerabilidades.

## 1. Resumen ejecutivo

La aplicación conserva los controles incorporados en U2 (autenticación, autorización por políticas, CSRF, validación del lado del servidor, consultas vinculadas, almacenamiento privado de archivos, cabeceras de seguridad y auditoría) y en U3 añade:

- matriz consolidada de roles, permisos, IDOR y CSRF real (`SeguridadMatrizTest`, 9 pruebas);
- verificación de navegador E2E con un intento `POST` sin CSRF que responde **419** y un acceso de Solicitante a administración que responde **403**;
- importación de manuales PDF/MD con validación de tipo, tamaño, propiedad de la importación temporal, hash SHA-256 y almacenamiento privado del original;
- limitación de solicitudes en la generación RAG (`throttle:6,1`);
- aplicación de sugerencias RAG validada contra el catálogo real (servicio activo, categoría del servicio, prioridad existente) y auditada;
- endurecimiento de la pantalla de auditoría (texto limitado a 100 caracteres, comodines `LIKE` escapados, fechas con formato estricto).

Estado verificado el 25/12/2026:

| Verificación | Resultado |
|---|---|
| Suite completa (`php artisan test`) | **219 passed (1769 assertions)**, 0 fallos, 189,24 s (25/12/2026) |
| `SecurityHardeningTest` | 13 pruebas / 71 aserciones |
| `SeguridadMatrizTest` | 9 pruebas |
| E2E (`npm run e2e`) | 17 pasos, `resultado: ok`, 90 613 ms, `post_sin_csrf_http: 419`, `acceso_admin_solicitante_http: 403`, `errores_javascript: []` |
| CSP en vistas de importación | Scripts movidos a `public/assets/js/kb-importar.js` servido desde `'self'`; el filtro de categorías por servicio se ejecuta y la validación del servidor se mantiene |
| Sitio público (`https://u3-helpdeskrag.infinityfree.me/login`) | Login de Administrador y dashboard con módulos U3, 0 errores JavaScript; 2 capturas en `docs/evidencias/despliegue_publico/` (sin flujos de escritura ni otros roles probados en producción) |
| `composer audit --locked` (21/12/2026) | **73 avisos de seguridad en 12 paquetes** (10 alta, 51 media, 12 baja). No se actualizaron dependencias en esta revisión; ver sección 2.11 y 6 |
| `npm audit` (21/12/2026) | 0 vulnerabilidades |

**Hallazgos que deben quedar explícitos:**

1. No se ejecutó un pentest ni un análisis externo nuevo en U3. Las evidencias ZAP de `GRUPO_02/Auditoria/` son históricas (U2), están fuera de `Avance_U3` y no se presentan como auditoría de U3.
2. `composer audit --locked` **sí reporta avisos vigentes** a la fecha de esta revisión; no se corrigieron aquí y deben planificarse antes de cualquier exposición pública.
3. **CSP:** la brecha de scripts inline detectada el 21/12/2026 quedó corregida el 25/12/2026 al mover el filtro de categorías de `kb/importar.blade.php` y `kb/importar_preview.blade.php` a `public/assets/js/kb-importar.js`; ya no quedan bloques `<script>` inline en esas vistas. El E2E se re-ejecutó tras el cambio (`resultado: ok`, 90 613 ms, 0 errores JavaScript).
4. La gestión de usuarios y servicios no tiene borrado físico y la interfaz administrativa **no** ofrece gestión de categorías; estas solo provienen de migraciones/seeders.
5. El sitio público se verificó **solo** en login y dashboard de Administrador; no hay evidencia de flujos de escritura ni del resto de roles en producción, y las cuentas de evaluación están en `IMPORTANTE.txt` (privado, fuera de la entrega).

## 2. Controles implementados

### 2.1 Autenticación y sesión

| Control | Implementación verificada |
|---|---|
| Contraseñas | Hash con `bcrypt` mediante `Hash` de Laravel; nunca se almacenan ni se muestran en texto plano. |
| Validación de acceso | Correo obligatorio con formato válido; contraseña obligatoria y con límite de longitud (se rechaza una contraseña excesiva sin autenticar). |
| Fuerza bruta | `RateLimiter` con 5 intentos fallidos y bloqueo temporal de 60 segundos por correo + IP (`AuthController`). |
| Cuentas inactivas | `EnsureUserIsActive` (grupo `web`) cierra la sesión y audita `SESION_INACTIVA` en la siguiente petición. |
| Sesión tras login | `session()->regenerate()` para evitar fijación de sesión. |
| Logout | `POST /logout` con `@csrf`; `Auth::logout()`, invalidación de sesión y regeneración del token CSRF. |
| Cifrado de sesión | `SESSION_ENCRYPT=true` en `.env.example`. |
| Cookies | `HttpOnly`, `SameSite=Lax`; `SESSION_SECURE_COOKIE=null` en `.env.example` (comentado como `true` para producción con HTTPS). |
| Demostración | El listado de cuentas demo solo se muestra en entornos `local` y `testing`; en producción no aparece. |

La sesión local usa el driver `file`; para producción se recomienda `database` o `redis` con el mismo cifrado y cookies seguras. El README muestra `SESSION_SECURE_COOKIE=false` en su ejemplo, mientras que `.env.example` usa `null` con el comentario correspondiente; para producción debe fijarse en `true` bajo HTTPS.

### 2.2 Autorización, roles y permisos

Controles:

- Middleware `role` (alias registrado en `bootstrap/app.php`) en las rutas `/admin*`; solo el rol **Administrador** accede.
- Políticas por recurso:
  - `TicketPolicy`: `viewAny` y `create` para autenticados; `view` para Administrador/Supervisor o Solicitante/Técnico asignado; `update` para Administrador o Solicitante propietario con ticket en estado **Abierto**; `delete` solo Administrador; `assign` para Administrador/Supervisor si el ticket no está Resuelto ni Cerrado; `updateStatus` según rol y estado; `comment` para participantes del ticket no cerrado; `viewRag` para Administrador/Supervisor o Técnico asignado; `generateRag` y `decideRag` = `viewRag` y ticket no **Cerrado**.
  - `BaseConocimientoPolicy`: `viewAny` para Administrador/Supervisor/Técnico; `view` de artículos activos o para Administrador/Supervisor (también inactivos); `create`, `update` y `delete` solo Administrador/Supervisor.
  - `EvaluacionRagPolicy`: `viewAny` para Administrador/Supervisor; `view` para Administrador/Supervisor o Técnico del ticket.
- Visibilidad de tickets con `Ticket::scopeVisiblesPara`: Solicitante ve los propios, Técnico los asignados, Supervisor y Administrador todos.
- Descarga de evidencias y de documentos originales de la base de conocimiento autorizada por política y pertenencia; ver secciones 2.6 y 2.7.

Matriz de permisos según el código vigente:

| Acción | Solicitante | Supervisor | Técnico | Administrador |
|---|:---:|:---:|:---:|:---:|
| Iniciar / cerrar sesión | Sí | Sí | Sí | Sí |
| Ver dashboard | Sí (propio) | Sí (global) | Sí (asignados) | Sí (global) |
| Registrar ticket | Sí | Sí | Sí | Sí |
| Editar ticket | Solo propio y Abierto | No | No | Sí, cualquiera |
| Eliminar ticket | No | No | No | Sí |
| Asignar técnico / prioridad | No | Sí | No | Sí |
| Avanzar estado | Cerrar si está Resuelto | Sí (sin reabrir) | Solo asignados, sin saltos | Sí (sin reabrir) |
| Comentar | Sí, en sus tickets | Sí | Sí, en asignados | Sí |
| Descargar evidencias | Sí, de sus tickets | Sí | Sí, de asignados | Sí |
| Consultar base de conocimiento | No | Sí (activos e inactivos) | Sí (solo activos) | Sí (activos e inactivos) |
| Importar manual PDF/MD | No | Sí | No | Sí |
| Crear / editar / desactivar artículos | No | Sí | No | Sí |
| Generar recomendación RAG | No | Sí, ticket no cerrado | Solo asignado, ticket no cerrado | Sí, ticket no cerrado |
| Decidir recomendación RAG | No | Sí, ticket no cerrado | Solo asignado, ticket no cerrado | Sí, ticket no cerrado |
| Aplicar sugerencias RAG al ticket | No | Sí | Sí, en ticket asignado no cerrado | Sí |
| Ver bitácora RAG global | No | Sí | No (solo el detalle de evaluaciones de sus tickets) | Sí |
| Administrar usuarios y roles | No | No | No | Sí |
| Administrar catálogo de servicios | No | No | No | Sí |
| Administrar categorías | No | No | No | No hay interfaz de administración |
| Consultar auditoría filtrable | No | No | No | Sí |

> **Alineación documental (F5):** `docs/trazabilidad.md` y `docs/asistente_rag.md` se actualizaron para reflejar el código: el Técnico asignado puede aplicar sugerencias en un ticket no cerrado y ver el detalle de las evaluaciones de sus tickets. Esta matriz refleja el código.

#### 2.2.1 Matriz IDOR y controles cruzados verificados (`SeguridadMatrizTest`)

| Caso verificado | Resultado esperado |
|---|---|
| Solicitante sobre ticket de otro solicitante (`TKT-2026-0002`) | 403 en ver, editar, actualizar, eliminar, asignar, cambiar estado, comentar, generar/decidir/aplicar RAG y ver evaluación RAG ajena; sin cambios ni auditoría residual. |
| Solicitante sobre su propio ticket abierto | Puede ver, editar y comentar; no puede asignar, cambiar estado ni eliminar. |
| Técnico no asignado sobre un ticket ajeno | 403 en todas las operaciones del ticket y en el acceso RAG; el técnico asignado sí consulta ticket y evaluación. |
| Técnico asignado | Puede comentar y avanzar estado; no puede editar campos, asignar ni eliminar. |
| Supervisor, Técnico y Solicitante frente a rutas de administración | 403 en panel admin, usuarios, servicios y auditoría; las acciones de alta/edición/toggle no alteran el estado. |
| Invitados | Redirección a login en dashboard, tickets, RAG, base de conocimiento, importación y administración. |
| Base de conocimiento por rol | Solicitante sin acceso; Técnico consulta y descarga solo activos; no crea, edita, elimina ni importa; artículos inactivos ocultos para Técnico y visibles para Supervisor/Administrador. |
| CSRF real en entorno local | `POST /tickets/{id}/seguimiento` sin token o con token inválido y cabecera `Sec-Fetch-Site: cross-site` → **HTTP 419** sin persistencia; con token válido → redirección y persistencia. |
| Formularios críticos | Login, creación de ticket, detalle (meta CSRF), alta de usuario y alta de servicio incluyen `_token` o `meta name="csrf-token"`. |

La prueba CSRF cambia temporalmente el entorno de la aplicación a `local` dentro de un `try/finally`, porque Laravel 13 omite la verificación CSRF en el entorno `testing`.

### 2.3 CSRF

- Todos los formularios `POST`, `PUT`, `PATCH` y `DELETE` de las vistas incluyen `@csrf`; los que simulan otro verbo incluyen `@method`.
- El cierre de sesión es `POST /logout` con token.
- La matriz `SeguridadMatrizTest` verifica la presencia de `_token`/meta CSRF en login, creación de ticket, detalle de ticket, alta de usuario y alta de servicio.
- La prueba real de rechazo CSRF (HTTP 419) se ejecuta con el entorno cambiado a `local`, como se describe en 2.2.1.
- El E2E de navegador confirma `post_sin_csrf_http: 419` contra el servidor real del navegador.

### 2.4 XSS y Content Security Policy (CSP)

- Las vistas usan escape estándar de Blade (`{{ ... }}`). Se verificó que no hay salidas `{!! ... !!}` en las vistas y que no hay atributos de evento inline (`onclick`, `onload`, etc.).
- Los títulos dinámicos del layout se limpian con `strip_tags`/decodificación controlada, se limitan y se escapan antes de `<title>`.
- El JavaScript de la interfaz se carga desde archivos externos permitidos por `'self'`: `public/assets/js/app.js` y `public/assets/js/kb-importar.js`.
- **Brecha CSP corregida (25/12/2026):** los dos bloques `<script>` inline que existían en `kb/importar.blade.php` y `kb/importar_preview.blade.php` (filtro de categorías según el servicio) se movieron a `public/assets/js/kb-importar.js`, cargado con `<script src="{{ asset('assets/js/kb-importar.js') }}"></script>`. La CSP (`script-src 'self' https://cdn.jsdelivr.net`, sin `'unsafe-inline'`, más `script-src-attr 'none'`) permite ahora su ejecución y el filtro opera en el navegador. La validación del servidor se mantiene como defensa en profundidad (`Rule::exists('categorias', 'id_categoria')->where('id_servicio_default', id_servicio)` en la vista previa, la confirmación de importación y los formularios de artículo/ticket). No quedan scripts inline en esas vistas; el E2E se re-ejecutó tras el cambio con 0 errores JavaScript.

CSP aplicada por `SecurityHeaders`:

```text
default-src 'self';
base-uri 'self';
form-action 'self';
frame-ancestors 'none';
object-src 'none';
script-src 'self' https://cdn.jsdelivr.net;
script-src-attr 'none';
style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net;
img-src 'self' data:;
font-src 'self' data: https://cdn.jsdelivr.net;
connect-src 'self';
media-src 'self';
worker-src 'self'
```

En peticiones HTTPS (`$request->isSecure()`) se agrega `upgrade-insecure-requests`; en local por HTTP no se agrega para no romper el acceso.

### 2.5 Validación de entrada

- Form Requests y validaciones de controlador para tickets, asignación, estados, comentarios, usuarios, servicios, artículos, importación de manuales y decisiones RAG.
- Login: límites de longitud y rate limiting (5 intentos / 60 s).
- Búsqueda de tickets: texto limitado y comodines `LIKE` (`%`, `_`, `\`) escapados; pruebas con texto largo y comodines en `SecurityHardeningTest`.
- Base de conocimiento: búsqueda FULLTEXT parametrizada; filtros de servicio, categoría, tipo y estado.
- Importación KB: archivo obligatorio de hasta 5 MB, extensiones `pdf`/`md` y MIME permitidos; servicio existente; categoría del servicio; tipo dentro de `TIPOS_DOCUMENTO`; título base opcional de hasta 150 caracteres y palabras clave opcionales de hasta 200; máximo 30 fragmentos; cada fragmento con título (3–180) y contenido (20–9000); síntomas (20–5000) y palabras clave (3–200) al confirmar.
- Evidencias de ticket: máximo 5 archivos, 2 MB por archivo, extensiones `jpg`, `jpeg`, `png`, `pdf`, `docx` y validación MIME.
- Decisión RAG (`RagDecisionRequest`): `decision_tecnico` obligatoria en `Aceptada`/`Modificada`/`Descartada`; `solucion_final_tecnico` obligatoria si es `Modificada` (máx. 10 000); `comentario_tecnico` obligatorio si es `Descartada` (máx. 2000).
- Auditoría: `q` recortado a 100 caracteres y comodines escapados; `modulo` y `accion` exactos; `id_usuario` entero; `desde`/`hasta` con expresión regular `YYYY-MM-DD`.
- Aplicación de sugerencias RAG: el servicio debe existir y estar activo (por nombre o código), la categoría debe pertenecer al servicio, la prioridad debe existir y el ticket debe seguir abierto; si no hay cambios informa que la clasificación ya estaba aplicada.
- Servicios: código con formato de mayúsculas/números/guiones (máx. 20), nombre único (máx. 100) y descripción (máx. 255).

### 2.6 Consultas preparadas e inyección SQL

- El acceso a datos usa Eloquent y Query Builder con parámetros vinculados.
- La búsqueda FULLTEXT de la base de conocimiento usa `whereFullText`/`selectRaw` solo con expresiones fijas y valores vinculados; no concatena entrada del usuario en SQL.
- En tickets, base de conocimiento (búsqueda), servicios y auditoría los comodines `LIKE` se escapan antes de construir el patrón.
- Se revisó que no se use `DB::unprepared`, `whereRaw` con entrada directa ni interpolación de entrada del usuario en SQL en el código de la aplicación.

### 2.7 Gestión de evidencias y archivos

Evidencias de tickets (`TicketRequest`, `TicketController`):

| Control | Implementación |
|---|---|
| Tipos permitidos | `jpg`, `jpeg`, `png`, `pdf`, `docx`, validados con `mimes` en el servidor (la ayuda visual del formulario menciona JPG, PNG, PDF o DOCX; JPEG está permitido por la regla). |
| Cantidad y tamaño | Máximo 5 archivos por operación; máximo 2 MB por archivo. |
| Almacenamiento | Disco `local` privado (`storage/app/private/ticket_evidencias/{id_ticket}/`), fuera de `public/`. |
| Nombre original | Se eliminan rutas, separadores, caracteres de control y puntos iniciales; se limita a 180 caracteres. |
| Extensión | Se normaliza y se valida contra la lista permitida; si no coincide, se descarta la carga. |
| Ruta | Debe comenzar con `ticket_evidencias/{id_ticket}/`; se rechazan rutas absolutas, `..`, bytes nulos y archivos de otro ticket. |
| Verificación física | Se resuelve `realpath` y se comprueba que el archivo permanezca dentro de la raíz del disco local. |
| Descarga | Requiere autorización sobre el ticket y relación evidencia-ticket; usa un nombre de descarga sanitizado. |
| Eliminación | Solo se borran archivos con ruta segura; las rutas inválidas se ignoran. |

Documentos originales de la base de conocimiento (`DocumentoKbController`):

| Control | Implementación |
|---|---|
| Tipos y tamaño | Solo PDF o Markdown (`.md`), máximo 5 MB; se valida extensión, MIME y contenido extraíble. |
| Temporal | Se guarda en `importaciones_kb/{uuid}.{ext}` (disco privado) y se registra metadatos en `importaciones_kb/{token}.json` con `id_usuario`, hash SHA-256, extensión, tamaño, MIME y fragmentos. |
| Confirmación | Valida `token` UUID, propiedad por `id_usuario`, existencia del temporal y que el SHA-256 del archivo temporal coincida con el registrado antes de moverlo a `documentos_kb/{hash}.{ext}`. |
| Permanencia | El original se conserva en el disco privado (`storage/app/private/documentos_kb/`); los artículos creados comparten `documento_grupo = token`, `archivo_ruta`, `archivo_hash`, `archivo_mime` y `archivo_tamano`. |
| Descarga | Ruta `GET /kb/{articulo}/documento` (`kb.documento.download`): autoriza con `BaseConocimientoPolicy::view` y responde 404 si no hay ruta o el archivo no existe. El Técnico solo puede descargar artículos activos; Supervisor/Administrador también inactivos. |
| Auditoría | La confirmación registra `IMPORTAR_DOCUMENTO_KB` con nombre, cantidad de fragmentos y prefijo del hash (no guarda el archivo ni la clave API). |
| Límites | Sin OCR (un PDF escaneado sin texto seleccionable no se importa) y sin análisis antivirus; el archivo se sirve como descarga desde almacenamiento privado. |

### 2.8 Cabeceras HTTP

El middleware global `App\Http\Middleware\SecurityHeaders` se registra con `$middleware->append(...)` en `bootstrap/app.php`, por lo que se aplica también a respuestas de error y rutas no encontradas.

| Cabecera | Valor |
|---|---|
| `Content-Security-Policy` | Política descrita en la sección 2.4. |
| `X-Content-Type-Options` | `nosniff` |
| `X-Frame-Options` | `DENY` |
| `Referrer-Policy` | `strict-origin-when-cross-origin` |
| `Permissions-Policy` | `accelerometer=(), camera=(), geolocation=(), gyroscope=(), magnetometer=(), microphone=(), payment=(), usb=()` |
| `X-Permitted-Cross-Domain-Policies` | `none` |
| `X-XSS-Protection` | `0` (se desactiva el filtro legado) |
| `Cross-Origin-Opener-Policy` | `same-origin` |
| `Cross-Origin-Resource-Policy` | `same-origin` |
| `Cache-Control` | `no-store, no-cache, must-revalidate, max-age=0` |
| `Pragma` / `Expires` | `no-cache` / `0` |
| `Strict-Transport-Security` | `max-age=31536000; includeSubDomains`, solo si la petición es HTTPS y el entorno es `production`. |

En peticiones HTTPS se añade `upgrade-insecure-requests` a la CSP. Las pruebas `SecurityHardeningTest` verifican cabeceras y caché, CSP, cabeceras en respuestas 404 y HSTS/`upgrade-insecure-requests` solo en producción sobre HTTPS.

### 2.9 Manejo de secretos y configuración

- `.env` está ignorado por Git (`.gitignore`); `.env.example` no contiene valores en `APP_KEY`, `GEMINI_API_KEY` ni `DB_PASSWORD`.
- `GEMINI_API_KEY` se configura solo en el entorno local y se envía a Gemini en la cabecera `x-goog-api-key`. `GeminiClient` reemplaza la clave por `[API_KEY_OCULTA]` si aparece en mensajes de error.
- `APP_DEBUG=true` es solo para local; en producción debe ser `false`.
- Las credenciales locales de XAMPP (`root` sin contraseña) no deben reutilizarse en producción.
- `GEMINI_BASE_URL` se lee en `config/services.php` (valor por defecto `https://generativelanguage.googleapis.com/v1beta`) y no figura en `.env.example`; en el E2E se usa para apuntar a un stub HTTP local.
- Riesgos de secretos documentados en `docs/00_riesgos_secretos.md`:
  - `GRUPO_02/HelpDesRAG.zip` (30/11/2026) contiene `.env` y logs históricos: es un respaldo privado y **nunca debe entregarse**.
  - `Respaldos/2026-12-20_pre_U3/` contiene copia íntegra de `.env`, logs y despliegue: carpeta privada, no versionada ni incluida en entregas.
  - Los logs de `Avance_U3` y `HelpDesRAG/htdocs` se excluyen de entregables.
- `docs/00_politica_entregables.md` prohíbe modificar `HelpDesRAG/htdocs/` durante F1–F5; cualquier despliegue futuro exige respaldo previo y aprobación explícita.

### 2.10 Auditoría

`Auditoria::registrar` guarda usuario, módulo, acción, descripción, IP, user agent y fecha. Entre los eventos registrados por el código:

- Autenticación y sesión: `LOGIN_EXITOSO`, `LOGIN_FALLIDO`, `LOGIN_BLOQUEADO`, `LOGOUT`, `SESION_INACTIVA`, `ACCESO_DENEGADO`.
- Tickets: `REGISTRO_TICKET`, `ACTUALIZAR_TICKET`, `ELIMINAR_TICKET`, `ASIGNAR_TECNICO`, `CAMBIO_ESTADO`, `AGREGAR_SEGUIMIENTO`.
- RAG: `GENERAR_RECOMENDACION_RAG`, `ERROR_RECOMENDACION_RAG`, `GENERAR_RECOMENDACION_IA`, `ERROR_RECOMENDACION_IA`, `DECISION_RAG`, `APLICAR_SUGERENCIAS_RAG`.
- Base de conocimiento: creación/actualización/eliminación de artículos e `IMPORTAR_DOCUMENTO_KB`.
- Administración: `REGISTRO_USUARIO`, `ACTUALIZACION_USUARIO`, `ACTIVACION_USUARIO`, `DESACTIVACION_USUARIO`, `REGISTRO_SERVICIO`, `ACTUALIZACION_SERVICIO`, `ACTIVACION_SERVICIO`, `DESACTIVACION_SERVICIO`.

La pantalla `/admin/auditoria` (solo Administrador) permite filtrar por texto (`q`, máx. 100, comodines escapados), módulo, acción, usuario y rango de fechas (`desde`/`hasta`), con paginación de 20 y orden descendente. La auditoría no tiene una ruta de detalle separada.

### 2.11 Dependencias

- `composer.lock` existe y la aplicación usa Laravel 13.40.0, `smalot/pdfparser` 2.15.0, entre otros paquetes.
- **`composer audit --locked` ejecutado el 21/12/2026 reportó 73 avisos de seguridad que afectan a 12 paquetes** (10 de severidad alta, 51 media, 12 baja): `guzzlehttp/guzzle`, `laravel/framework`, `laravel/pint` (desarrollo), `league/commonmark`, `nesbot/carbon`, `symfony/error-handler`, `symfony/http-foundation`, `symfony/http-kernel`, `symfony/mailer`, `symfony/mime`, `symfony/routing` y `vlucas/phpdotenv`. No se actualizaron dependencias en esta revisión documental; el hallazgo queda como brecha abierta (sección 6).
- `package-lock.json` **sí existe** (corrige la afirmación de U2). `npm audit` ejecutado el 21/12/2026 reportó **0 vulnerabilidades** (tanto completo como `--omit=dev`).
- Las dependencias frontend de la interfaz (Bootstrap 5.3.2 y Bootstrap Icons 1.11.3) se cargan desde `https://cdn.jsdelivr.net` sin Subresource Integrity (SRI). `package.json` incluye dependencias de desarrollo para Vite/Tailwind y Playwright Core, pero la aplicación normal no requiere Node.js ni compilación de assets.

### 2.12 Pruebas de seguridad U3

**`tests/Feature/SecurityHardeningTest.php` — 13 pruebas / 71 aserciones**

| Prueba | Qué valida |
|---|---|
| Cabeceras y caché | Cabeceras de seguridad, ausencia de HSTS en HTTP local y `Cache-Control: no-store`. |
| CSP | Restricciones de scripts, estilos, fuentes, frames y ausencia de `unsafe-eval`. |
| Errores 404 | Las respuestas 404 también reciben cabeceras. |
| HSTS | Solo se agrega en producción sobre HTTPS, junto con `upgrade-insecure-requests`. |
| Títulos | El título dinámico se limpia y no se interpreta como HTML. |
| Búsqueda de tickets | Texto excesivamente largo y comodines `LIKE` no alteran el resultado esperado. |
| Login | Contraseña excesiva se rechaza sin autenticar. |
| CSRF | El formulario de acceso incluye `_token`. |
| Evidencias | Se bloquean *path traversal*, rutas de otro ticket y nombres con rutas o caracteres de control. |
| Roles y métricas | El Solicitante no ve métricas globales ni el registro RAG; Supervisor y Administrador sí. |

**`tests/Feature/SeguridadMatrizTest.php` — 9 pruebas**

Cubre la matriz IDOR/roles/CSRF descrita en la sección 2.2.1: tickets ajenos entre solicitantes, ticket propio del Solicitante, técnico no asignado frente a asignado, técnico asignado, roles no administradores frente a administración, invitados, base de conocimiento por rol, CSRF real 419 y formularios críticos con token.

**E2E de navegador (`npm run e2e` → `node e2e/run.mjs`)**

- Playwright Core `^1.66.1` con Chrome/Edge del sistema, 17 pasos, base aislada `helpdesk_rag_db_e2e`, servidor `php artisan serve` y stub HTTP local de Gemini (`GEMINI_BASE_URL`).
- Evidencia en `docs/evidencias/e2e/resultados_e2e.json` y 10 capturas PNG (`01_dashboard_solicitante.png` … `10_dashboard_movil.png`).
- Resultado de la re-ejecución tras corregir la CSP (25/12/2026): `resultado: ok`, 17 pasos, 90 613 ms, `post_sin_csrf_http: 419`, `acceso_admin_solicitante_http: 403`, `stub_gemini_llamadas: 1`, `errores_javascript: []`.

**Suite completa**

- Ejecución de cierre (25/12/2026): **219 passed (1769 assertions)**, 0 fallos, 189,24 s, sobre `helpdesk_rag_db_test`; `vendor\bin\pint --test`: `passed`.
- Línea base histórica U2: 143 pruebas / 828 aserciones. No se generó porcentaje de cobertura porque el entorno no tiene Xdebug ni PCOV (GAP-02).

Comandos:

```bash
php artisan test
php artisan test --filter=SecurityHardeningTest
php artisan test --filter=SeguridadMatrizTest
npm run e2e
composer audit --locked
npm audit
php artisan view:cache
```

## 3. Decisiones de la revisión

1. **Cifrado de sesión activado.** `SESSION_ENCRYPT=true` en `.env.example`; el contenido de la sesión se cifra en el servidor.
2. **Métricas globales restringidas.** El dashboard calcula y muestra métricas de conocimiento/RAG solo según permiso (`viewAny` de `BaseConocimiento`/`EvaluacionRag`); el Solicitante no ve el panel lateral de métricas, el Técnico ve la tarjeta de base de conocimiento, y Supervisor/Administrador ven además RAG (y Administrador, administración).
3. **Cookies y depuración documentadas.** En producción: `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true` con HTTPS obligatorio y `SESSION_HTTP_ONLY=true`.
4. **CSP compatible con la interfaz actual.** Se mantiene `'unsafe-inline'` solo para estilos y se permite el CDN de Bootstrap/Bootstrap Icons. No se habilita para scripts: el JavaScript propio se sirve desde `public/assets/js/app.js` y `public/assets/js/kb-importar.js` (`'self'`), sin scripts inline en las vistas (corrección verificada el 25/12/2026).
5. **Archivos privados.** Evidencias de tickets y documentos originales de la base de conocimiento se guardan en el disco `local` privado (`storage/app/private`) y se descargan solo mediante rutas autorizadas.
6. **RAG con límite y sin simulación.** La generación está limitada a 6 solicitudes por minuto por usuario (`throttle:6,1`); si falta la clave o el proveedor falla, se persiste una evaluación en estado `error` sin solución simulada.
7. **Aplicación de sugerencias bajo validación de catálogo.** El botón “Aplicar sugerencias al ticket” solo actualiza clasificación si el servicio está activo, la categoría pertenece al servicio y la prioridad existe; registra `APLICAR_SUGERENCIAS_RAG`.

## 4. Amenazas y riesgos residuales

| Amenaza | Control vigente | Riesgo residual |
|---|---|---|
| Fuerza bruta / credenciales filtradas | Rate limiting 5 intentos/60 s, bcrypt, cuentas inactivas | Sin MFA, sin recuperación de contraseña autoservicio y sin bloqueo persistente más allá de la ventana de 60 s. |
| Fijación de sesión / robo de cookie | Regeneración de sesión, `HttpOnly`, `SameSite=Lax`, cifrado de sesión, `Secure` en producción | En local la cookie no es `Secure` (HTTP); depende de configuración correcta en producción. |
| CSRF | `@csrf`/`@method` en formularios, `POST` para logout, prueba real 419 | Formularios futuros deben mantener el token; la suite lo verifica en formularios críticos. |
| XSS | Escape Blade, sin `{!! !!}`, sanitización de `<title>`, CSP estricta sin scripts inline, `script-src-attr 'none'` | Los scripts propios se cargan desde archivos de `'self'`; cualquier JavaScript nuevo debe ir a un archivo externo y no a un `<script>` inline. |
| Inyección SQL | Eloquent/Query Builder con bindings, FULLTEXT parametrizado, comodines escapados | Revisión de código, no prueba formal de penetración; nuevas consultas raw deberían revisarse. |
| IDOR / escalada de privilegios | Políticas, middleware `role`, `visiblesPara`, matriz `SeguridadMatrizTest` | Cobertura de pruebas sobre los flujos principales; no sustituye pentest. |
| Carga de archivos maliciosos | Extensiones/MIME permitidos, tamaño limitado, nombre saneado, almacenamiento privado y descarga autorizada | Sin análisis antivirus ni desinfección; PDF/DOCX se aceptan por firma de tipo. |
| Path traversal / acceso a archivos ajenos | Validación de ruta, pertenencia al ticket, `realpath` y raíz del disco; documentos KB con hash y propiedad | Evidencias y documentos se sirven con `Storage::download`; revisar permisos del sistema de archivos del servidor. |
| Fuga de secretos | `.env` ignorado, `.env.example` vacío, clave ocultada en errores, logs excluidos | `HelpDesRAG.zip` y `Respaldos/` contienen secretos: nunca compartir; rotar si se exponen. |
| Abuso/costo de la API Gemini | `throttle:6,1` en generación, timeout 45 s, máximo de tokens, cuota del proveedor | La cuota gratuita (20 solicitudes/día por modelo) puede agotarse; un 429 no usa respaldo. |
| Prompt injection / fuga de datos a IA | Solo artículos activos de la base de conocimiento; datos sintéticos en la política de privacidad | No hay filtro automático de datos personales en descripciones; depende de que el operador no ingrese datos reales. |
| Cadena de suministro | `composer.lock`, `package-lock.json`, auditorías ejecutadas | 73 avisos de `composer audit` sin corregir (10 alta); CDN sin SRI; Bootstrap/iconos dependen de `cdn.jsdelivr.net`. |
| Fuerza bruta de endpoints / scraping | Autenticación y `throttle:6,1` en RAG | No hay WAF ni rate limiting del servidor web documentado en el repositorio. |
| Clickjacking / sniffing | `X-Frame-Options: DENY`, `frame-ancestors 'none'`, `nosniff`, `Referrer-Policy`, `Permissions-Policy` | Ninguno relevante más allá de la configuración del servidor. |
| Exposición de información en errores | `APP_DEBUG` debe ser `false` en producción; auditoría de eventos | Depende de la configuración del hosting; en el sitio público verificado solo se comprobó login y dashboard de Administrador. |

## 5. Checklist para producción

### Aplicación

- [ ] `APP_ENV=production`.
- [ ] `APP_DEBUG=false`.
- [ ] `APP_URL=https://dominio-institucional`.
- [ ] `APP_KEY` generada, respaldada y rotada según política.
- [ ] `SESSION_DRIVER=database` o `redis`; `SESSION_ENCRYPT=true`; `SESSION_HTTP_ONLY=true`; `SESSION_SAME_SITE=lax`.
- [ ] `SESSION_SECURE_COOKIE=true` con HTTPS.
- [ ] `php artisan config:cache`, `route:cache` y `view:cache` tras el despliegue.
- [ ] `composer install --no-dev --optimize-autoloader`.
- [ ] Resolver o aceptar formalmente los avisos vigentes de `composer audit --locked` antes de exponer públicamente.

### Infraestructura

- [ ] Document root apuntando a `public/`, no a la raíz del proyecto.
- [ ] Bloquear acceso web a `.env`, `storage/`, `vendor/`, `composer.json`, `composer.lock`, `artisan` y archivos de respaldo.
- [ ] HTTPS con certificado válido y redirección de HTTP a HTTPS.
- [ ] HSTS solo después de validar HTTPS en todos los subdominios; no incluir `preload` sin revisión.
- [ ] Si hay proxy inverso, configurar proxies confiables para que `isSecure()` detecte HTTPS y se emitan HSTS y `upgrade-insecure-requests`.
- [ ] Permisos de `storage/` (incluido `storage/app/private`) y `bootstrap/cache/` limitados al usuario de la aplicación.
- [ ] `expose_php=Off` y funciones peligrosas deshabilitadas en PHP.
- [ ] Rate limiting adicional en el servidor web o WAF.
- [ ] Aislamiento del directorio de respaldos fuera del document root.

### Datos y secretos

- [ ] Usuario de base de datos dedicado, con privilegios mínimos y contraseña fuerte; no usar `root`.
- [ ] Copias de seguridad cifradas y prueba de restauración documentada (ver `docs/despliegue.md`).
- [ ] `GEMINI_API_KEY` restringida por cuota/proyecto y rotada si se sospecha exposición.
- [ ] Cuentas demo eliminadas o desactivadas; no ejecutar seeders de demostración en producción.
- [ ] Contraseñas iniciales entregadas por canal seguro y cambio obligatorio.
- [ ] No desplegar ni entregar `HelpDesRAG.zip`, `Respaldos/`, `.env` ni logs.

### Operación

- [ ] Monitoreo de errores 401/403/419/429/500 y de eventos de auditoría.
- [ ] Rotación y retención de logs.
- [ ] Revisión periódica de dependencias (`composer audit --locked`, `npm audit`) y plan de actualización.
- [ ] Revisión de la CSP al agregar nuevos CDN, fuentes o integraciones; mantener el JavaScript propio en archivos externos permitidos por `'self'` (sin scripts inline).
- [ ] SRI o alojamiento local de Bootstrap/Bootstrap Icons para reducir dependencia del CDN.

## 6. Límites, brechas y discrepancias detectadas

1. **Sin pentest ni análisis externo nuevo en U3.** La revisión es interna y automatizada. Las evidencias ZAP de `GRUPO_02/Auditoria/` son históricas de U2 y no se tocaron; no deben presentarse como evidencia de seguridad de U3.
2. **Avisos de dependencias sin corregir.** `composer audit --locked` del 21/12/2026 reporta 73 avisos en 12 paquetes (10 alta, 51 media, 12 baja). No se actualizaron dependencias en esta revisión documental; se recomienda actualizar en una rama controlada, reejecutar la suite completa, el E2E y las auditorías antes de cualquier difusión pública.
3. **CSP corregida y verificada.** Los scripts de importación se movieron a `public/assets/js/kb-importar.js` y las vistas los cargan desde `'self'`; el E2E posterior (`resultado: ok`, 90 613 ms, 0 errores JavaScript) confirmó que no hay errores de CSP ni de JavaScript en el flujo. La validación del servidor sobre pertenencia categoría-servicio se mantiene.
4. **Discrepancias documentales sobre permisos RAG (resueltas en F5).** `docs/trazabilidad.md`, `docs/asistente_rag.md` y `docs/manual_usuario.md` se alinearon con el código: el Técnico asignado puede aplicar sugerencias en un ticket no cerrado y consultar el detalle de las evaluaciones de sus tickets; la bitácora general sigue restringida a Supervisor y Administrador.
5. **Gestión de categorías.** Las rutas administrativas cubren `/admin/servicios`, `/admin/usuarios` y `/admin/auditoria`; no existe CRUD de categorías en la interfaz. Las categorías provienen de los seeders/migraciones y se validan al crear artículos, tickets e importar manuales. `docs/trazabilidad.md` ya no atribuye administración de categorías al Administrador.
6. **Cobertura y pruebas de carga.** No hay porcentaje de cobertura (sin Xdebug/PCOV, GAP-02) ni prueba de carga/concurrencia formal (GAP-01); k6 quedó fuera de alcance y `AUDITORIA_K6` no se modificó.
7. **Repositorio y CI.** Rama local `u3`, sin remoto, sin push y sin integración continua (decisión E1, GAP-07); por tanto `composer audit`/`npm audit`/pruebas no se ejecutan automáticamente en un pipeline.
8. **Frontend sin SRI.** Bootstrap y Bootstrap Icons se cargan desde `cdn.jsdelivr.net` sin Subresource Integrity; se recomienda SRI o alojamiento local.
9. **Archivos.** No hay análisis antivirus ni OCR; un PDF escaneado sin texto seleccionable requiere conversión previa. Los documentos se guardan en disco privado, pero la protección depende también de los permisos del sistema de archivos del servidor.
10. **Despliegue.** El sitio público `https://u3-helpdeskrag.infinityfree.me/login` fue verificado el 25/12/2026 en login y dashboard de Administrador (0 errores JavaScript); no se probaron flujos de escritura ni el resto de roles en producción. `HelpDesRAG/htdocs/` sigue siendo una copia previa protegida que no se modificó. Ver `docs/despliegue.md`.
11. **Documentación alineada en F5.** `docs/pruebas.md` (secciones 9.2, 9.3 y 12.3), `docs/evidencias/F3_seguridad_validacion.md` (sección 3.1), `docs/asistente_rag.md`, `docs/trazabilidad.md` y `docs/arquitectura.md` se actualizaron con las corridas reales (principal `gemini-3.5-flash-lite`, 24/27 exitosas; incidencia `gemini-helium`, 16/30), la validación 6/6 y los intervalos de confianza. Las notas humanas siguen sin existir y se declaran como brecha (GAP-03).

## 7. Referencias

- [Autenticación y roles (histórico U2)](historico_U2/autenticacion.md)
- [Gestión de tickets (histórico U2)](historico_U2/tickets.md)
- [Base de conocimiento (histórico U2)](historico_U2/base_conocimiento.md)
- [Asistente RAG](asistente_rag.md)
- [Base de datos](base_de_datos.md)
- [Pruebas y validación](pruebas.md)
- [Trazabilidad](trazabilidad.md)
- [Manual técnico](manual_tecnico.md)
- [Despliegue](despliegue.md)
- [Evidencias F3 — Seguridad, E2E y validación](evidencias/F3_seguridad_validacion.md)
- [Resultados E2E](evidencias/e2e/resultados_e2e.json)
- [Política de entregables](00_politica_entregables.md)
- [Riesgos de secretos](00_riesgos_secretos.md)
