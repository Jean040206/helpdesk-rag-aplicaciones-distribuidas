# Trazabilidad requisito–módulo–prueba — Avance U3

**Proyecto:** HelpDesk RAG  
**Grupo:** 02  
**Curso:** Aplicaciones Distribuidas I — T1  
**Fecha:** 25/12/2026  
**Línea base:** Avance U2 (143 pruebas / 828 aserciones), conservado en `Avance_U2` y respaldado antes de esta actualización en `Respaldos/2026-12-21_pre_F5/trazabilidad_u2.md` (SHA-256 `452B7D19…15A692`).

## 1. Propósito y alcance

Este documento conecta cada requerimiento del proyecto con el módulo que lo implementa, los archivos principales y las pruebas que lo verifican. También declara las brechas reales para que el informe no atribuya al sistema funciones que aún no existen.

La trazabilidad se apoya en:

- código fuente en `Avance_U3/app`, `routes` y `resources/views`;
- migraciones en `database/migrations`;
- pruebas ejecutables en `tests` (resultado vigente: **219 pruebas / 1769 aserciones**);
- evidencia de navegador en `e2e/` y `docs/evidencias/e2e/`;
- documentación por módulo y evidencias en `docs/`.

### Leyenda de estado

| Estado | Significado |
|---|---|
| **Cumplido** | Implementado y verificado con pruebas automatizadas o evidencia reproducible. |
| **Cumplido con ajuste** | Implementado con un cambio de alcance justificado y documentado. |
| **Parcial** | Existe una parte funcional, pero falta un elemento del requisito original. |
| **Pendiente** | No implementado en este avance. |
| **Manual** | Verificado por revisión visual o de configuración, sin prueba automatizada. |

## 2. Actores y permisos implementados

| Acción | Solicitante | Supervisor | Técnico | Administrador |
|---|:---:|:---:|:---:|:---:|
| Iniciar / cerrar sesión | Sí | Sí | Sí | Sí |
| Ver dashboard | Sí (propio) | Sí (global) | Sí (asignados) | Sí (global) |
| Registrar ticket | Sí | Sí | Sí | Sí |
| Editar ticket | Solo propio y Abierto | No | No | Sí, cualquiera |
| Eliminar ticket | No | No | No | Sí |
| Asignar técnico / prioridad | No | Sí | No | Sí |
| Avanzar estado | Cerrar si está Resuelto | Sí | Solo sus asignados y sin saltos | Sí |
| Comentar | Sí, en sus tickets | Sí | Sí, en asignados | Sí |
| Descargar evidencias | Sí, de sus tickets | Sí | Sí, de asignados | Sí |
| Consultar base de conocimiento | No | Sí | Sí | Sí |
| Importar manual PDF/MD | No | Sí | No | Sí |
| Crear / editar / desactivar artículos | No | Sí | No | Sí |
| Generar recomendación RAG | No | Sí | Solo en asignados | Sí |
| Decidir recomendación RAG | No | Sí | Solo en asignados | Sí |
| Aplicar sugerencias RAG al ticket | No | Sí | Sí, en ticket asignado no cerrado | Sí |
| Ver bitácora RAG global | No | Sí | No (solo su detalle) | Sí |
| Administrar usuarios y roles | No | No | No | Sí |
| Administrar servicios (catálogo) | No | No | No | Sí |
| Consultar auditoría filtrable | No | No | No | Sí |

Estas reglas se implementan en `app/Policies/TicketPolicy.php`, `app/Policies/BaseConocimientoPolicy.php`, `app/Policies/EvaluacionRagPolicy.php`, el middleware `role`, el middleware `EnsureUserIsActive` y las validaciones de los controladores. La matriz cruzada se verifica en `SeguridadMatrizTest` (9 pruebas) y en el E2E de navegador.

## 3. Requerimientos funcionales

| ID | Requerimiento (resumen) | Módulo | Implementación principal | Pruebas principales | Estado | Observaciones |
|---|---|---|---|---|---|---|
| **RF01** | Inicio de sesión con correo y contraseña, con rol identificado. | M2 — Autenticación | `AuthController`, `EnsureUserIsActive`, `RoleMiddleware`, `resources/views/auth/login.blade.php` | `AuthenticationTest` (12), `RoleAccessTest` (4), `RouteSmokeTest` (5), `SeguridadMatrizTest` (9), E2E | **Cumplido** | Límite de 5 intentos/60 s, usuario activo, sesión regenerada y auditoría de login. |
| **RF02** | Registro de ticket con servicio, categoría, prioridad, asunto, descripción y evidencia opcional; código, estado Abierto, historial y auditoría. | M3 — Tickets | `TicketController::store`, `TicketRequest`, `Ticket` | `TicketManagementTest` (26), `TicketWorkflowValidationTest` (8), `SeederIntegrityTest` (5), E2E | **Cumplido con ajuste** | Se excluye `TXT` por política de seguridad; se aceptan JPG/JPEG/PNG/PDF/DOCX, máximo 5 archivos de 2 MB. Código `TKT-AAAA-NNNN`, estado inicial Abierto, historial y auditoría dentro de una transacción. |
| **RF03** | Bandeja con búsqueda por código o texto y filtros por servicio, estado y prioridad. | M3 — Tickets | `TicketController::index`, `Ticket::scopeVisiblesPara` | `TicketFiltersTest` (6), `TicketManagementTest`, `SecurityHardeningTest` (13) | **Cumplido** | Búsqueda con comodines escapados, filtros combinables, paginación de 10 y alcance por rol. |
| **RF04** | Detalle con datos, evidencias, técnico, seguimiento e historial. | M3 — Tickets | `TicketController::show`, vistas `tickets/show` y parciales | `TicketManagementTest`, `RouteSmokeTest`, `SeguridadMatrizTest` | **Cumplido** | Incluye evidencias, seguimiento, historial, panel RAG, botón de aplicar sugerencias y acciones según rol. |
| **RF05** | Diagnóstico, solución aplicada y comentarios del técnico. | M3 — Tickets | `TicketController::updateStatus`, `TicketController::comment`, `UpdateTicketStatusRequest`, `TicketCommentRequest` | `TicketManagementTest`, `TicketWorkflowValidationTest`, E2E | **Cumplido** | Resolver exige `solucion_aplicada`; los comentarios quedan en `ticket_seguimiento`. |
| **RF06** | Asignación y flujo Abierto → Asignado → En Proceso → Resuelto → Cerrado con historial. | M3 — Tickets | `TicketController::assign`, `TicketPolicy::updateStatus`, `TicketHistorial` | `TicketManagementTest`, `TicketWorkflowValidationTest`, `Unit/TicketPolicyTest` (7), E2E | **Cumplido** | Supervisor y Administrador asignan; el técnico solo avanza sus tickets; el solicitante solo cierra un resuelto; no se reabre un cerrado. |
| **RF07** | Dashboard con total, pendientes/asignados/en proceso, artículos y tickets por servicio. | M2/M3 — Dashboard | `DashboardController`, `resources/views/dashboard.blade.php` | `DashboardTest` (9), E2E | **Cumplido** | F1.1 incorpora la agrupación agregada de tickets por servicio y el resumen por rol; verificado en escritorio y móvil. |
| **RF08** | Consulta y registro de artículos de conocimiento con búsqueda por texto. | M4 — Base de conocimiento | `BaseConocimientoController`, `BaseConocimientoRequest`, `BaseConocimiento`, `KnowledgeRetriever`, `DocumentoKbController`, `DocumentoManualExtractor` | `KnowledgeBaseTest` (13), `KnowledgeRetrieverTest` (5), `ImportacionDocumentoKbTest` (5), `SeguridadMatrizTest`, E2E | **Cumplido con ajuste** | El Técnico consulta; Supervisor y Administrador crean, editan, desactivan e importan manuales PDF/MD fragmentados por secciones. Búsqueda FULLTEXT sobre 4 columnas. PDF escaneado sin OCR se informa como limitación. |
| **RF09** | El administrador consulta usuarios y roles y registra servicios del catálogo. | M2 — Administración | `AdminController`, `UsuarioController`, `ServicioController`, vistas `admin/*` | `AdminPanelTest` (4), `AdminUsuariosTest` (8), `AdminServiciosTest` (7), `RoleAccessTest`, `SeguridadMatrizTest`, E2E | **Cumplido** | F1.2/F1.3 añaden CRUD de usuarios/roles y de servicios/categorías con activación/desactivación, validaciones y auditoría. |
| **RF10** | Bitácora de auditoría de acciones relevantes. | M2/M3/M4/M5 | `Auditoria::registrar`, `AuditoriaController`, llamadas en controladores y servicios | `AuditoriaPanelTest` (4), `AuthenticationTest`, `TicketManagementTest`, `AsistenteRagTest`, `RagFlowsTest`, `RagApplySuggestionsTest` (7), E2E | **Cumplido** | F1.4 añade pantalla `/admin/auditoria` con filtros por acción, usuario y ticket, detalle y acceso restringido; F1.5 audita `APLICAR_SUGERENCIAS_RAG`. |
| **RF11** | Recuperación de artículos y decisión Aceptada/Modificada/Descartada por ticket. | M5 — RAG | `KnowledgeRetriever`, `AsistenteRagController::decide`, `RagDecisionRequest`, `EvaluacionRagPolicy` | `AsistenteRagTest` (14), `RagFlowsTest` (8), `KnowledgeRetrieverTest`, `AsistenteRagMetodosTest` (5) | **Cumplido** | Máximo 5 fuentes, prioridad por servicio, respaldo por categoría/servicio, decisión persistida con comentario y auditoría. `Recuperacion_KB` permite consultar el artículo principal sin LLM. |
| **RF12** | Recomendación generada por LLM desde artículos recuperados, con fuentes y validación humana. | M5 — RAG | `AsistenteRagService`, `GeminiClient`, `LlmClient`, `EvaluacionRag`, `AsistenteRagFuente` | `GeminiClientTest` (10), `AsistenteRagTest`, `RagFlowsTest`, `AsistenteRagMetodosTest`, `ExperimentoRagTest` (4), `MetricasRagTest` (3), E2E | **Cumplido** | Llamada real a Google Gemini evidenciada en F2.1 y en el experimento (F3.5); la suite automatizada sustituye el transporte HTTP con `Http::fake()` y el E2E con un stub local. Sin clave o con error se registra `estado = error` y no se inventa solución. |

### Resumen RF

| Estado | Cantidad | RF |
|---|---:|---|
| Cumplido | 12 | RF01, RF02*, RF03, RF04, RF05, RF06, RF07, RF08*, RF09, RF10, RF11, RF12 |

\* Cumplidos con ajuste de alcance documentado.

## 4. Requerimientos no funcionales

| ID | Categoría | Requerimiento (resumen) | Implementación / verificación | Pruebas | Estado |
|---|---|---|---|---|---|
| **RNF01** | Seguridad | Contraseñas con hash. | Laravel `Hash`/bcrypt; `password_hash` en `usuarios`; nunca se muestran hashes. | `SeederIntegrityTest`, `AdminPanelTest`, `AdminUsuariosTest` | **Cumplido**. Se usa bcrypt de Laravel en lugar de `password_hash()` de PHP; el algoritmo es equivalente y más integrado. |
| **RNF02** | Seguridad | Consultas preparadas para evitar inyección SQL. | Eloquent y Query Builder con *bindings*; `whereFullText` parametrizado; no se concatena entrada de usuario. | Revisión de código; `SecurityHardeningTest`, `TicketFiltersTest` | **Cumplido**. El equivalente Laravel de PDO preparado son las consultas vinculadas del ORM. |
| **RNF03** | Seguridad | Acceso según sesión activa y rol. | `auth`, `EnsureUserIsActive`, `RoleMiddleware`, políticas, CSRF. | `AuthenticationTest`, `RoleAccessTest`, `RouteSmokeTest`, `SecurityHardeningTest`, `SeguridadMatrizTest`, E2E | **Cumplido**. Incluye IDOR entre solicitantes/técnicos y CSRF real (419). |
| **RNF04** | Seguridad | Evidencias con extensiones permitidas y nombre generado. | `TicketRequest`, `TicketController`, validación de ruta y nombre. | `TicketManagementTest`, `TicketWorkflowValidationTest`, `SecurityHardeningTest` | **Cumplido**. Se añadió validación de *path traversal* y pertenencia al ticket. |
| **RNF05** | Integridad | Ticket, evidencia, historial y auditoría se guardan juntos o no se guardan. | `DB::transaction` en `TicketController::store`. | `TicketManagementTest` | **Cumplido** para registros de base de datos. Los archivos físicos se escriben en disco; si falla la transacción después de escribir, el archivo puede quedar huérfano (brecha menor documentada). |
| **RNF06** | Trazabilidad | Cambios de estado y acciones críticas en historial y auditoría. | `TicketHistorial`, `Auditoria`, eventos en controladores y servicios. | `TicketManagementTest`, `AuthenticationTest`, `AsistenteRagTest`, `RagFlowsTest`, `RagApplySuggestionsTest`, `AuditoriaPanelTest` | **Cumplido**. |
| **RNF07** | Trazabilidad IA | Guardar artículo fuente, método, modelo, tiempo, tokens, confianza y decisión. | `asistente_rag_evaluaciones`, `asistente_rag_fuentes`; `AsistenteRagService`; exportación JSON/CSV y validación. | `AsistenteRagTest`, `RagFlowsTest`, `AsistenteRagMetodosTest`, `ExperimentoRagTest`, `MetricasRagTest`, `ValidacionExperimentoRagTest` (7) | **Cumplido**. Se añaden prompt, respuesta cruda, parámetros, método de IA, historial de intentos y validación de integridad. |
| **RNF08** | Usabilidad | Interfaz responsive con Bootstrap 5; alta de ticket sin capacitación. | Layout Blade, Bootstrap 5, formularios con ayudas y mensajes; E2E Playwright. | E2E `npm run e2e` (17 pasos, escritorio 1366×900, móvil 390×844, accesibilidad básica) | **Cumplido**. Verificado con capturas PNG y 0 errores JavaScript. |
| **RNF09** | Rendimiento | Listas y detalle en menos de 3 s con carga normal. | Índices BTREE/FULLTEXT y paginación; `rag:metrics` mide latencias del experimento. | `MetricasRagTest`, E2E (duración); sin prueba de carga formal | **Parcial**. k6 quedó fuera del alcance de F3 y no se modificó `AUDITORIA_K6`; no hay prueba de concurrencia formal. |
| **RNF10** | Portabilidad | XAMPP local y un script SQL que cree la base desde cero. | Migraciones Laravel, `database/script_sql.sql` consolidado en F5.3, `.env.example`. | Validación de restauración en base temporal (`docs/despliegue.md`) | **Cumplido**. Migraciones como fuente de verdad y dump SQL verificado en F5.3. |
| **RNF11** | Mantenibilidad | Código versionado, reutilizable y con commits. | MVC, políticas, servicios, documentación por módulo, suites por responsabilidad, Pint. | `git log`, revisión de estructura | **Parcial**. Git local en rama `u3` con commits por fase; sin remoto ni CI por decisión E1; publicación a cargo del grupo. |
| **RNF12** | Privacidad | Datos ficticios y sin datos personales enviados a IA. | Seeders y dataset sintéticos, aviso en formularios, clave solo en `.env`, `.env` ignorado, manifiestos sin clave. | `SeederIntegrityTest`, `EvaluacionRagDatasetTest` (4), `PaqueteReproducibilidadRagTest` (2), revisión de `.gitignore` | **Cumplido** para la demostración. La política depende de que los operadores no ingresen datos reales. |

### Resumen RNF

| Estado | Cantidad | RNF |
|---|---:|---|
| Cumplido | 10 | RNF01, RNF02, RNF03, RNF04, RNF05, RNF06, RNF07, RNF08, RNF10, RNF12 |
| Parcial | 2 | RNF09, RNF11 |

## 5. Casos de uso

| ID | Caso de uso | Actor | Implementación | Estado |
|---|---|---|---|---|
| CU01 | Iniciar sesión | Usuario | `AuthController` | Cumplido |
| CU02 | Registrar ticket | Solicitante y roles autenticados | `TicketController::store` | Cumplido |
| CU03 | Consultar bandeja | Usuario | `TicketController::index` | Cumplido |
| CU04 | Ver detalle | Usuario autorizado | `TicketController::show` | Cumplido |
| CU05 | Asignar técnico y actualizar estado | Supervisor, Técnico, Administrador | `assign`, `updateStatus` | Cumplido |
| CU06 | Consultar conocimiento | Técnico, Supervisor, Administrador | `BaseConocimientoController::index/show` | Cumplido |
| CU07 | Evaluar recomendación RAG | Técnico asignado, Supervisor, Administrador | `AsistenteRagController::decide` | Cumplido |
| CU08 | Administrar servicios y usuarios | Administrador | `ServicioController`, `UsuarioController` | Cumplido (F1.2/F1.3) |
| CU09 | Consultar dashboard | Usuario | `DashboardController` | Cumplido (RF07 con agrupación por servicio) |
| CU10 | Generar respuesta sugerida con IA | Técnico, Supervisor, Administrador | `AsistenteRagController::generate` | Cumplido |
| CU11 | Cambiar de cuenta | Usuario | Logout + login | Cumplido |
| CU12 | Adjuntar evidencia | Solicitante y roles autenticados | `TicketController::store` | Cumplido |
| CU13 | Filtrar tickets | Usuario | `TicketController::index` | Cumplido |
| CU14 | Registrar artículo / importar manual | Supervisor, Administrador | `BaseConocimientoController`, `DocumentoKbController`, `DocumentoManualExtractor` | Cumplido |
| CU15 | Revisar auditoría | Administrador | `AuditoriaController` | Cumplido (F1.4) |
| CU16 | Aplicar sugerencias RAG al ticket | Supervisor, Administrador y Técnico asignado (ticket no cerrado) | `AsistenteRagController::apply` | Cumplido (F1.5) |
| CU17 | Comparar métodos de IA y medir el experimento | Investigador / Administrador | `rag:experiment`, `rag:metrics`, `rag:validar`, `rag:evaluacion-humana`, `rag:reproducibilidad` | Cumplido (F2/F3) |

## 6. Suites de prueba y cobertura de requisitos

| Suite | Pruebas | RF/RNF que respalda |
|---|---:|---|
| `AuthenticationTest` | 12 | RF01, RF10, RNF01, RNF03 |
| `RoleAccessTest` | 4 | RF01, RF09, RF10, RNF03 |
| `TicketManagementTest` | 26 | RF02–RF06, RF10, RNF04–RNF06 |
| `TicketFiltersTest` | 6 | RF03, RNF02 |
| `TicketWorkflowValidationTest` | 8 | RF02, RF05, RF06, RNF04 |
| `DashboardTest` | 9 | RF07, RNF03 |
| `AdminPanelTest` | 4 | RF09, RNF01 |
| `AdminUsuariosTest` | 8 | RF09, RF10, RNF01 |
| `AdminServiciosTest` | 7 | RF09, RF10 |
| `AuditoriaPanelTest` | 4 | RF10, RNF03 |
| `KnowledgeBaseTest` | 13 | RF08, RNF02, RNF06 |
| `KnowledgeRetrieverTest` | 5 | RF08, RF11, RF12 |
| `ImportacionDocumentoKbTest` | 5 | RF08 |
| `AsistenteRagTest` | 14 | RF10–RF12, RNF07 |
| `AsistenteRagMetodosTest` | 5 | RF10–RF12, RNF07 |
| `RagFlowsTest` | 8 | RF11, RF12, RNF06, RNF07 |
| `RagApplySuggestionsTest` | 7 | RF04, RF10, RF11 |
| `GeminiClientTest` | 10 | RF12, RNF07, RNF12 |
| `EvaluacionRagDatasetTest` | 4 | RNF07, RNF12 |
| `ExperimentoRagTest` | 4 | RF12, RNF07 |
| `MetricasRagTest` | 3 | RF12, RNF07, RNF09 |
| `EvaluacionHumanaRagTest` | 3 | RF11, RNF07 |
| `PaqueteReproducibilidadRagTest` | 2 | RNF07, RNF12 |
| `ValidacionExperimentoRagTest` | 7 | RF12, RNF07 |
| `SecurityHardeningTest` | 13 | RNF01–RNF04, RNF12 |
| `SeguridadMatrizTest` | 9 | RF01–RF12, RNF03, RNF04 |
| `SeederIntegrityTest` | 5 | RF02, RF09, RNF01, RNF12 |
| `RouteSmokeTest` | 5 | RF01–RF04, RF08, RF09, RNF03 |
| `Unit/TicketPolicyTest` | 7 | RF05, RF06, RF11, RF12 |
| `ExampleTest` (Feature y Unit) | 2 | Humo del esqueleto |
| **Total** | **219** | **1769 aserciones** |

Además se ejecuta el E2E de navegador (`npm run e2e`, 17 pasos, 90 613 ms, 0 errores JavaScript; re-ejecutado el 25/12/2026 tras corregir la CSP) con `helpdesk_rag_db_e2e`, stub HTTP local de Gemini y capturas en `docs/evidencias/e2e/`. El sitio público `https://u3-helpdeskrag.infinityfree.me/login` se verificó el 25/12/2026 solo en login y dashboard de Administrador (0 errores JavaScript); cuentas por rol en `PRODUCTO/IMPORTANTE.txt` (privado).

La estrategia, los casos representativos y los resultados completos están en [`pruebas.md`](pruebas.md).

## 7. Cambios de alcance justificados

| Cambio | Requisito original | Decisión | Justificación |
|---|---|---|---|
| Tipos de evidencia | RF02 incluía `TXT`. | Se aceptan JPG, JPEG, PNG, PDF y DOCX. | `TXT` no aporta evidencia visual y amplía la superficie de archivos no verificables; se prioriza la seguridad. |
| Gestión de la KB | RF08 mencionaba al Técnico como editor. | El Técnico consulta; Supervisor y Administrador gestionan e importan. | Separa la operación diaria del gobierno del conocimiento y reduce cambios no controlados en las fuentes del RAG. |
| Asignación | RF06 atribuía la asignación al Supervisor. | Supervisor y Administrador pueden asignar. | Continuidad operativa cuando el Supervisor no está disponible; queda auditado. |
| Métodos de IA | RF12 pedía recomendación desde artículos recuperados. | Se añaden métodos comparativos `LLM_Sin_Contexto` y `Recuperacion_KB` solo para evaluación; la operación usa `Asistente_RAG`. | Permite medir el aporte de la recuperación sin sustituir el flujo con validación humana. |
| Experimentación | Decisión A1 sin API de pago. | Cuota gratuita con fallback configurado y contingencia de subconjunto reducido. | La cuota gratuita (20 solicitudes/día por modelo) impide 60 llamadas en un día; se documenta el alcance exploratorio y no se inventan resultados. |
| Evaluación humana | Rúbrica de calidad. | Cuadernillo ciego y consolidación automática; sin notas simuladas. | Solo se reportan evaluaciones de evaluadores reales; la ausencia se declara como brecha. |
| Repositorio | Git local por decisión E1. | Rama `u3` local, sin remoto ni CI. | La publicación la realiza el grupo al finalizar; no se hizo push. |

## 8. Brechas declaradas

1. **RNF09:** no se ejecutó prueba de carga formal ni concurrencia; k6 quedó fuera del alcance de F3 y `AUDITORIA_K6` se conservó intacto. El experimento mide latencias de Gemini y el E2E mide duración, pero no sustituyen una prueba de carga.
2. **RNF11:** el repositorio es local; no se publicó en GitHub ni se configuró integración continua (decisión E1).
3. **Cobertura de código:** no se generó porcentaje porque el entorno no tiene Xdebug/PCOV; F3.7 era opcional.
4. **Cuota y disponibilidad de Gemini:** `gemini-4-hydrogen` presentó HTTP 503; `gemini-helium` registró 14 errores en 30 filas (503/timeout/429); la cuota gratuita (20 solicitudes/día por modelo) obligó a reducir el experimento. La corrida principal se ejecutó con `gemini-3.5-flash-lite` (24/27 exitosas, n = 9 casos). Los resultados son exploratorios y no permiten afirmar superioridad estadística; ver `docs/pruebas.md`, `docs/evidencias/F3_seguridad_validacion.md` y `06_Investigacion/articulo.md`.
5. **Evaluación humana:** el instrumento está probado, pero las notas de relevancia, fidelidad y utilidad deben provenir de evaluadores reales; no se simularon.
6. **E2E y API real:** el E2E usa un stub HTTP local de Gemini para ser determinista y no consumir cuota; las llamadas reales se evidencian aparte en F2.1 y el experimento F3.5.
7. **Gemini real:** la suite automatizada no llama a Google; la evidencia real está en `docs/evidencias/F2_modelo_gemini.md`, `F3_seguridad_validacion.md` y el paquete de reproducibilidad.

## 9. Conclusión de trazabilidad

De los 12 requerimientos funcionales, **12 están cumplidos** (RF02 y RF08 con ajuste de alcance documentado). Los pendientes de U2 (RF07, RF09 y la consulta de auditoría de RF10) quedaron resueltos en F1 y verificados en la suite y en el E2E.

De los 12 requerimientos no funcionales, **10 están cumplidos** y **2 son parciales** (RNF09 por ausencia de prueba de carga formal y RNF11 por repositorio local sin remoto ni CI). Las brechas restantes están declaradas y ninguna se presenta como funcionalidad terminada.

El núcleo de U3 —funcionalidades administrativas y de ticket completas, RAG con métodos comparativos y registro persistente, dataset sintético versionado, experimento reproducible, métricas, validación automática, evaluación humana ciega, E2E de navegador y documentación de seguridad— está implementado y verificado con la evidencia disponible.
