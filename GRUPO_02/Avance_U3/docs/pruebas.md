# Pruebas y validación - Avance U3 (HelpDesk RAG)

**Fecha de actualización:** 25/12/2026

## 1. Objetivo y alcance

Este documento describe la estrategia, el entorno, las suites, los casos y los resultados de las pruebas del **Avance U3** (Semana 12), que amplía la línea base del Avance U2 (Semana 11). Su propósito es demostrar que:

- RF01–RF12 se verifican con pruebas automatizadas y reproducibles, sin recomendaciones ficticias ni IA simulada dentro de la aplicación;
- las funcionalidades nuevas de U3 (dashboard por servicio, CRUD de usuarios y servicios, pantalla de auditoría, aplicar sugerencias RAG, importación de manuales PDF/MD, métodos comparativos de IA, dataset, métricas, evaluación humana, reproducibilidad y validación) están cubiertas;
- la seguridad transversal (roles, permisos, CSRF, IDOR), los flujos completos en navegador (E2E) y la consistencia del experimento (conteos, denominadores, faltantes, CSV y métricas) se verifican con evidencia.

La integración con Gemini se prueba con `Http::fake()` en la suite automatizada. Las llamadas reales se registran aparte como evidencia (F2.1 y experimento formal reducido en F3.5); el E2E usa un stub HTTP local de Gemini para ser determinista y no consumir cuota real.

## 2. Entorno de pruebas

| Elemento | Configuración |
|---|---|
| Framework | Laravel 13.40.0 / PHPUnit 12 |
| PHP | 8.5.12 |
| Base de datos | MariaDB 10.11.16 de XAMPP (`127.0.0.1:3306`, usuario local `root`, sin contraseña) |
| Base de pruebas PHPUnit | `helpdesk_rag_db_test` (fijada en `phpunit.xml`) |
| Base aislada del experimento | `helpdesk_rag_eval_db` (solo catálogo, usuarios, tickets sintéticos y corpus `KB-EVAL-001..018`) |
| Base aislada E2E | `helpdesk_rag_db_e2e` (se recrea con `migrate:fresh --seed` en cada ejecución) |
| Caché / sesión / colas | `array` / `array` / `sync` |
| Hash | `BCRYPT_ROUNDS=4` |
| Índice de recuperación | FULLTEXT InnoDB `idx_kb_busqueda_rag` |
| Node.js / npm | 22.23.4 / 10.9.9 |
| E2E | Playwright Core `^1.66.1` + Chrome o Edge instalado en el sistema (no descarga navegadores) |
| Navegador de referencia | Google Chrome en `C:\Program Files\Google\Chrome\Application\chrome.exe` (alternativa Edge) |

Las pruebas PHPUnit no usan `helpdesk_rag_db` ni datos reales. El experimento y el E2E usan bases dedicadas para no mezclar catálogo demo, corpus de evaluación ni datos de navegador.

## 3. Estrategia

### 3.1 Niveles de prueba

- **Unitarias:** reglas puras de autorización en `TicketPolicy` sin base de datos.
- **Feature/HTTP:** rutas, middleware, políticas, Form Requests, controladores, vistas y persistencia con la base de pruebas.
- **Integración de datos:** seeders, índices FULLTEXT, recuperación de conocimiento, dataset sintético, importación de manuales y persistencia RAG.
- **Regresión de seguridad:** cabeceras, CSP, sesiones, rutas de evidencias, búsquedas con comodines, matriz cruzada de roles/IDOR y CSRF real (HTTP 419).
- **E2E de navegador:** recorrido de los flujos críticos con Playwright Core, servidor Laravel real, base aislada y stub HTTP local de Gemini.
- **Validación experimental:** comprobación de conteos esperados, combinaciones caso/método/repetición, integridad contra el dataset versionado, coherencia JSON/CSV y recálculo de métricas.

### 3.2 Aislamiento de la base de datos

- Las pruebas sin FULLTEXT usan `RefreshDatabase`: cada prueba se ejecuta en una transacción que se revierte.
- Las pruebas de FULLTEXT y experimento usan `DatabaseTruncation` y el trait `Tests\Concerns\ResetsTruncatedDatabase`. InnoDB no siempre refleja en el índice FULLTEXT las filas insertadas dentro de una transacción abierta; por eso se truncan las tablas y se siembran datos fuera de una transacción. El trait limpia la base al terminar cada prueba.
- El experimento formal usa `helpdesk_rag_eval_db`: se ejecuta `migrate:fresh --seed`, se siembra `EvaluacionRagSeeder` y se eliminan los artículos demo para dejar solo los 18 artículos `KB-EVAL-*`; el runner verifica que no haya artículos fuera del corpus.
- El E2E usa `helpdesk_rag_db_e2e` y `e2e/preparar_db.php`, que crea la base si no existe antes de `migrate:fresh --seed`.

### 3.3 Datos sintéticos y protección de secretos

Todos los usuarios, tickets, artículos y casos de evaluación son sintéticos y están marcados como tales (`es_dato_sintetico = true` en evaluaciones). La API key de Gemini vive solo en `.env` local (ignorado por Git), nunca se imprime ni se guarda en manifiestos, paquetes de reproducibilidad o capturas. `.env.example` no contiene secretos. Los logs y salidas de `storage/app/private` quedan fuera de Git.

## 4. Ejecución

```powershell
cd GRUPO_02\Avance_U3

# Suite completa PHPUnit (requiere MariaDB activo)
php artisan test

# Solo pruebas unitarias
php artisan test --testsuite=Unit

# Suites específicas
php artisan test --filter=SeguridadMatrizTest
php artisan test --filter=ValidacionExperimentoRagTest
php artisan test --filter='ExperimentoRagTest|MetricasRagTest'

# E2E de navegador (instalar dependencias una vez con npm install si faltan)
npm run e2e

# Experimento, métricas y validación (base dedicada)
$env:DB_DATABASE='helpdesk_rag_eval_db'
php artisan rag:experiment --metodo=Asistente_RAG,LLM_Sin_Contexto,Recuperacion_KB --run-id=<run-id>
php artisan rag:metrics storage/app/private/experimentos/rag/<run-id>/resultados.json
php artisan rag:validar storage/app/private/experimentos/rag/<run-id>/resultados.json --estricto --guardar

# Evaluación humana (exportar cuadernillo ciego; consolidar solo con notas reales)
php artisan rag:evaluacion-humana exportar storage/app/private/experimentos/rag/<run-id>/resultados.json
php artisan rag:reproducibilidad --resultados=storage/app/private/experimentos/rag/<run-id>/resultados.json
```

Requisito previo: MariaDB de XAMPP activo y permisos locales para crear/migrar `helpdesk_rag_db_test`, `helpdesk_rag_db_e2e` y `helpdesk_rag_eval_db`.

## 5. Suites y cobertura

### 5.1 Línea base histórica U2 (143 pruebas / 828 aserciones)

El Avance U2 se validó con 143 pruebas y 828 aserciones, distribuidas en: `AuthenticationTest` (12), `RoleAccessTest` (4), `TicketManagementTest` (26), `TicketFiltersTest` (6), `TicketWorkflowValidationTest` (8), `DashboardTest` (7), `AdminPanelTest` (4), `KnowledgeBaseTest` (13), `KnowledgeRetrieverTest` (5), `AsistenteRagTest` (14), `RagFlowsTest` (8), `GeminiClientTest` (4 en U2), `SecurityHardeningTest` (13), `SeederIntegrityTest` (5), `RouteSmokeTest` (5), `TicketPolicyTest` (7) y `ExampleTest` (2). Ejecuciones históricas de referencia: 9 de noviembre de 2026 (143/828 en 77.89 s), 10 de noviembre de 2026 (143/828 en 144.17 s y 75.82 s). Esta línea base se conserva en `Avance_U2` como referencia congelada y se amplió en `Avance_U3`.

### 5.2 Suites acumuladas de U3

| Suite | Tipo | Pruebas | Propósito |
|---|---|---:|---|
| `AuthenticationTest` | Feature | 12 | Login, logout, credenciales inválidas, usuario inactivo, límite de intentos y sesión. |
| `RoleAccessTest` | Feature | 4 | Acceso al dashboard y al panel administrativo según rol. |
| `DashboardTest` | Feature | 9 | Totales por rol, últimos tickets, métricas restringidas y agrupación de tickets por servicio (RF07). |
| `AdminPanelTest` | Feature | 4 | Panel de usuarios y roles; no exposición de hashes. |
| `AdminUsuariosTest` | Feature | 8 | Alta, edición, cambio de rol, activación/desactivación y contraseña de usuarios (RF09a). |
| `AdminServiciosTest` | Feature | 7 | Alta, edición y activación/desactivación de servicios del catálogo (RF09b). |
| `AuditoriaPanelTest` | Feature | 4 | Pantalla de auditoría con filtros por acción/usuario/ticket y detalle (RF10). |
| `TicketManagementTest` | Feature | 26 | Creación, validación, evidencias, visibilidad, asignación, estados, comentarios, descarga y auditoría. |
| `TicketFiltersTest` | Feature | 6 | Búsqueda por código/asunto, comodines literales, filtros, alcance por rol y paginación. |
| `TicketWorkflowValidationTest` | Feature | 8 | Asignación inválida, reasignación, saltos de estado, reapertura, comentarios y límites de evidencias. |
| `KnowledgeBaseTest` | Feature | 13 | CRUD de artículos, permisos, validación, búsqueda FULLTEXT, inactivos e integridad referencial. |
| `KnowledgeRetrieverTest` | Feature | 5 | Prioridad por servicio, exclusión de inactivos, límites y respaldo por categoría/servicio. |
| `ImportacionDocumentoKbTest` | Feature | 5 | Importación de manuales PDF/MD, extracción de texto, fragmentación por secciones y evidencia documental (F1.7). |
| `AsistenteRagTest` | Feature | 14 | Generación RAG con Gemini simulado, errores, panel, decisión y bitácora. |
| `AsistenteRagMetodosTest` | Feature | 5 | Método `Asistente_RAG`, `LLM_Sin_Contexto` y `Recuperacion_KB`; etiqueta de método y auditoría (F2.2). |
| `RagFlowsTest` | Feature | 8 | Generación por Supervisor/Admin, bloqueo por cierre, decisiones inválidas y filtros del registro RAG. |
| `RagApplySuggestionsTest` | Feature | 7 | Aplicación validada de sugerencias de clasificación al ticket y auditoría `APLICAR_SUGERENCIAS_RAG` (F1.5). |
| `GeminiClientTest` | Feature | 10 | Contrato HTTP con Gemini, cabeceras, parseo de texto visible, fallback 404/400/503, errores y `ia:verificar-modelo` (F2.1). |
| `EvaluacionRagDatasetTest` | Feature | 4 | Dataset sintético versionado: 30 casos, 18 artículos, estratificación, hashes SHA-256 e idempotencia (F2.3). |
| `ExperimentoRagTest` | Feature | 4 | Runner `rag:experiment`: persistencia, prompt ciego, reintentos, exportación JSON/CSV y rechazo de corpus mixto (F2.4). |
| `MetricasRagTest` | Feature | 3 | `rag:metrics`: accuracy, macro F1, recuperación, latencias, tokens, errores y archivo `metricas.json` (F2.5). |
| `EvaluacionHumanaRagTest` | Feature | 3 | Cuadernillo ciego, consolidación, validación de notas y acuerdo entre evaluadores (F2.6). |
| `PaqueteReproducibilidadRagTest` | Feature | 2 | Paquete reproducible sin API key, hashes y advertencia de BD sin evaluaciones (F2.7). |
| `ValidacionExperimentoRagTest` | Feature | 7 | Validación de conteos, combinaciones, integridad contra dataset, CSV, métricas y denominadores con errores (F3.5). |
| `SecurityHardeningTest` | Feature | 13 | Cabeceras, CSP, HSTS, títulos, comodines, sesión, evidencias y métricas restringidas. |
| `SeguridadMatrizTest` | Feature | 9 | Matriz cruzada de roles, IDOR entre tickets/evaluaciones, CSRF real 419, KB y formularios con token (F3.3). |
| `SeederIntegrityTest` | Feature | 5 | Volumen, distribución, idempotencia y contraseñas hasheadas de los seeders. |
| `RouteSmokeTest` | Feature | 5 | Humo de rutas principales para invitado, Solicitante, Técnico, Supervisor y Admin. |
| `TicketPolicyTest` | Unit | 7 | Reglas de ver, editar, eliminar, asignar, cambiar estado, comentar y RAG. |
| `ExampleTest` (Feature y Unit) | Smoke | 2 | Comprobación base del esqueleto Laravel. |
| **Total** | | **219** | **1769 aserciones** |

## 6. Trazabilidad de requisitos funcionales

| RF | Requisito resumido | Pruebas principales | Estado |
|---|---|---|---|
| RF01 | Inicio de sesión con correo/contraseña y rol identificado. | `AuthenticationTest`, `RoleAccessTest`, `SeguridadMatrizTest`, E2E | Cumplido. |
| RF02 | Registro de ticket con servicio, categoría, prioridad, asunto, descripción y evidencia opcional; código, estado, historial y auditoría. | `TicketManagementTest`, `TicketWorkflowValidationTest`, `SeederIntegrityTest`, E2E | Cumplido. Evidencias JPG/JPEG/PNG/PDF/DOCX; TXT no admitido por seguridad. |
| RF03 | Bandeja con búsqueda por código/texto y filtros por servicio, estado y prioridad. | `TicketFiltersTest`, `TicketManagementTest` | Cumplido, con paginación y búsqueda literal de comodines. |
| RF04 | Detalle con datos, evidencias, técnico, seguimiento e historial. | `TicketManagementTest`, `RouteSmokeTest`, `SeguridadMatrizTest` | Cumplido. |
| RF05 | Diagnóstico, solución y comentarios del técnico. | `TicketManagementTest`, `TicketWorkflowValidationTest`, E2E | Cumplido. |
| RF06 | Asignación por Supervisor y flujo Abierto → Asignado → En Proceso → Resuelto → Cerrado con historial. | `TicketManagementTest`, `TicketWorkflowValidationTest`, `TicketPolicyTest`, E2E | Cumplido. El Administrador también puede asignar y cambiar estado; el Solicitante solo cierra un ticket resuelto. |
| RF07 | Dashboard con totales, pendientes/asignados/en proceso, artículos y tickets por servicio. | `DashboardTest` (9), E2E | Cumplido en U3: agrupación de tickets por servicio incorporada en F1.1. |
| RF08 | Consulta y registro de artículos de conocimiento con búsqueda. | `KnowledgeBaseTest`, `KnowledgeRetrieverTest`, `ImportacionDocumentoKbTest`, E2E | Cumplido. Técnico consulta; Supervisor/Admin crean, editan, desactivan e importan manuales PDF/MD. |
| RF09 | Administrador consulta usuarios/roles y registra servicios del catálogo. | `AdminPanelTest`, `AdminUsuariosTest`, `AdminServiciosTest`, `RoleAccessTest`, `SeguridadMatrizTest`, E2E | Cumplido en U3: CRUD de usuarios/roles (F1.2) y de servicios (F1.3). |
| RF10 | Bitácora de acciones relevantes (login, ticket, asignación, decisión RAG, aplicación de sugerencias). | `AuthenticationTest`, `TicketManagementTest`, `AsistenteRagTest`, `RagFlowsTest`, `AuditoriaPanelTest`, `RagApplySuggestionsTest`, E2E | Cumplido en U3: pantalla de auditoría con filtros (F1.4) y auditoría de aplicación de sugerencias (F1.5). |
| RF11 | Recuperación de artículos y decisión Aceptada/Modificada/Descartada por ticket. | `AsistenteRagTest`, `RagFlowsTest`, `KnowledgeRetrieverTest`, `AsistenteRagMetodosTest` | Cumplido, con validación humana obligatoria y decisión persistida. |
| RF12 | Recomendación generada por LLM a partir de artículos recuperados, con fuentes y validación humana. | `GeminiClientTest`, `AsistenteRagTest`, `RagFlowsTest`, `RagApplySuggestionsTest`, `AsistenteRagMetodosTest`, E2E | Cumplido. Pruebas automatizadas con transporte HTTP simulado; llamada real en evidencia F2.1 y experimento F3.5. |

## 7. Trazabilidad de requisitos no funcionales priorizados

| RNF | Verificación | Estado |
|---|---|---|
| RNF01 — Hash de contraseñas | `SeederIntegrityTest`, `AdminPanelTest`, `AdminUsuariosTest` | Cumplido. |
| RNF02 — Consultas preparadas | Eloquent/Query Builder y `whereFullText` con parámetros vinculados; sin concatenar valores de usuario. | Cumplido. |
| RNF03 — Sesión y rol | `AuthenticationTest`, `RoleAccessTest`, `RouteSmokeTest`, `SecurityHardeningTest`, `SeguridadMatrizTest`, E2E | Cumplido. |
| RNF04 — Evidencias seguras | `TicketManagementTest`, `TicketWorkflowValidationTest`, `SecurityHardeningTest` | Cumplido: extensión permitida, nombre saneado, ruta confinada y descarga autorizada. |
| RNF05 — Integridad transaccional | `TicketController::store` registra ticket, historial, evidencias y auditoría en transacción. | Cumplido para BD; archivos físicos en disco local. |
| RNF06 — Trazabilidad | `ticket_historial`, `auditoria` y bitácora RAG verificadas en creación, asignación, estado, comentario, KB, decisión y aplicación de sugerencias. | Cumplido. |
| RNF07 — Trazabilidad IA | `AsistenteRagTest`, `RagFlowsTest`, `ExperimentoRagTest`, `MetricasRagTest`, `ValidadorExperimentoRagService` | Cumplido: modelo, proveedor, fuentes, tokens, tiempo, confianza, prompt ciego y decisión. |
| RNF08 — Usabilidad responsive | E2E Playwright: escritorio 1366×900, móvil 390×844 y accesibilidad básica del login; capturas PNG. | Cumplido en U3 (F3.4). |
| RNF09 — Rendimiento | `rag:metrics` mide latencias (media, mediana, P95, mín/máx), tokens y tasa de error; E2E mide duración. | Parcial: sin prueba de carga formal; k6 fuera de alcance de F3 y no se tocó `AUDITORIA_K6`. |
| RNF10 — Portabilidad | Migraciones Laravel como fuente de verdad; `database/script_sql.sql` regenerado (8 migraciones, 15 tablas) y `database/dump.sql` (esquema + datos semilla); restauración verificada en bases temporales. | Cumplido en F5.3 (`docs/despliegue.md`). |
| RNF11 — Mantenibilidad | Git local rama `u3`, separación MVC, documentación por módulo, suites por responsabilidad, Pint. | Parcial: avance local con commits por fase; sin remoto ni CI por decisión E1 (publicación final a cargo del grupo). |
| RNF12 — Privacidad | Datos sintéticos en seeders, pruebas y dataset; API key solo en `.env`; manifiestos sin clave. | Cumplido para demostración; no ingresar datos personales reales al asistente. |

## 8. Seguridad transversal y E2E

### 8.1 Matriz de seguridad (F3.3)

`SeguridadMatrizTest` verifica en HTTP real sobre el kernel de Laravel:

- **IDOR entre solicitantes:** `docente.demo@demo.test` recibe 403 al intentar ver, editar, actualizar, eliminar, asignar, cambiar estado, comentar, generar/decidir/aplicar RAG o ver evaluación RAG de un ticket de `registro.demo@demo.test`; no hay cambios ni auditoría.
- **IDOR entre técnicos:** `tecnico2` (no asignado) recibe 403 sobre `TKT-2026-0001` y sus evaluaciones RAG; `tecnico1` asignado sí consulta. El técnico asignado comenta y avanza estado, pero no edita campos, asigna ni elimina.
- **Permisos de Solicitante:** en su ticket abierto puede ver/editar/comentar; no puede asignar, cambiar estado ni eliminar. En ticket ajeno todo es 403.
- **Separación administración/operación:** Solicitante, Técnico y Supervisor reciben 403 en `/admin`, usuarios, servicios y auditoría; las acciones de escritura no alteran la BD.
- **Invitados:** redirección a login en dashboard, tickets, RAG, KB, importación y administración.
- **Base de conocimiento:** Solicitante sin acceso; Técnico consulta/descarga artículos activos y no gestiona ni importa; artículos inactivos ocultos para Técnico y visibles para Supervisor/Admin.
- **CSRF real:** con `app['env'] = 'local'` (Laravel 13 omite CSRF en `testing`), un POST cross-site sin token o con token inválido devuelve **HTTP 419** y no persiste; con el token de sesión válido se redirige y persiste el comentario. Los formularios críticos contienen `_token` o meta CSRF.

### 8.2 E2E Playwright Core (F3.4)

- **Comando:** `npm run e2e` → `node e2e/run.mjs`.
- **Aislamiento y determinismo:** base `helpdesk_rag_db_e2e`, servidor Laravel real en puerto libre, navegador del sistema (Chrome/Edge) y stub HTTP local de Gemini mediante `GEMINI_BASE_URL`; una sola llamada al stub.
- **Flujo verificado (17 pasos):** login Solicitante → creación de ticket `TKT-2026-0004` → CSRF sin token (419) y `/admin` como Solicitante (403) → Supervisor asigna técnico/prioridad y genera RAG → aplica sugerencias y registra decisión Aceptada → Técnico avanza a En Proceso y Resuelto → Solicitante cierra → Admin busca y consulta artículo KB, crea servicio `SRV-E2E`, filtra auditoría por `APLICAR_SUGERENCIAS_RAG` y revisa `/rag/evaluaciones` → revisión móvil 390×844 sin desbordamiento horizontal → accesibilidad básica del login → 0 errores JavaScript.
- **Resultado (25/12/2026, re-ejecutado tras corregir la CSP):** `resultado: ok`, duración **90 613 ms**, `stub_gemini_llamadas: 1`, `errores_javascript: []`, `post_sin_csrf_http: 419`, `acceso_admin_solicitante_http: 403`.
- **Evidencias:** `docs/evidencias/e2e/resultados_e2e.json` y capturas `01_dashboard_solicitante.png` a `10_dashboard_movil.png`.

## 9. Validación del experimento y resultados reales

### 9.1 Instrumento de validación (F3.5)

`php artisan rag:validar` (`ValidadorExperimentoRagService`) comprueba:

1. **Dataset versionado:** versión, versión/hash SHA-256 del corpus, número de artículos (18) y casos del manifiesto contra `database/data/evaluacion_rag/*.json`.
2. **Combinaciones esperadas:** `casos_ids × métodos × repeticiones`, sin filas faltantes, duplicadas ni no configuradas.
3. **Integridad por fila:** campos obligatorios, `run_id`, estado `exitosa`/`error`, etiquetas esperadas contra el dataset, artículos relevantes y puntos clave, fuentes dentro de `KB-EVAL-*`, coherencia de `fuentes_detalle`, intentos/historial, tokens/modelos/confianza y reglas por método (`LLM_Sin_Contexto` sin fuentes; `Recuperacion_KB` sin modelo/tokens).
4. **Resumen del manifiesto:** total general y por método, exitosas, errores, fuentes, tiempos, tokens y modelos recalculados desde las filas.
5. **CSV:** encabezado, número de filas y cada columna de `resultados.csv` contra `resultados.json`.
6. **Métricas y denominadores:** recalcula con `MetricasRagService` y compara `metricas.json` (`run_id`, dataset, configuración, definiciones y resumen). Los errores cuentan en el denominador como predicción incorrecta y en la tasa de error. Sin `--estricto`, la falta de `metricas.json` es advertencia; con `--estricto` es error. `--guardar` escribe `validacion.json`.

Suite: `ValidacionExperimentoRagTest` (**7 pruebas / 65 aserciones**), incluyendo filas faltantes/duplicadas, CSV alterado, métricas ausentes o alteradas, etiquetas/fuentes alteradas y filas con error contadas en el denominador.

### 9.2 Incidencia de cuota y corridas reales ejecutadas

- **Intento formal original (`u3-formal-2026-12-20`):** 30 casos × 3 métodos = 90 filas; requería 60 llamadas LLM. La API gratuita de Gemini agotó su cuota diaria por modelo (HTTP 429: `Generate content requests per day limit exceeded on Free Tier`, límite 20) y el modelo principal `gemini-4-hydrogen` respondió HTTP 503 por alta demanda. El intento se interrumpió antes de generar `resultados.json`; no se usó como resultado. La BD `helpdesk_rag_eval_db` se reinició limpia.
- **Corrida A — `u3-formal-reducido-2026-12-21` (contingencia con `gemini-helium`):** 10 casos estratificados (`EVAL-001, EVAL-003, EVAL-007, EVAL-009, EVAL-012, EVAL-015, EVAL-017, EVAL-025, EVAL-028, EVAL-030`) × 3 métodos × 1 repetición = **30 filas**; 20 llamadas LLM previstas, `--intentos=1`, `--espera-ms=0`, `--pausa-ms=3000`. Configuración del proceso: `GEMINI_MODEL=gemini-helium`, `GEMINI_MODEL_FALLBACK=gemini-helium`, `GEMINI_TIMEOUT=45`. Resultado: **16 exitosas / 14 errores**. Los fallos fueron 7 HTTP 503 («This model is currently experiencing high demand»), 6 timeouts de red (cURL 28 a los 45 s) y 1 HTTP 429 de cuota en `EVAL-028` (`Asistente_RAG`). El manifiesto y `validacion.json` confirman coherencia interna (30/30 filas, CSV y métricas recalculadas), pero la alta tasa de error impide usar esta corrida como referencia principal de calidad.
- **Corrida B — `u3-formal-reducido-flashlite-2026-12-21` (contingencia con `gemini-3.5-flash-lite`):** tras verificar con `ia:verificar-modelo` que `gemini-3.5-flash-lite` respondía HTTP 200 (`modelVersion=gemini-3.5-flash-lite`, 36 tokens de entrada / 21 de salida, 8 901 ms; evidencia en `verificacion_flash35lite_2026-12-21.txt`), se ejecutó una segunda corrida con **9 casos** (los mismos de la corrida A salvo `EVAL-028`, omitido para respetar el límite diario de 20 solicitudes del modelo gratuito): 9 × 3 × 1 = **27 filas**, 18 llamadas LLM previstas, `--intentos=1`, `--espera-ms=0`, `--pausa-ms=2500`, `GEMINI_MODEL=gemini-3.5-flash-lite`, `GEMINI_MODEL_FALLBACK=gemini-3.5-flash`, `GEMINI_TIMEOUT=120` (solo variables de entorno del proceso; no se modificó código ni `.env`). Resultado: **24 exitosas / 3 errores** (2 HTTP 503 en `LLM_Sin_Contexto` y 1 timeout cURL 28 a los 120 s). Es la **corrida principal** para el análisis de resultados porque tiene menor pérdida de datos y permite comparar los tres métodos.
- **Intentos interrumpidos:** `u3-formal-reducido-flash-2026-12-21` (con `gemini-3.8-flash`) se detuvo tras 6 filas por latencias y errores 503/timeout; no generó `resultados.json` y no se usa como resultado.
- **Limitación declarada:** el tamaño reducido (9–10 casos) y el uso de modelos de respaldo por cuota hacen que los resultados sean **exploratorios**; no permiten afirmar superioridad estadística generalizable. La ampliación a 30 casos queda sujeta a cuota disponible.

### 9.3 Resultados de las corridas reales

#### Corrida B (principal): `u3-formal-reducido-flashlite-2026-12-21`

Validación: `rag:metrics` y `rag:validar --estricto --guardar` → **6/6 verificaciones OK**, `validacion.json` guardado; 27 filas (9 por método), 24 exitosas, 3 errores, todos computados en el denominador.

| Método | n | Exitosas | Errores | Tasa éxito | Acc. servicio | Acc. categoría | Acc. prioridad | Macro F1 | P@5 | R@5 | MRR | Hit@1 | Hit@5 |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| `Asistente_RAG` | 9 | 9 | 0 | 100,0 % | 100,0 % | 100,0 % | 22,2 % | 100,0 % | 0,267 | 1,000 | 1,000 | 100,0 % | 100,0 % |
| `LLM_Sin_Contexto` | 9 | 6 | 3 | 66,7 % | 66,7 % | 66,7 % | 0,0 % | 72,2 % | — | — | — | — | — |
| `Recuperacion_KB` | 9 | 9 | 0 | 100,0 % | 100,0 % | 100,0 % | 0,0 % | 100,0 % | 0,267 | 1,000 | 1,000 | 100,0 % | 100,0 % |

- **Latencias (ms):** `Asistente_RAG` media 6 614,56 / mediana 7 278 / P95 10 632 (mín 1 958, máx 10 632); `LLM_Sin_Contexto` media 23 991,33 / mediana 8 278 / P95 126 988 (mín 2 060, máx 126 988, por el timeout); `Recuperacion_KB` media 55,44 / mediana 52 / P95 86 (mín 41, máx 86).
- **Tokens:** `Asistente_RAG` 12 723 entrada / 1 989 salida (9 filas, promedio 1 413,67 / 221); `LLM_Sin_Contexto` 3 267 / 1 306 (6 filas exitosas, promedio 544,5 / 217,67); `Recuperacion_KB` 0 / 0 (sin LLM). Confianza promedio declarada: 98,33 (`Asistente_RAG`) y 92,5 (`LLM_Sin_Contexto`); `Recuperacion_KB` sin confianza (no hay LLM).
- **Errores de la corrida B:** EVAL-001 y EVAL-015 en `LLM_Sin_Contexto` (HTTP 503 en modelo principal y respaldo) y EVAL-017 en `LLM_Sin_Contexto` (timeout cURL 28 a los 120 s).
- **Intervalos de confianza (95 %):** proporciones por Wilson; medias y diferencias pareadas por bootstrap percentil (10 000 remuestras, semilla 20261221), calculados con `06_Investigacion/resultados/calcular_intervalos.php`. Ver `intervalos.json` y `tabla_intervalos.md` de la corrida.

| Método | Éxito IC95 | Acc. categoría IC95 | Acc. prioridad IC95 | P@5 IC95 | R@5 IC95 |
|---|---|---|---|---|---|
| `Asistente_RAG` | 70,1–100,0 % | 70,1–100,0 % | 6,3–54,7 % | 0,222–0,333 | 1,000–1,000 |
| `LLM_Sin_Contexto` | 35,4–87,9 % | 35,4–87,9 % | 0,0–29,9 % | — | — |
| `Recuperacion_KB` | 70,1–100,0 % | 70,1–100,0 % | 0,0–29,9 % | 0,222–0,333 | 1,000–1,000 |

- **Comparaciones pareadas por caso (diferencia A − B, IC95 bootstrap):** `Asistente_RAG − LLM_Sin_Contexto` en acierto de categoría/servicio: +0,333 (0,111 a 0,667); en prioridad: +0,222 (0,000 a 0,556). `LLM_Sin_Contexto − Recuperacion_KB` en categoría/servicio: −0,333 (−0,667 a −0,111). `Asistente_RAG − Recuperacion_KB`: 0,000 en categoría/servicio/recuperación; +0,222 en prioridad (0,000 a 0,556).
- **Lectura:** con 9 casos, la recuperación (`Asistente_RAG` y `Recuperacion_KB`) clasificó correctamente servicio y categoría en todos los casos, mientras `LLM_Sin_Contexto` acertó 6 de 9 (incluidos los 3 errores como fallo). La prioridad fue el punto débil de todos los métodos (22,2 % en `Asistente_RAG`, 0 % en los otros); `Recuperacion_KB` no estima prioridad por diseño. La recuperación FULLTEXT encontró todos los artículos relevantes en el top 5 (R@5 = 1,000; MRR = 1,000) aunque con precisión baja P@5 = 0,267 porque devuelve hasta 5 fuentes por caso. La evidencia es **exploratoria** (n = 9, un modelo efectivo, un solo evaluador automático); no prueba superioridad estadística general.

#### Corrida A (incidencia): `u3-formal-reducido-2026-12-21`

Validación: 6/6 verificaciones OK, 30 filas, 16 exitosas / 14 errores.

| Método | n | Exitosas | Errores | Tasa éxito | Acc. servicio | Acc. categoría | Acc. prioridad | Macro F1 | P@5 | R@5 | MRR |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| `Asistente_RAG` | 10 | 1 | 9 | 10,0 % | 10,0 % | 10,0 % | 0,0 % | 11,1 % | 0,260 | 1,000 | 1,000 |
| `LLM_Sin_Contexto` | 10 | 5 | 5 | 50,0 % | 50,0 % | 50,0 % | 0,0 % | 44,4 % | — | — | — |
| `Recuperacion_KB` | 10 | 10 | 0 | 100,0 % | 100,0 % | 100,0 % | 0,0 % | 100,0 % | 0,260 | 1,000 | 1,000 |

- **Latencias (ms):** `Asistente_RAG` media 22 797,9 / mediana 17 387,5 / P95 45 102; `LLM_Sin_Contexto` media 23 804,1 / mediana 28 750,5 / P95 45 360; `Recuperacion_KB` media 69,4 / mediana 68,5 / P95 87.
- **Tokens:** `Asistente_RAG` 1 564 / 284 (solo 1 fila exitosa); `LLM_Sin_Contexto` 3 163 / 1 800 (5 filas); `Recuperacion_KB` 0 / 0. Confianza: 92 y 80,6 respectivamente.
- **Errores:** 7 HTTP 503, 6 timeouts cURL 28 (45 s) y 1 HTTP 429 de cuota. La recuperación previa al LLM se registró en todas las filas, por eso P@5/R@5/MRR son iguales a los de `Recuperacion_KB`, pero la generación falló en 9 de 10 casos de `Asistente_RAG`.
- **Uso:** se conserva como evidencia de la inestabilidad y de la cuota de `gemini-helium` y de la resistencia del sistema (registra errores sin inventar respuestas). No se usa para afirmar calidad de `Asistente_RAG`.

#### Reproducibilidad y evaluación humana

- `rag:evaluacion-humana exportar` generó cuadernillos ciegos: corrida B **24 ítems** (3 no exitosos omitidos) y corrida A **16 ítems** (14 omitidos), con `mapa_metodos.csv` confidencial en `storage/app/private/evaluacion_humana/{run_id}/`. **No hay notas humanas reales**; no se simularon puntajes (GAP-03).
- `rag:reproducibilidad` se ejecutó correctamente para la corrida B (27 ejecuciones, 27 prompts y 27 respuestas desde la BD del experimento, 13 archivos en el manifiesto, sin advertencias). El paquete de la corrida A no se conserva porque la BD se reinició para la corrida B; se eliminó el empaquetado incompleto para no atribuirle datos de otra corrida.

## 10. Casos de prueba representativos

### 10.1 Casos de la línea base U2

| Caso | Entrada / condición | Salida esperada | Suite |
|---|---|---|---|
| CP-01 | Login con credenciales válidas de un usuario activo. | Redirección al dashboard y sesión autenticada. | `AuthenticationTest` |
| CP-02 | Login con contraseña incorrecta o usuario inactivo. | Error de credenciales, sin autenticación. | `AuthenticationTest` |
| CP-03 | Seis intentos fallidos consecutivos. | Bloqueo temporal por límite de intentos. | `AuthenticationTest` |
| CP-04 | Alta de ticket con datos válidos. | Código `TKT-AAAA-NNNN`, estado Abierto, historial y auditoría. | `TicketManagementTest` |
| CP-05 | Alta sin servicio, categoría, prioridad, asunto o descripción. | Errores de validación y ningún ticket creado. | `TicketManagementTest` |
| CP-06 | Categoría que no pertenece al servicio seleccionado. | Error en `id_categoria`. | `TicketManagementTest` |
| CP-07 | Evidencia `.exe`, seis archivos o archivo mayor a 2 MB. | Error de validación y sin ticket/evidencia. | `TicketManagementTest`, `TicketWorkflowValidationTest` |
| CP-08 | Solicitante consulta un ticket ajeno. | HTTP 403. | `TicketManagementTest`, `RouteSmokeTest`, `SeguridadMatrizTest` |
| CP-09 | Búsqueda por código, asunto y comodines `%`/`_`. | Coincidencias literales dentro del alcance del rol. | `TicketFiltersTest`, `SecurityHardeningTest` |
| CP-10 | Filtros por estado, prioridad y servicio; página 2. | Resultados filtrados, paginación y query string preservado. | `TicketFiltersTest` |
| CP-11 | Asignación a usuario sin rol Técnico o técnico inactivo. | Error de validación y ticket sin cambios. | `TicketWorkflowValidationTest` |
| CP-12 | Técnico intenta saltar de Asignado a Resuelto. | HTTP 403; el estado no cambia. | `TicketWorkflowValidationTest`, `TicketPolicyTest` |
| CP-13 | Resolver sin solución aplicada. | Error en `solucion_aplicada`; estado sin cambios. | `TicketManagementTest` |
| CP-14 | Comentario vacío, menor a 3 o mayor a 2000 caracteres. | Errores de validación. | `TicketWorkflowValidationTest` |
| CP-15 | Comentario en ticket cerrado. | HTTP 403, incluso para Administrador. | `TicketWorkflowValidationTest` |
| CP-16 | Supervisor crea/edita/desactiva artículo; Técnico solo consulta. | CRUD autorizado y lectura restringida. | `KnowledgeBaseTest`, `RouteSmokeTest`, `SeguridadMatrizTest` |
| CP-17 | Búsqueda FULLTEXT “correo” o “cola impresion”. | Artículos relevantes y exclusión de no coincidentes. | `KnowledgeBaseTest` |
| CP-18 | Recuperación para ticket de impresoras con competidor en otro servicio. | Primero un artículo del servicio del ticket; luego coincidencias globales. | `KnowledgeRetrieverTest` |
| CP-19 | Artículo desactivado. | Nunca se recupera para RAG. | `KnowledgeRetrieverTest` |
| CP-20 | Sin coincidencias textuales. | Respaldo por categoría y servicio; máximo 5 fuentes. | `KnowledgeRetrieverTest` |
| CP-21 | Generación RAG con Gemini simulado. | Evaluación `exitosa`, fuentes persistidas, tokens/tiempo/confianza y auditoría. | `AsistenteRagTest`, `RagFlowsTest` |
| CP-22 | Gemini sin clave, HTTP 429 o JSON inválido. | Evaluación `error`, sin solución inventada y auditoría de error. | `AsistenteRagTest`, `GeminiClientTest` |
| CP-23 | Decisión Aceptada/Modificada/Descartada. | Decisión persistida, solución final y auditoría `DECISION_RAG`. | `AsistenteRagTest` |
| CP-24 | Evaluación de otro ticket o ticket cerrado. | HTTP 404 o 403 según corresponda; decisión sin cambios. | `RagFlowsTest` |
| CP-25 | Filtros del registro RAG por estado, decisión, ticket, asunto y modelo. | Resultados correctos y comodines literales. | `RagFlowsTest` |
| CP-26 | Cabeceras CSP, HSTS condicional y `Cache-Control`. | Cabeceras presentes; HSTS solo en producción con HTTPS. | `SecurityHardeningTest` |
| CP-27 | Evidencia con ruta `../../.env` o de otro ticket. | HTTP 404 y ningún contenido sensible. | `SecurityHardeningTest` |
| CP-28 | Seeders ejecutados dos veces. | Sin duplicados; usuarios, servicios, artículos y tickets esperados. | `SeederIntegrityTest` |

### 10.2 Casos nuevos de U3

| Caso | Entrada / condición | Salida esperada | Suite |
|---|---|---|---|
| CP-29 | Dashboard como Supervisor/Admin y tickets de varios servicios. | Totales y agrupación por servicio correctos; Solicitante no ve métricas globales. | `DashboardTest` |
| CP-30 | Admin crea usuario con rol, edita sin cambiar contraseña, cambia rol y desactiva. | Datos y hash persistidos; no se exponen contraseñas; acciones auditadas. | `AdminUsuariosTest` |
| CP-31 | Admin crea, edita y desactiva servicio; Supervisor/otro rol intenta hacerlo. | Catálogo actualizado solo por Admin; 403 para no autorizados. | `AdminServiciosTest`, `SeguridadMatrizTest` |
| CP-32 | Admin filtra auditoría por acción `APLICAR_SUGERENCIAS_RAG`. | Solo eventos de esa acción; detalle disponible; no admin 403. | `AuditoriaPanelTest`, E2E |
| CP-33 | Supervisor aplica sugerencias RAG válidas de servicio/categoría/prioridad. | Ticket actualizado de forma consistente y auditoría `APLICAR_SUGERENCIAS_RAG`; sin permiso o datos inválidos no aplica. | `RagApplySuggestionsTest` |
| CP-34 | Solicitante genera `LLM_Sin_Contexto` y `Recuperacion_KB`; auditoría y vista. | `LLM_Sin_Contexto` no recupera fuentes; `Recuperacion_KB` devuelve artículo principal sin LLM; etiqueta de método visible y auditada. | `AsistenteRagMetodosTest` |
| CP-35 | Importar manual PDF/MD y consultar fragmentos por FULLTEXT. | Texto extraído, secciones fragmentadas con códigos únicos, hash y búsqueda; PDF escaneado sin OCR reportado como limitación. | `ImportacionDocumentoKbTest` |
| CP-36 | Gemini principal 404/503/400 modelo inexistente y respaldo 200; error de autenticación. | Uso automático del respaldo solo en los casos permitidos; 401/403 no usa respaldo; se extrae la primera parte de texto visible ignorando `thought`. | `GeminiClientTest` |
| CP-37 | Runner con 2 casos × 3 métodos, reintento tras HTTP 500 y corpus mixto. | JSON/CSV con 6 filas, historial de intentos, prompt ciego, corpus mixto rechazado salvo opción expresa. | `ExperimentoRagTest` |
| CP-38 | Ejecución de métricas con aciertos, errores y recuperación. | Accuracy, macro F1, P@5/R@5/MRR/Hit, latencias, tokens, confianza y tasa de error correctos; `LLM_Sin_Contexto` con recuperación no aplica. | `MetricasRagTest` |
| CP-39 | Validación de resultados con fila faltante/duplicada, CSV o métricas alteradas, etiqueta/fuente inválida y fila con error. | `rag:validar` falla con detalle en alteraciones; una corrida con errores pasa si es coherente y estos cuentan en el denominador. | `ValidacionExperimentoRagTest` |
| CP-40 | E2E completo y CSRF/IDOR real en navegador. | Flujo de 17 pasos sin errores JS; POST sin token 419; Solicitante en `/admin` 403; capturas y reporte JSON. | E2E `npm run e2e` + `SeguridadMatrizTest` |

## 11. IA en las pruebas: simulación de transporte vs validación real

### 11.1 Suite automatizada

- `Http::fake()` devuelve respuestas controladas de `generativelanguage.googleapis.com`.
- `Http::preventStrayRequests()` impide llamadas externas accidentales.
- Se prueba el prompt enviado, la cabecera `x-goog-api-key`, el modelo configurado y el de respaldo, el parseo JSON, la omisión de `thought`, los errores HTTP (incluidos 404/400/503/401/403/429/500), el JSON inválido y la ausencia de clave.
- No se necesita `GEMINI_API_KEY` para ejecutar la suite.
- La aplicación no contiene respuestas RAG prefabricadas ni evaluaciones sembradas; el E2E sustituye únicamente la API externa con un stub HTTP local.

### 11.2 Evidencia real

- **F2.1:** lista de modelos HTTP 200 (54 compatibles con `generateContent`); `gemini-4-hydrogen` respondió HTTP 503 por alta demanda y el respaldo `gemini-helium` respondió 200 con `modelVersion: gemini-helium`. Ver `docs/evidencias/F2_modelo_gemini.md`.
- **F3.5:** el intento de 30 casos agotó la cuota diaria gratuita por modelo (HTTP 429) y se interrumpió; la corrida reducida de 10 casos con `gemini-helium` registró 14 errores (503/timeout/429) y una segunda corrida de 9 casos con `gemini-3.5-flash-lite` obtuvo 24 éxitos y 3 errores (sección 9.3). Ver `docs/evidencias/F3_seguridad_validacion.md`.
- **U2 (histórico):** validación manual con `gemini-3.8-flash` el 20 de noviembre de 2026 (8.014 s; 1009/229 tokens; confianza 95 %; decisión Aceptada auditada). Se conserva como referencia histórica.

## 12. Resultados de ejecución

### 12.1 Línea base histórica U2

- 9 de noviembre de 2026: `143 passed (828 assertions)` en 77.89 s.
- 10 de noviembre de 2026: `143 passed (828 assertions)` en 144.17 s y en 75.82 s (entorno en caliente).
- Suite de seguridad U2: 13 pruebas / 71 aserciones.

### 12.2 U3 al cierre de F3

Ejecución de referencia del 21 de diciembre de 2026 sobre `helpdesk_rag_db_test`:

```text
Tests:    219 passed (1769 assertions)
Duration: 129.53s
```

- Sin fallos, errores ni pruebas omitidas.
- Suite nueva F3.3: `SeguridadMatrizTest` (9 pruebas).
- Suite nueva F3.5: `ValidacionExperimentoRagTest` (7 pruebas / 65 aserciones).
- E2E: `npm run e2e` → `resultado: ok`, 17 pasos, 90 613 ms (25/12/2026, tras corregir la CSP), 0 errores JavaScript.
- Pint aplicado a los archivos nuevos/modificados.
- `AUDITORIA_K6` y `helpers/report.js` no se modificaron; k6 queda fuera del alcance de F3.
- **Cierre (25/12/2026):** `php artisan test` → **219 passed / 1769 assertions**, 0 fallos, 189,24 s; `vendor\bin\pint --test` → `passed`; E2E re-ejecutado (`resultado: ok`, 17 pasos, 90 613 ms). El sitio público `https://u3-helpdeskrag.infinityfree.me/login` se verificó solo en login y dashboard de Administrador (0 errores JavaScript).

### 12.3 Validación del experimento

- Corrida B `u3-formal-reducido-flashlite-2026-12-21`: `rag:metrics` y `rag:validar --estricto --guardar` → **6/6 verificaciones OK**; 27 filas esperadas/observadas (9 casos × 3 métodos × 1 repetición), 24 exitosas y 3 errores; `metricas.json` y `validacion.json` guardados; intervalos de confianza generados (`intervalos.json`, `tabla_intervalos.md`). Paquete de reproducibilidad completo (27/27 prompts y respuestas). Cuadernillo ciego de 24 ítems.
- Corrida A `u3-formal-reducido-2026-12-21`: **6/6 verificaciones OK**; 30 filas (10 × 3 × 1), 16 exitosas y 14 errores; `metricas.json`, `validacion.json` e intervalos guardados. Cuadernillo ciego de 16 ítems. Se conserva como evidencia de la incidencia de `gemini-helium` (503/timeout/429).
- Corridas sin producto (`u3-formal-2026-12-20`, `u3-formal-reducido-flash-2026-12-21`): interrumpidas por cuota/errores; no tienen `resultados.json` y no se usan como resultados.

## 13. Defectos conocidos, brechas y su estado

| ID | Descripción | Estado |
|---|---|---|
| DEF-01 | RF07 sin agrupación agregada de tickets por servicio. | **Resuelto** en F1.1 (`DashboardTest` 9 pruebas). |
| DEF-02 | RF09 sin alta/edición de usuarios ni servicios desde la interfaz. | **Resuelto** en F1.2/F1.3 (`AdminUsuariosTest`, `AdminServiciosTest`). |
| DEF-03 | RF10 sin pantalla de auditoría filtrable. | **Resuelto** en F1.4 (`AuditoriaPanelTest`). |
| DEF-04 | Sugerencias RAG sin acción “Aplicar sugerencias” en el ticket. | **Resuelto** en F1.5 (`RagApplySuggestionsTest`, E2E). |
| DEF-05 | Sin pruebas E2E de navegador. | **Resuelto** en F3.4 (`playwright-core`, `npm run e2e`, 17 pasos). |
| DEF-06 | Sin validación automática de consistencia del experimento. | **Resuelto** en F3.5 (`rag:validar`, `ValidacionExperimentoRagTest`). |
| DEF-07 | Intento formal de 30 casos interrumpido por cuota gratuita de Gemini (HTTP 429) y 503 del modelo principal. | **Mitigado**: dos corridas reducidas reales documentadas (corrida A con `gemini-helium`: 16/30 exitosas; corrida B con `gemini-3.5-flash-lite`: 24/27 exitosas), ambas validadas; ampliación a 30 casos sujeta a cuota. |
| GAP-01 | Sin prueba de carga/estrés formal; k6 fuera de alcance de F3. | **Abierto, aceptado**: no se tocó `AUDITORIA_K6`; RNF09 parcial con latencias del experimento y duración E2E. |
| GAP-02 | Sin porcentaje de cobertura de código (no hay Xdebug/PCOV configurado). | **Abierto** (F3.7 opcional). |
| GAP-03 | Evaluación humana real (relevancia, fidelidad, utilidad) pendiente de evaluadores reales. | **Abierto**: instrumento y pruebas de consolidación listos; no se simulan notas (F2.6). |
| GAP-04 | Dataset solo sintético; no hay casos reales anonimizados suficientes. | **Abierto** con limitación declarada; no usar datos personales reales. |
| GAP-05 | E2E usa stub local de Gemini; la API real no se invoca en la suite. | **Aceptado y documentado**: llamada real evidenciada en F2.1 y experimento reducido F3.5. |
| GAP-06 | El comportamiento FULLTEXT depende de MariaDB/InnoDB; SQLite no es sustituto válido. | **Aceptado**; entorno de pruebas fijado en MariaDB 10.11.16. |
| GAP-07 | Repositorio local sin remoto ni CI (decisión E1). | **Abierto**: la publicación la realiza el grupo al finalizar; no hay push en el avance. |
| GAP-08 | Límite de modelo principal `gemini-4-hydrogen` (503 intermitente), inestabilidad de `gemini-helium` y cuota gratuita de 20 solicitudes/día por modelo. | **Limitación externa**: respaldo configurado y contingencias documentadas; no se inventan resultados. |
| GAP-09 | `script_sql.sql` del Avance U1 desactualizado. | **Resuelto** en F5.3: regenerado desde las 8 migraciones (incluye campos de documento y FULLTEXT) y validado junto con `dump.sql` en bases temporales; ver `docs/despliegue.md`. |
| GAP-10 | La corrida principal tiene n=9 (y la de incidencia n=10) con un solo modelo efectivo por corrida; conclusiones exploratorias. | **Abierto**: declarado en RESULTADOS y artículo; no se afirma superioridad estadística. |

## 14. Evidencias y referencias

| Evidencia | Contenido |
|---|---|
| `docs/evidencias/e2e/resultados_e2e.json` | Reporte E2E: 17 pasos, 419/403 reales, 0 errores JS, 1 llamada al stub, 10 capturas. |
| `docs/evidencias/F3_seguridad_validacion.md` | Resumen F3.3/F3.4/F3.5/F3.6 con resultados. |
| `docs/evidencias/F2_modelo_gemini.md` | Verificación real del modelo y respaldo (F2.1). |
| `docs/evidencias/F2_dataset.md` | Dataset sintético versionado (F2.3). |
| `docs/evidencias/F1_manuales_reales.md` | Importación de manuales reales PDF/MD (F1.7). |
| `docs/asistente_rag.md` | Métodos, runner, métricas, evaluación humana, reproducibilidad, validación y configuración. |
| `docs/evaluacion/rubrica_evaluacion_humana.md` | Rúbrica ciega 1–5 y consolidación. |
| `storage/app/private/experimentos/rag/u3-formal-reducido-flashlite-2026-12-21/` | Artefactos de la corrida principal (9 casos, `gemini-3.5-flash-lite`): `resultados.json`, `resultados.csv`, `metricas.json`, `validacion.json`, `intervalos.json`, `tabla_intervalos.md` (copiados a `06_Investigacion/resultados/` y `Entregas/U3/`; fuera de Git). |
| `storage/app/private/experimentos/rag/u3-formal-reducido-2026-12-21/` | Artefactos de la corrida con incidencia (`gemini-helium`): `resultados.json`, `resultados.csv`, `metricas.json`, `validacion.json`, `intervalos.json`, `tabla_intervalos.md`. |
| `storage/app/private/evaluacion_humana/` | Cuadernillos ciegos (24 ítems corrida B; 16 ítems corrida A), mapas confidenciales y `LEEME.txt` (fuera de Git; los cuadernillos se copian a entregables sin el mapa). |
| `storage/app/private/reproducibilidad/rag/u3-formal-reducido-flashlite-2026-12-21/` | Paquete reproducible de la corrida principal con hashes (fuera de Git). |
