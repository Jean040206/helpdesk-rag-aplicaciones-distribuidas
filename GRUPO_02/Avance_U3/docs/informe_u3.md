# HelpDesk RAG — Tercer Avance (U3)

**Universidad Nacional del Santa**
**Facultad de Ingeniería**
**Escuela Profesional de Sistemas e Informática**

**Curso:** Aplicaciones Distribuidas I — T1
**Docente:** Johan Max Alexander López Heredia
**Grupo:** 02
**Integrantes:**
- Flores Vásquez Walter Jeanpierre — 0202414015
- Prado Rímac Dastin Joel — 0202414039
- Chávez Huingo Luis Angel — 0202414011
- Salinas Pinedo Carlos Yampier — 0202414047
- Olortigue Gil Sander Sleyther — 0202414032

**Nuevo Chimbote — 2026**

---

## Resumen ejecutivo

HelpDesk RAG llega al Avance U3 como una aplicación web Laravel 13.40.0 para la gestión de tickets de soporte TI, con autenticación por roles, ciclo de vida completo de tickets, base de conocimiento con búsqueda FULLTEXT e importación de manuales PDF/Markdown, y un asistente de generación aumentada por recuperación (RAG) conectado a Google Gemini. Sobre la base funcional del Avance U2, U3 cerró las brechas funcionales pendientes y convirtió la integración de IA en un componente medible, validable y reproducible.

Las funcionalidades incorporadas son: agrupación de tickets por servicio en el dashboard (RF07), administración de usuarios/roles y de servicios del catálogo, pantalla de auditoría filtrable con detalle, aplicación validada de sugerencias RAG al ticket con registro `APLICAR_SUGERENCIAS_RAG`, e importación de manuales PDF/MD fragmentados por secciones con trazabilidad documental. En el plano experimental se añadieron tres métodos de IA (`Asistente_RAG`, `LLM_Sin_Contexto` y `Recuperacion_KB`), un dataset sintético en español versionado con hashes SHA-256 (18 artículos y 30 casos), un ejecutor de experimentos con exportación JSON/CSV, métricas automáticas, un validador de integridad, evaluación humana ciega y un paquete de reproducibilidad sin secretos.

La suite automatizada cerró con **219 pruebas y 1769 aserciones** (0 fallos), y el E2E de navegador con Playwright Core superó **17 pasos** (90 613 ms tras corregir la CSP) con 0 errores JavaScript, CSRF real (HTTP 419) y control de acceso a `/admin` (HTTP 403). La matriz de seguridad cubre IDOR entre solicitantes y técnicos, permisos de la base de conocimiento, redirecciones y CSRF. El cierre corrigió la brecha CSP moviendo los scripts de importación a `public/assets/js/kb-importar.js` y verificó el sitio público **`https://u3-helpdeskrag.infinityfree.me/login`** con navegador real (login y dashboard de Administrador, 0 errores JavaScript); las cuentas de evaluación por rol quedan en el documento privado `IMPORTANTE.txt`, fuera de la entrega.

El experimento real estuvo condicionado por la cuota gratuita de Gemini (20 solicitudes diarias por modelo) y la inestabilidad de los modelos (HTTP 503, timeouts y HTTP 429). El intento de 30 casos se interrumpió; se ejecutaron dos corridas reducidas: una **corrida de incidencia** con `gemini-helium` (30 filas: 16 exitosas, 14 errores) y una **corrida principal** con `gemini-3.5-flash-lite` (27 filas: 24 exitosas, 3 errores), validada con 6/6 verificaciones. En la corrida principal, `Asistente_RAG` y `Recuperacion_KB` clasificaron correctamente servicio y categoría en 9/9 casos (100,0 %; IC95 70,1–100,0 %) y recuperaron todos los artículos relevantes en el top 5 (R@5 = 1,000; MRR = 1,000; P@5 = 0,267), mientras `LLM_Sin_Contexto` obtuvo 66,7 % porque 3 de sus 9 llamadas fallaron; en sus 6 respuestas válidas acertó 6/6. La accuracy de prioridad fue 22,2 % en `Asistente_RAG` y 0 % en los demás. La evidencia es **exploratoria** (n = 9, un modelo efectivo) y no permite afirmar superioridad estadística del RAG. No hubo notas de evaluadores humanos reales: el cuadernillo ciego de 24 ítems queda listo para su aplicación y no se simularon calificaciones.

La base de datos se consolidó en **14 tablas de negocio más `migrations`** (8 migraciones), con `database/script_sql.sql` regenerado y `database/dump.sql` (esquema + datos semilla) restaurado y validado en bases temporales. No se tocó `GRUPO_02/HelpDesRAG/htdocs/` ni `HelpDesRAG.zip`; el repositorio es local (rama `u3`, sin remoto ni CI, decisión E1) y k6 quedó fuera de alcance.

**Nota de cumplimiento:** por indicación del docente, **Turnitin no es requerido en esta entrega** y el punto correspondiente de la rúbrica (1/20) se otorga a favor del grupo; no se adjunta comprobante ni se simula porcentaje de similitud. La aplicación es web MVC y **no expone API REST**, por lo que ese punto de la rúbrica no aplica; se documenta su ausencia como decisión de alcance.

**Palabras clave:** Laravel, RAG, Google Gemini, tickets, base de conocimiento, seguridad, pruebas automatizadas, reproducibilidad.

---

## 1. Identificación del proyecto

### 1.1 Nombre del proyecto

**HelpDesk RAG: Plataforma web para gestión inteligente de tickets y soporte TI.**

### 1.2 Contexto

Las áreas de soporte de la Universidad Nacional del Santa atienden incidencias recurrentes: accesos al sistema académico, correo institucional, conectividad, equipos informáticos, software con licencia e impresoras. El Avance U1 documentó que el registro y la atención dependían de canales dispersos y conocimiento informal; el Avance U2 construyó la aplicación web Laravel con tickets, base de conocimiento e integración real con Gemini. El Avance U3 se ejecuta como cierre del producto: completa los módulos funcionales y metodológicos pendientes, incorpora controles de seguridad y pruebas de navegador, y ejecuta el experimento comparativo real con las restricciones de cuota disponibles.

### 1.3 Descripción de la solución

HelpDesk RAG es una aplicación web con cuatro roles:

- **Solicitante:** registra incidencias, adjunta evidencias, consulta sus tickets, comenta y cierra un ticket resuelto.
- **Supervisor:** revisa la bandeja global, asigna técnicos y prioridades, gestiona la base de conocimiento y manuales, genera y decide recomendaciones RAG y puede aplicar sugerencias.
- **Técnico:** atiende los tickets asignados, registra diagnóstico y solución, comenta, consulta la base de conocimiento, usa el asistente RAG en sus tickets y puede aplicar sugerencias en tickets no cerrados.
- **Administrador:** administra usuarios/roles y servicios del catálogo, consulta la auditoría, opera tickets y RAG, y accede a las métricas globales.

El asistente recupera artículos activos mediante FULLTEXT, construye un prompt con el ticket y las fuentes, llama a Google Gemini y persiste la recomendación completa. La aplicación de sugerencias es una acción explícita y validada que actualiza el ticket y se audita; la IA no modifica el ticket por sí sola. Cada evaluación registra método, proveedor, modelo, prompt, respuesta cruda y estructurada, fuentes, tokens, latencia, confianza, estado y decisión humana.

### 1.4 Usuarios objetivo

| Usuario | Necesidad principal |
|---|---|
| Personal docente y administrativo | Reportar incidencias y seguir su atención sin depender de correos o llamadas. |
| Técnicos de soporte | Atender incidentes con una solución recomendada, fuentes verificables y registro de la decisión. |
| Supervisor de TI | Asignar carga, supervisar el avance, gobernar el conocimiento y revisar la calidad de las recomendaciones. |
| Administrador del sistema | Gestionar usuarios, roles, servicios y auditoría. |
| Investigador / evaluador | Ejecutar y validar el experimento comparativo y evaluar la calidad de las respuestas. |

### 1.5 Cambios respecto al Avance U2

| Aspecto | Avance U2 (línea base) | Avance U3 |
|---|---|---|
| Funcionalidades | 12 RF implementados salvo brechas; panel admin de solo consulta; sin pantalla de auditoría; dashboard sin agrupación por servicio | RF07 con tickets por servicio; CRUD de usuarios/roles y servicios; auditoría filtrable; aplicar sugerencias RAG; importación de manuales PDF/MD |
| Modelo de IA | Un método operativo `Asistente_RAG` con Gemini | Tres métodos comparativos: `Asistente_RAG`, `LLM_Sin_Contexto`, `Recuperacion_KB`; prompt ciego en el experimento |
| Metodología | Validación manual preliminar con 1 caso exitoso | Dataset sintético (18 artículos, 30 casos), runner JSON/CSV, métricas, validación, evaluación humana ciega y reproducibilidad |
| Pruebas | 143 pruebas / 828 aserciones | **219 pruebas / 1769 aserciones** + E2E Playwright de 17 pasos (90 613 ms) |
| Seguridad | Suite de endurecimiento | Matriz de seguridad (IDOR, permisos KB, CSRF real 419, `/admin` 403) + E2E + CSP corregida (JS de importación en archivo externo) |
| Base de datos | 14 tablas, script SQL preliminar | 14 tablas + `migrations` (8 migraciones), `script_sql.sql` regenerado y `dump.sql` restaurado/validado |
| Documentación | Docs por módulo e informe U2 | Arquitectura, ERD, seguridad, base de datos, despliegue, manual técnico, manual de usuario, trazabilidad, pruebas, artículo e informe U3 |
| IA real | 2 evaluaciones registradas (1 error HTTP 404 y 1 recomendación exitosa con `gemini-3.8-flash`) | 57 filas ejecutadas en dos corridas (24+16 exitosas) con evidencia de errores 503/429/timeout, sin inventar resultados |
| Despliegue | Solo local | Local verificado + sitio público `https://u3-helpdeskrag.infinityfree.me/login` verificado en login y dashboard de Administrador (25/12/2026); sin flujos de escritura probados en producción |

---

## 2. Planteamiento del problema y objetivos

### 2.1 Problema

Además de la dispersión de las solicitudes, el soporte TI carece de evidencia cuantitativa sobre si la recuperación de conocimiento en un asistente RAG mejora realmente la clasificación y la fundamentación de las recomendaciones frente a un modelo de lenguaje sin contexto, y a qué costo de latencia, tokens y dependencia del proveedor. La ausencia de métricas, datos de evaluación y validación reproducible impide sostener afirmaciones de calidad y dificulta la mejora continua del asistente.

### 2.2 Pregunta de investigación

¿En qué medida un asistente RAG mejora la clasificación y la recuperación de conocimiento frente a un LLM sin contexto en tickets de soporte TI, y a qué costo de latencia, tokens y dependencia del proveedor?

### 2.3 Hipótesis de trabajo

El asistente con recuperación obtendrá mayor accuracy de servicio y categoría y mayor fundamentación que un LLM sin contexto, con mayor latencia que la recuperación directa sin LLM. La hipótesis se evalúa de forma exploratoria por las restricciones de cuota del proveedor.

### 2.4 Objetivos específicos de U3

1. Completar los módulos pendientes (dashboard por servicio, administración de usuarios y servicios, auditoría, aplicación de sugerencias, importación de manuales).
2. Implementar métodos comparativos de IA y recuperación, prompt ciego y persistencia experimental.
3. Construir un dataset sintético versionado y reproducible con hashes y licencia abierta.
4. Ejecutar el experimento comparativo real y documentar incidencias de cuota sin inventar resultados.
5. Proveer métricas automáticas, validación de integridad, evaluación humana ciega y paquete de reproducibilidad.
6. Fortalecer la seguridad con pruebas de IDOR, permisos de base de conocimiento y CSRF real.
7. Verificar el sistema con E2E de navegador y la suite completa de pruebas.
8. Generar documentación técnica, informe, artículo de investigación, dump SQL y paquete de entrega limpia.

---

## 3. Requerimientos y alcance

### 3.1 Requerimientos funcionales

| RF | Resumen | Estado U3 |
|---|---|---|
| RF01 | Inicio de sesión con correo/contraseña y rol identificado | Cumplido |
| RF02 | Registro de ticket con servicio, categoría, prioridad, asunto, descripción y evidencia opcional | Cumplido con ajuste (TXT excluido por seguridad) |
| RF03 | Bandeja con búsqueda y filtros | Cumplido |
| RF04 | Detalle con evidencias, técnico, seguimiento e historial | Cumplido |
| RF05 | Diagnóstico, solución y comentarios del técnico | Cumplido |
| RF06 | Asignación y flujo de estados con historial | Cumplido |
| RF07 | Dashboard con métricas y tickets por servicio | Cumplido en U3 |
| RF08 | Consulta y registro de artículos; manuales PDF/MD | Cumplido con ajuste (Técnico consulta; Supervisor/Admin gestionan) |
| RF09 | Administración de usuarios/roles y servicios del catálogo | Cumplido en U3 |
| RF10 | Bitácora de auditoría | Cumplido en U3 (pantalla filtrable) |
| RF11 | Recuperación de artículos y decisión humana | Cumplido |
| RF12 | Recomendación LLM con fuentes y validación humana | Cumplido |

**Resultado:** 12 de 12 RF cumplidos; RF02 y RF08 con ajuste de alcance documentado.

### 3.2 Requerimientos no funcionales

| RNF | Requisito | Estado U3 |
|---|---|---|
| RNF01 | Contraseñas con hash | Cumplido (bcrypt de Laravel) |
| RNF02 | Consultas preparadas | Cumplido (Eloquent/Query Builder y FULLTEXT parametrizado) |
| RNF03 | Acceso según sesión y rol | Cumplido (matriz de seguridad y E2E) |
| RNF04 | Evidencias con extensión permitida y nombre generado | Cumplido |
| RNF05 | Integridad transaccional de ticket, evidencia, historial y auditoría | Cumplido en BD; archivos físicos con limitación documentada |
| RNF06 | Historial y auditoría de acciones críticas | Cumplido |
| RNF07 | Trazabilidad de IA | Cumplido (método, modelo, fuentes, tokens, latencia, confianza, decisión) |
| RNF08 | Interfaz responsive y usable | Cumplido (E2E escritorio 1366×900, móvil 390×844, 0 errores JS) |
| RNF09 | Rendimiento (< 3 s en carga normal) | **Parcial:** sin prueba de carga formal; k6 fuera de alcance |
| RNF10 | Portabilidad y script SQL desde cero | Cumplido (script y dump validados en bases temporales) |
| RNF11 | Código versionado, reutilizable y con commits | **Parcial:** Git local en rama `u3`, sin remoto ni CI (decisión E1) |
| RNF12 | Privacidad y datos sintéticos | Cumplido para la demostración |

**Resultado:** 10 RNF cumplidos y 2 parciales (RNF09, RNF11), declarados en [`trazabilidad.md`](trazabilidad.md).

### 3.3 Alcance y exclusiones

**Incluido en U3:** todos los módulos web, la ingesta de manuales PDF/MD, el experimento RAG, las pruebas automatizadas, el E2E, la documentación, los entregables y el sitio público verificado en login y dashboard de Administrador.

**Excluido:** k6 (no se ejecutó ni modificó `AUDITORIA_K6`), API de pago de Gemini (decisión A1), **API REST** (la aplicación es un monolito MVC con rutas web; no se expone ni se documenta una API REST porque no aplica al alcance), publicación del repositorio en remoto/CI (decisión E1) y flujos de escritura o verificación de todos los roles en el sitio público. No se modificaron `HelpDesRAG/htdocs/` ni `HelpDesRAG.zip`, que siguen protegidos como copias históricas. **Turnitin:** exceptuado por el docente; el punto de rúbrica queda a favor y no se adjunta comprobante.

---

## 4. Arquitectura y tecnología

### 4.1 Tecnologías

| Componente | Versión / uso |
|---|---|
| PHP | 8.5.12 (requisito `^8.3`) |
| Laravel | 13.40.0 |
| Base de datos | MariaDB 10.11.16 (XAMPP), InnoDB, `utf8mb4_unicode_ci` |
| Frontend | Blade + Bootstrap 5 + Bootstrap Icons (CDN) + `public/assets/js/app.js`; sin build Vite |
| IA | Google Gemini REST API; modelos configurables por `.env`; `gemini-4-hydrogen` con respaldo `gemini-helium` por defecto |
| Pruebas | PHPUnit 12.5.x, Laravel Pint, Playwright Core (Chrome/Edge del sistema) |
| Herramientas | Composer 2.11.1, Node 22.23.4 / npm 10.9.9 |
| Automatización documental | `python-docx` + Pillow para DOCX/figuras; PDF con `markdown` + HTML + Chromium (Playwright) mediante `docs/md_a_pdf_u3.py` |

### 4.2 Organización MVC y capas

La aplicación es un monolito MVC con capa de servicios y políticas:

- **Controladores:** `AuthController`, `DashboardController`, `TicketController`, `BaseConocimientoController`, `DocumentoKbController`, `AsistenteRagController`, `UsuarioController`, `ServicioController`, `AuditoriaController`, `AdminController`.
- **Servicios RAG:** `KnowledgeRetriever` (recuperación FULLTEXT), `AsistenteRagService` (orquesta los tres métodos), `App\Services\Llm\GeminiClient` (cliente HTTP con fallback y extracción de texto visible).
- **Servicios de evaluación:** `DatasetEvaluacionRag`, `ExperimentoRagService`, `MetricasRagService`, `ValidadorExperimentoRagService`, `EvaluacionHumanaRagService`.
- **Servicios de conocimiento:** `DocumentoManualExtractor` (extracción y fragmentación PDF/MD).
- **Políticas:** `TicketPolicy`, `BaseConocimientoPolicy`, `EvaluacionRagPolicy`; middleware `role`, `EnsureUserIsActive` y cabeceras de seguridad.
- **Comandos CLI:** `ia:verificar-modelo`, `rag:experiment`, `rag:metrics`, `rag:validar`, `rag:evaluacion-humana`, `rag:reproducibilidad`.

El detalle de clases, rutas y diagramas está en [`arquitectura.md`](arquitectura.md).

### 4.3 Flujo de una recomendación RAG

1. El Técnico asignado, Supervisor o Administrador abre el ticket (no cerrado) y solicita la recomendación; el límite es 6 solicitudes por minuto.
2. `TicketPolicy::generateRag` autoriza; el controlador invoca `AsistenteRagService::generar`.
3. `KnowledgeRetriever` busca hasta 5 artículos activos con FULLTEXT priorizando el servicio del ticket, luego global y finalmente respaldo por categoría/servicio.
4. Se construye el prompt con instrucciones de sistema, ticket, artículos y catálogo; en modo experimental ciego se omiten la clasificación actual del ticket.
5. `GeminiClient` llama a `generateContent`; si el modelo principal responde 404, 400 por modelo inexistente o 503, intenta una vez el modelo de respaldo. No hay respaldo ante 429, autenticación o timeout.
6. La respuesta JSON se valida (servicio, categoría, prioridad, causa, solución, confianza); se guarda la evaluación y una fila por fuente en `asistente_rag_fuentes` dentro de una transacción.
7. El técnico decide Aceptada, Modificada o Descartada; Supervisor/Administrador (o el Técnico asignado en ticket no cerrado) puede aplicar las sugerencias de clasificación con `POST .../aplicar`, validando catálogo activo y auditoría.

### 4.4 Configuración de IA

Variables en `.env` local (nunca versionado), documentadas en `.env.example`:

- `GEMINI_API_KEY` (vacía en `.env.example`; obligatoria para llamadas reales).
- `GEMINI_MODEL` (`gemini-4-hydrogen` por defecto), `GEMINI_MODEL_FALLBACK` (`gemini-helium` por defecto).
- `GEMINI_TIMEOUT` (45 s por defecto), `GEMINI_TEMPERATURE` (0.2), `GEMINI_MAX_OUTPUT_TOKENS` (2048) y `GEMINI_BASE_URL` (usada por el E2E para un stub local).

Los modelos se pueden sobrescribir con variables de entorno del proceso sin editar código ni `.env`; así se ejecutaron las corridas con `gemini-3.5-flash-lite` y `gemini-helium`.

---

## 5. Base de datos

### 5.1 Modelo

El esquema consta de **14 tablas de negocio** más la tabla de infraestructura `migrations`:

`roles`, `usuarios`, `servicios`, `categorias`, `prioridades`, `estados`, `tickets`, `ticket_evidencias`, `ticket_seguimiento`, `ticket_historial`, `base_conocimiento`, `asistente_rag_evaluaciones`, `asistente_rag_fuentes`, `auditoria`.

El diccionario completo, relaciones, índices BTREE, índice FULLTEXT `idx_kb_busqueda_rag` sobre `titulo`, `sintomas_problema`, `pasos_solucion` y `palabras_clave`, y reglas de normalización están en [`erd.md`](erd.md).

### 5.2 Migraciones

| # | Migración | Contenido |
|---:|---|---|
| 1 | `2026_11_09_000001_create_catalogos_tables.php` | Catálogos: roles, servicios, categorías, prioridades, estados |
| 2 | `2026_11_09_000002_create_usuarios_table.php` | Usuarios |
| 3 | `2026_11_09_000003_create_tickets_table.php` | Tickets |
| 4 | `2026_11_09_000004_create_ticket_related_tables.php` | Evidencias, seguimiento, historial |
| 5 | `2026_11_09_000005_create_base_conocimiento_table.php` | Base de conocimiento con FULLTEXT |
| 6 | `2026_11_09_000006_create_asistente_rag_tables.php` | Evaluaciones y fuentes RAG |
| 7 | `2026_11_09_000007_create_auditoria_table.php` | Auditoría |
| 8 | `2026_12_20_000008_add_documento_fields_to_base_conocimiento_table.php` | `archivo_original`, `archivo_ruta`, `archivo_hash`, `archivo_mime` |

### 5.3 Datos semilla y campos de U3

Tras `php artisan migrate:fresh --seed` se obtienen 4 roles, 6 servicios, 6 categorías, 4 prioridades, 5 estados, 6 usuarios, 4 artículos demo, 3 tickets demo y 0 evaluaciones RAG. Las contraseñas de demostración están hasheadas con bcrypt.

Los cambios de U3 son de uso de campos existentes y de la migración 8: `base_conocimiento` guarda metadatos del manual importado y el archivo original en almacenamiento privado; `asistente_rag_evaluaciones` usa `metodo_ia`, `parametros`, `prompt_enviado`, `respuesta_cruda`, `respuesta_estructurada`, tokens, latencia, confianza, estado y campos de decisión; `auditoria` registra acciones nuevas como `APLICAR_SUGERENCIAS_RAG`, `IMPORTAR_DOCUMENTO_KB` y las acciones administrativas.

### 5.4 Scripts SQL y validación

- `database/script_sql.sql`: esquema consolidado sin datos de negocio (15 tablas, 8 migraciones, FULLTEXT de 4 columnas y 4 campos de documento). Validado en base temporal: 15 tablas, 8 filas en `migrations`, índice presente y 0 artículos.
- `database/dump.sql`: esquema + datos semilla. Restaurado en base temporal vacía: 15 tablas, 8 migraciones, 6 usuarios, 4 artículos, 3 tickets y 4 campos de documento.
- Las bases temporales se eliminaron después. No se ejecutaron sobre `helpdesk_rag_db` para conservar la evidencia de demostración. El procedimiento está en [`base_de_datos.md`](base_de_datos.md) y [`despliegue.md`](despliegue.md).

### 5.5 Bases dedicadas

| Base | Uso |
|---|---|
| `helpdesk_rag_db` | Demostración local |
| `helpdesk_rag_db_test` | Suite PHPUnit (`phpunit.xml`) |
| `helpdesk_rag_eval_db` | Experimento RAG con corpus `KB-EVAL-001..018` |
| `helpdesk_rag_db_e2e` | E2E Playwright |

---

## 6. Seguridad

La revisión de seguridad y las pruebas asociadas se documentan en [`seguridad.md`](seguridad.md) y [`evidencias/F3_seguridad_validacion.md`](evidencias/F3_seguridad_validacion.md).

### 6.1 Controles implementados

- **Autenticación:** correo y contraseña, hash bcrypt, límite de 5 intentos/60 s, usuario activo, regeneración de sesión, sesiones cifradas (`SESSION_ENCRYPT=true`) y cookies seguras configurables.
- **Autorización:** middleware de rol para `/admin*`, políticas por recurso y alcance de consultas por rol (`Ticket::scopeVisiblesPara`). El Solicitante ve los propios; el Técnico los asignados; Supervisor y Administrador ven todo.
- **Validación y salida:** Form Requests, validaciones de controlador, escape Blade, títulos saneados y CSP con `script-src 'self' https://cdn.jsdelivr.net` y `script-src-attr 'none'`.
- **CSRF:** todos los formularios usan `@csrf`/`@method`; la prueba real en entorno local confirma HTTP 419 sin token o con token inválido y persistencia con token válido.
- **Evidencias y documentos:** extensiones y MIME permitidos, nombre saneado, ruta confinada, autorización de descarga y almacenamiento privado para manuales.
- **Secretos:** la API key solo vive en `.env` local (ignorado por Git); se sanea `[API_KEY_OCULTA]` en errores; los manifiestos de reproducibilidad no incluyen la clave; `.env.example` no tiene valores reales.
- **Auditoría:** login, cambios de ticket, asignación, estados, decisiones RAG, aplicación de sugerencias, gestión de KB, usuarios, servicios e importación.

### 6.2 Matriz de seguridad (`SeguridadMatrizTest`, 9 pruebas)

Verifica en HTTP real: IDOR entre solicitantes (403 en ver, editar, actualizar, eliminar, asignar, cambiar estado, comentar, generar/decidir/aplicar RAG y ver evaluación ajena, sin cambios ni auditoría); IDOR entre técnicos; permisos del Solicitante en su propio ticket; bloqueo de rutas administrativas para Solicitante, Técnico y Supervisor; redirección de invitados al login; permisos de la base de conocimiento (Solicitante sin acceso, Técnico solo activos y sin gestión, inactivos ocultos); CSRF real 419 con `Sec-Fetch-Site: cross-site`; y presencia de tokens CSRF en formularios críticos.

### 6.3 E2E de navegador (Playwright Core)

`npm run e2e` ejecuta `node e2e/run.mjs` contra la base aislada `helpdesk_rag_db_e2e`, servidor Laravel real en puerto libre, Chrome/Edge del sistema y un stub HTTP local de Gemini vía `GEMINI_BASE_URL`. El flujo de **17 pasos** cubre: login Solicitante, creación de ticket, CSRF sin token (419), `/admin` como Solicitante (403), asignación y generación RAG por Supervisor, aplicación de sugerencias y decisión Aceptada, avance de estados por Técnico, cierre por Solicitante, búsqueda de conocimiento por Admin, alta de servicio `SRV-E2E`, filtro de auditoría por `APLICAR_SUGERENCIAS_RAG`, revisión de `/rag/evaluaciones`, vista móvil 390×844 y accesibilidad básica del login.

**Resultado:** `resultado: ok`, 17 pasos, **90 613 ms** (re-ejecución del 25/12/2026 tras mover los scripts de importación a `public/assets/js/kb-importar.js`), 1 llamada al stub de Gemini, 0 errores JavaScript, `post_sin_csrf_http: 419`, `acceso_admin_solicitante_http: 403`, 10 capturas PNG en `docs/evidencias/e2e/`.

### 6.4 Límites y brechas de seguridad

- No hubo pentest ni análisis externo nuevo en U3; las evidencias ZAP de `Auditoria/` son históricas de U2 y no se presentan como de U3.
- `composer audit --locked` (21/12/2026) reporta 73 avisos en 12 paquetes (10 alta, 51 media, 12 baja); no se actualizaron dependencias en esta revisión.
- **CSP corregida:** los scripts inline de `kb/importar.blade.php` y `kb/importar_preview.blade.php` se movieron al archivo externo `public/assets/js/kb-importar.js`; la CSP ya no bloquea el filtro de categorías por servicio y la validación del servidor se mantiene. El E2E posterior cerró con 0 errores JavaScript.
- Bootstrap y Bootstrap Icons se cargan desde CDN sin SRI.
- No hay análisis antivirus ni OCR de PDF escaneados.
- El sitio público `https://u3-helpdeskrag.infinityfree.me/login` se verificó en login y dashboard de Administrador (25/12/2026, 0 errores JavaScript); no se probaron flujos de escritura ni el resto de roles en producción. `HelpDesRAG/htdocs/` no se tocó.

---

## 7. Módulos y funcionalidades U3

### 7.1 Dashboard con tickets por servicio (RF07)

`DashboardController` entrega métricas filtradas por rol y una agrupación agregada de tickets por servicio. El E2E valida la vista en escritorio y móvil y `DashboardTest` (9 pruebas) cubre totales, métricas restringidas y agrupación.

### 7.2 Administración de usuarios y servicios (RF09)

- `UsuarioController`: alta, edición, cambio de rol, activación/desactivación y cambio de contraseña; validaciones, protección de hash y auditoría. Cubierto por `AdminUsuariosTest` (8) y `SeguridadMatrizTest`.
- `ServicioController`: alta, edición y activación/desactivación de servicios con validaciones y auditoría. Cubierto por `AdminServiciosTest` (7) y E2E (crea `SRV-E2E`).
- No existe CRUD de categorías en la interfaz: provienen de los seeders y se validan al crear tickets, artículos o importar manuales.

### 7.3 Pantalla de auditoría (RF10)

`AuditoriaController` expone `/admin/auditoria` con filtros por acción, usuario, ticket y rango de fechas, y detalle de cada registro; acceso exclusivo del Administrador. Cubierto por `AuditoriaPanelTest` (4), `SeguridadMatrizTest` y E2E.

### 7.4 Aplicación de sugerencias RAG (F1.5)

`AsistenteRagController::apply` autoriza con `decideRag` (Supervisor, Administrador o Técnico asignado con ticket no cerrado), exige que la evaluación pertenezca al ticket, esté exitosa y no haya sido Descartada, y que los tres nombres sugeridos correspondan a catálogos válidos (servicio activo, categoría del servicio, prioridad existente). Si hay cambios, actualiza el ticket y registra `APLICAR_SUGERENCIAS_RAG` en auditoría. Cubierto por `RagApplySuggestionsTest` (7), `SeguridadMatrizTest` y E2E.

### 7.5 Importación de manuales PDF/MD (F1.7)

`DocumentoKbController` y `DocumentoManualExtractor` permiten cargar un archivo PDF/MD (máx. 5 MB), extraer texto, previsualizar y fragmentar el contenido por secciones (hasta 30 fragmentos con título y contenido) y confirmar la importación como artículos de `base_conocimiento` asociados a un servicio y categoría coherentes. Se guardan el archivo original en almacenamiento privado y sus metadatos (`archivo_original`, `archivo_ruta`, `archivo_hash`, `archivo_mime`), y se registra `IMPORTAR_DOCUMENTO_KB`. Los PDF escaneados sin texto seleccionable se rechazan con mensaje (sin OCR). Cubierto por `ImportacionDocumentoKbTest` (5).

### 7.6 Métodos de IA y evaluación

Se añadieron `LLM_Sin_Contexto` (sin recuperación) y `Recuperacion_KB` (sin LLM) al enum `MetodoIa`, además del flujo operativo `Asistente_RAG`. La ruta web permite generar con método opcional; el experimento usa prompt ciego y marca `es_dato_sintetico = true`. El detalle está en la sección 8 y en [`asistente_rag.md`](asistente_rag.md).

---

## 8. Integración de IA y metodología experimental

### 8.1 Métodos comparativos

| Método | Recuperación | LLM | Descripción |
|---|---|---|---|
| `Asistente_RAG` | Sí (hasta 5 artículos) | Sí | Flujo operativo y brazo RAG: recupera, aumenta el prompt y genera |
| `LLM_Sin_Contexto` | No | Sí | Línea base sin conocimiento de la organización; mismo contrato JSON y catálogo de referencia |
| `Recuperacion_KB` | Sí | No | Línea base de recuperación pura: devuelve el artículo principal; no estima prioridad (`null`) |

### 8.2 Dataset sintético

`database/data/evaluacion_rag/corpus_v1.json` y `casos_v1.json` (copia en `06_Investigacion/dataset/`) contienen:

- **18 artículos** `KB-EVAL-001..018`, tres por servicio, con título, síntomas, pasos y palabras clave.
- **30 casos** `EVAL-001..030`: 5 por servicio (6 servicios), 10 por dificultad (fácil, media, difícil) y prioridades Baja 6, Media 11, Alta 8, Crítica 5. Cada caso incluye etiquetas esperadas, artículos relevantes y puntos clave.
- Licencia **CC0 1.0**, autoría del grupo, versión y hashes SHA-256 verificados por `EvaluacionRagDatasetTest` (4 pruebas).

La corrida principal usó 9 casos estratificados: `EVAL-001, EVAL-003, EVAL-007, EVAL-009, EVAL-012, EVAL-015, EVAL-017, EVAL-025, EVAL-030` (2 casos de Sistemas, 2 de Correo, 2 de Redes, 1 de Equipos, 1 de Software, 1 de Impresoras; 4 fáciles, 1 medio, 4 difíciles; 5 Alta, 2 Crítica, 1 Media, 1 Baja). La corrida de incidencia añadió `EVAL-028`.

### 8.3 Comandos y reproducibilidad

| Comando | Función |
|---|---|
| `php artisan ia:verificar-modelo [--solo-listar]` | Lista modelos o realización una llamada controlada |
| `php artisan rag:experiment` | Ejecuta casos × métodos × repeticiones; exporta JSON/CSV; persiste evaluaciones sintéticas |
| `php artisan rag:metrics` | Calcula accuracy, macro P/R/F1, accuracy por dificultad, P@5, R@5, MRR, Hit@1/5, latencias, tokens, confianza y errores |
| `php artisan rag:validar [--estricto] [--guardar]` | Valida dataset/hashes, combinaciones, filas, resumen, CSV y recálculo de métricas |
| `php artisan rag:evaluacion-humana exportar|consolidar` | Genera cuadernillo ciego y consolida notas humanas reales |
| `php artisan rag:reproducibilidad` | Empaqueta dataset, configuración saneada, prompts, respuestas, resultados y métricas con hashes |

Detalles: [`asistente_rag.md`](asistente_rag.md) y [`manual_tecnico.md`](manual_tecnico.md). El script `06_Investigacion/resultados/calcular_intervalos.php` calcula intervalos de Wilson al 95 % y bootstrap percentil (10 000 remuestras, semilla 20261221).

### 8.4 Incidencia de cuota y corridas ejecutadas

- **Intento formal (`u3-formal-2026-12-20`):** 30 casos × 3 métodos = 90 filas previstas (60 llamadas LLM). La cuota gratuita de Gemini (20 solicitudes/día por modelo) respondió HTTP 429 y `gemini-4-hydrogen` HTTP 503; se interrumpió sin generar `resultados.json`.
- **Corrida de incidencia (`u3-formal-reducido-2026-12-21`):** 10 casos × 3 métodos × 1 repetición = 30 filas, `GEMINI_MODEL=gemini-helium`, timeout 45 s, `--intentos=1`, `--pausa-ms=3000`. Resultado: **16 exitosas / 14 errores** (7 HTTP 503, 6 timeouts cURL 28, 1 HTTP 429 en `EVAL-028`/`Asistente_RAG`). `Asistente_RAG` 1/10, `LLM_Sin_Contexto` 5/10, `Recuperacion_KB` 10/10. Validada 6/6; se conserva como evidencia de inestabilidad del proveedor.
- **Intento con `gemini-3.8-flash` (`u3-formal-reducido-flash-2026-12-21`):** detenido tras 6 filas por latencias y errores; sin resultados.
- **Corrida principal (`u3-formal-reducido-flashlite-2026-12-21`):** tras verificar `gemini-3.5-flash-lite` con HTTP 200 (`modelVersion=gemini-3.5-flash-lite`, 36 tokens de entrada / 21 de salida, 8 901 ms; ver `docs/evidencias/F2_modelo_gemini.md` y `06_Investigacion/resultados/verificaciones_modelo/verificacion_flash35lite_2026-12-21.txt`), se ejecutaron 9 casos × 3 métodos × 1 repetición = **27 filas** con `GEMINI_MODEL=gemini-3.5-flash-lite`, `GEMINI_MODEL_FALLBACK=gemini-3.5-flash`, `GEMINI_TIMEOUT=120`, `--intentos=1`, `--espera-ms=0`, `--pausa-ms=2500`. Solo se usaron variables de entorno del proceso; no se modificó código ni `.env`. Resultado: **24 exitosas / 3 errores** (`LLM_Sin_Contexto`: HTTP 503 en `EVAL-001` y `EVAL-015`; timeout cURL 28 a los 120 s en `EVAL-017`).

### 8.5 Resultados de la corrida principal

Validación `rag:metrics` + `rag:validar --estricto --guardar`: **6/6 verificaciones OK** (`dataset_versionado_y_manifiesto`, `combinaciones_esperadas` 27/27, `integridad_de_filas`, `resumen_manifiesto`, `csv_coherente`, `metricas_coherentes`).

| Método | n | Exitosas | Errores | Tasa éxito | Acc. servicio | Acc. categoría | Acc. prioridad | Macro F1 | P@5 | R@5 | MRR | Hit@1 | Hit@5 |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| `Asistente_RAG` | 9 | 9 | 0 | 100,0 % | 100,0 % | 100,0 % | 22,2 % | 100,0 % | 0,267 | 1,000 | 1,000 | 100,0 % | 100,0 % |
| `LLM_Sin_Contexto` | 9 | 6 | 3 | 66,7 % | 66,7 % | 66,7 % | 0,0 % | 72,2 % | — | — | — | — | — |
| `Recuperacion_KB` | 9 | 9 | 0 | 100,0 % | 100,0 % | 100,0 % | 0,0 % | 100,0 % | 0,267 | 1,000 | 1,000 | 100,0 % | 100,0 % |

- **Sensibilidad:** en las 6 respuestas válidas de `LLM_Sin_Contexto`, la accuracy de servicio y categoría fue 6/6 (100,0 %); la diferencia agregada (100 % vs 66,7 %) se explica por los 3 errores del proveedor, no por clasificaciones incorrectas observadas.
- **Recuperación:** en las 18 filas con recuperación (9 casos × 2 métodos), FULLTEXT devolvió 5 fuentes en 16 filas (8 casos) y 3 fuentes en las 2 filas de `EVAL-017`; encontró todos los artículos relevantes en el top 5 (12 aciertos sobre 45 posiciones → P@5 = 0,267; R@5 = 1,000; MRR = 1,000).
- **Prioridad:** `Asistente_RAG` acertó `EVAL-012` (Alta) y `EVAL-015` (Crítica), 2/9 = 22,2 %; el resto de métodos 0 %. `Recuperacion_KB` no estima prioridad por diseño.

| Método | Latencia media (ms) | Mediana (ms) | P95 (ms) | Mín–Máx (ms) | Tokens entrada | Tokens salida | Confianza prom. |
|---|---:|---:|---:|---|---:|---:|---:|
| `Asistente_RAG` | 6 614,56 | 7 278 | 10 632 | 1 958–10 632 | 12 723 (1 413,67) | 1 989 (221,00) | 98,33 |
| `LLM_Sin_Contexto` | 23 991,33 | 8 278 | 126 988 | 2 060–126 988 | 3 267 (544,50) | 1 306 (217,67) | 92,50 |
| `Recuperacion_KB` | 55,44 | 52 | 86 | 41–86 | 0 | 0 | — |

Los promedios de tokens de `LLM_Sin_Contexto` corresponden a sus 6 filas exitosas; sus latencias incluyen el timeout de 120 s. En las 6 respuestas exitosas, su latencia media fue 5 226,8 ms, mediana 4 438,5 ms, mínimo 2 060 ms y máximo 10 053 ms. El asistente consumió 2,6 veces más tokens de entrada que el LLM sin contexto (1 413,67 vs 544,50) por el contexto de hasta cinco artículos.

**Intervalos de confianza al 95 % (Wilson para proporciones):**

| Método | Éxito IC95 | Acc. categoría IC95 | Acc. prioridad IC95 | P@5 IC95 | R@5 IC95 |
|---|---|---|---|---|---|
| `Asistente_RAG` | 70,1–100,0 % | 70,1–100,0 % | 6,3–54,7 % | 0,222–0,333 | 1,000–1,000 |
| `LLM_Sin_Contexto` | 35,4–87,9 % | 35,4–87,9 % | 0,0–29,9 % | — | — |
| `Recuperacion_KB` | 70,1–100,0 % | 70,1–100,0 % | 0,0–29,9 % | 0,222–0,333 | 1,000–1,000 |

**Comparaciones pareadas por caso (diferencia A − B, IC95 bootstrap):** `Asistente_RAG − LLM_Sin_Contexto` en acierto de categoría/servicio = +0,333 (0,111 a 0,667) y en prioridad = +0,222 (0,000 a 0,556); `LLM_Sin_Contexto − Recuperacion_KB` en categoría/servicio = −0,333 (−0,667 a −0,111); `Asistente_RAG − Recuperacion_KB` = 0,000 en categoría/servicio/recuperación y +0,222 (0,000 a 0,556) en prioridad. Los intervalos son amplios por n = 9 y el de prioridad incluye el cero; no se afirma superioridad estadística.

**Reproducibilidad y evaluación humana:** `rag:evaluacion-humana exportar` generó un cuadernillo ciego de **24 ítems** (3 no exitosos omitidos) y su mapa confidencial en `storage/app/private/evaluacion_humana/u3-formal-reducido-flashlite-2026-12-21/`; `rag:reproducibilidad` generó un paquete sin advertencias con 27 ejecuciones, 27 prompts y 27 respuestas recuperadas de la base del experimento, 13 archivos en el manifiesto y sin API key. **No hay calificaciones humanas reales**; no se simularon (GAP-03).

![Figura 1. Diseño del experimento comparativo y flujo de datos.](../06_Investigacion/figuras/fig1_diseno_experimental.png)

**Figura 1.** Diseño del experimento comparativo y flujo de datos.

![Figura 2. Desempeño de clasificación y recuperación en la corrida principal.](../06_Investigacion/figuras/fig2_metricas_clasificacion.png)

**Figura 2.** Desempeño de clasificación y recuperación en la corrida principal (n = 9 por método).

### 8.6 Lectura de resultados y limitaciones

La recuperación FULLTEXT sobre el corpus de 18 artículos fue estable y determinista: respondió en 52 ms de mediana, sin tokens ni dependencia del proveedor, y encontró el artículo relevante en la primera posición en todos los casos. El asistente RAG completó 9/9 ejecuciones y fundamentó sus respuestas en hasta cinco fuentes. `LLM_Sin_Contexto`, en cambio, tuvo 3 fallos de disponibilidad; cuando respondió, acertó servicio y categoría. Por tanto, la evidencia no permite atribuir al RAG una superioridad de clasificación, pero sí muestra su ventaja operativa en esta muestra y su capacidad de fundamentar en fuentes verificables.

La prioridad fue el punto débil (22,2 % en RAG; 0 % en los otros), con confianza autoinformada alta (98,33 sobre 100), lo que advierte contra usar la confianza del modelo como criterio único de calidad. La latencia mediana del asistente (7,3 s) fue ~1,6 veces la de un LLM sin contexto exitoso (4,4 s) y ~140 veces la recuperación pura. La corrida con `gemini-helium` evidenció que la disponibilidad del proveedor es un factor de primer orden: 14 de 30 filas fallaron por 503, timeout o cuota. Los resultados son exploratorios: n = 9, una repetición, un modelo efectivo por corrida, dataset sintético y sin evaluación humana; no son generalizables.

---

## 9. Pruebas y calidad

### 9.1 Suite PHPUnit

- **Resultado vigente de cierre (25/12/2026):** **219 pruebas / 1769 aserciones**, 0 fallos; duración 189,24 s.
- **Base de datos:** `helpdesk_rag_db_test` fijada en `phpunit.xml`; `CACHE_STORE=array`, `SESSION_DRIVER=array`, `QUEUE_CONNECTION=sync`, `BCRYPT_ROUNDS=4`.
- **Determinismo:** Gemini se simula con `Http::fake()` y `Http::preventStrayRequests()`; la suite no requiere `GEMINI_API_KEY` ni consume cuota.
- **Crecimiento:** la línea base U2 tenía 143 pruebas / 828 aserciones; U3 añadió 76 pruebas (F1 funcional, métodos IA, dataset, runner, métricas, evaluación humana, reproducibilidad, validación, matriz de seguridad).

Suites destacadas: `SeguridadMatrizTest` (9), `ValidacionExperimentoRagTest` (7), `ExperimentoRagTest` (4), `MetricasRagTest` (3), `EvaluacionRagDatasetTest` (4), `AsistenteRagMetodosTest` (5), `EvaluacionHumanaRagTest` (3), `PaqueteReproducibilidadRagTest` (2), `ImportacionDocumentoKbTest` (5), `RagApplySuggestionsTest` (7), `DashboardTest` (9), `AdminUsuariosTest` (8), `AdminServiciosTest` (7), `AuditoriaPanelTest` (4), `GeminiClientTest` (10). La tabla completa está en [`pruebas.md`](pruebas.md) y [`trazabilidad.md`](trazabilidad.md).

### 9.2 Formato y análisis estático

`vendor\bin\pint --test` se ejecutó en el cierre (25/12/2026) con resultado `passed`; el código sigue el estilo Laravel Pint. No hay porcentaje de cobertura porque el entorno no tiene Xdebug/PCOV (GAP-02).

### 9.3 Validación del experimento

`rag:validar --estricto --guardar` se ejecutó sobre las corridas A y B: **6/6 verificaciones OK** en ambas; `validacion.json` guardado. Para la corrida principal: 27 filas esperadas/observadas, CSV coherente, métricas recalculadas, 24 exitosas y 3 errores computados en el denominador.

### 9.4 E2E y pruebas no ejecutadas

- E2E Playwright: `resultado: ok`, 17 pasos, 90 613 ms (25/12/2026, tras corregir la CSP), 0 errores JavaScript, 10 PNG.
- **No ejecutado / fuera de alcance:** k6 y prueba de carga/concurrencia formal (RNF09 parcial), auditoría ZAP nueva, pentest externo, CI (RNF11 parcial) y flujos de escritura o verificación de todos los roles en el sitio público. `AUDITORIA_K6` se conservó intacto.
- **Turnitin:** exceptuado por indicación del docente; no se ejecutó ni se adjunta comprobante, y el punto de rúbrica se otorga a favor.

---

## 10. Despliegue y operación

### 10.1 Entornos verificados

**Local (verificado en U3):** Windows + XAMPP, MariaDB 10.11.16, PHP 8.5.12, `php artisan serve`. Instalación resumida:

```powershell
cd GRUPO_02\Avance_U3
composer install
Copy-Item .env.example .env
php artisan key:generate
# editar .env local (BD y GEMINI_API_KEY; nunca versionar)
php artisan migrate:fresh --seed
php artisan serve
```

**Sitio público (verificado el 25/12/2026 en alcance acotado):** **`https://u3-helpdeskrag.infinityfree.me/login`**, alojado en InfinityFree. Con navegador real (Playwright/Chrome) se superó el reto JavaScript del hosting, se inició sesión con la cuenta de **Administrador** y se cargó el dashboard con sus módulos U3 y **0 errores JavaScript**. Evidencia en `docs/evidencias/despliegue_publico/01_login_publico.png` y `02_dashboard_admin_publico.png`. Las cuentas de evaluación por rol (Administrador, Supervisor TI, Técnico 1, Técnico 2, Solicitante docente y Solicitante registro) están en `PRODUCTO/IMPORTANTE.txt`, documento privado fuera del repositorio y de la entrega; **no se publican contraseñas ni secretos**. No se probaron en producción flujos de escritura ni los demás roles; esos flujos están cubiertos en local por la suite y el E2E.

La guía completa, con bases dedicadas, respaldo, restauración, verificación, hosting compartido y rollback, está en [`despliegue.md`](despliegue.md). No existe API REST: el sistema es una aplicación MVC con rutas web y formularios Blade, por lo que no hay endpoints HTTP/JSON que documentar.

### 10.2 Base de datos portable

`database/script_sql.sql` crea el esquema desde cero y `database/dump.sql` restaura esquema + datos semilla; ambos se validaron en bases temporales (sección 5.4). Para una instalación nueva se recomienda `migrate:fresh --seed` o restaurar `dump.sql` en una base nueva, nunca sobre una base con evaluaciones que se quieran conservar.

### 10.3 Protección de la copia desplegada

`GRUPO_02/HelpDesRAG/htdocs/` (copia histórica) y `GRUPO_02/HelpDesRAG.zip` **no se tocaron**: no se editó su `.env`, código ni logs, y no se copiaron a entregables. El sitio público U3 es independiente de esas copias históricas y fue verificado en login y dashboard de Administrador el 25/12/2026 (sección 10.1). El paquete limpio de entrega se genera aparte en `Respaldos/despliegue/HelpDesRAG_ENTREGA_LIMPIA.zip` sin `.env`, logs, `mapa_metodos.csv` ni `storage/app/private`.

### 10.4 Respaldo y rollback

Respaldo con `mysqldump` fuera del repositorio; restauración verificada en base nueva; rollback de aplicación y de base descritos en [`despliegue.md`](despliegue.md). Ante fallo de Gemini la aplicación registra `estado = error` y no inventa respuesta; se puede reintentar, usar el respaldo configurado o cambiar el modelo por variable de entorno de forma documentada.

---

## 11. Resultados del avance y cumplimiento

| Área | Evidencia principal | Resultado |
|---|---|---|
| Funcionalidades | Suite, E2E, docs por módulo | 12/12 RF cumplidos; 10/12 RNF cumplidos y 2 parciales |
| Seguridad | `SeguridadMatrizTest` (9), `SecurityHardeningTest` (13), E2E | IDOR 403, CSRF 419, `/admin` 403, 0 errores JS |
| Pruebas | `php artisan test` | 219 pruebas / 1769 aserciones, 0 fallos |
| Base de datos | `script_sql.sql`, `dump.sql`, 8 migraciones | 15 tablas (14 + `migrations`), restauración validada |
| Experimento | Corrida principal y de incidencia | 27/27 y 30/30 filas validadas 6/6; 24 y 16 exitosas |
| Reproducibilidad | Paquete de la corrida principal | 27/27 prompts y respuestas, 13 archivos, sin API key |
| Evaluación humana | Cuadernillo ciego de 24 ítems | Instrumento listo; **sin notas reales** (GAP-03) |
| Documentación | `docs/` y `06_Investigacion/` | Arquitectura, ERD, seguridad, BD, despliegue, manuales, pruebas, trazabilidad, artículo e informe |
| Despliegue público | `docs/evidencias/despliegue_publico/` | Sitio `https://u3-helpdeskrag.infinityfree.me/login` verificado en login y dashboard de Administrador (0 errores JavaScript); cuentas por rol en `IMPORTANTE.txt` (privado) |
| API REST | Código y `arquitectura.md` | **No aplica:** aplicación MVC con rutas web; no se exponen endpoints REST |
| Turnitin | Indicación del docente | **Exceptuado:** no se adjunta comprobante; el punto de rúbrica (1/20) se otorga a favor |
| Entrega | `Entregas/U3/01..07` y ZIP limpio | Estructura completa sin secretos, logs ni `storage/app/private` |

---

## 12. Limitaciones y brechas

| ID | Brecha | Estado / tratamiento |
|---|---|---|
| GAP-01 | Sin prueba de carga/concurrencia formal; k6 fuera de alcance | Declarada; RNF09 parcial; `AUDITORIA_K6` intacto |
| GAP-02 | Sin porcentaje de cobertura de código (sin Xdebug/PCOV) | Declarada; cobertura funcional por suites |
| GAP-03 | Sin calificaciones de evaluadores humanos reales | Cuadernillo y consolidación listos; no se simulan notas |
| GAP-04 | Dataset sintético pequeño (30 casos) | Limitación de validez externa |
| GAP-05 | Suite y E2E usan HTTP simulado/stub local | Llamada real evidenciada en F2.1 y en el experimento F3.5 |
| GAP-06 | FULLTEXT depende de MariaDB/InnoDB | Entorno fijado en MariaDB 10.11.16 |
| GAP-07 | Sin remoto ni CI (decisión E1) | Git local rama `u3`; RNF11 parcial |
| GAP-08 | Inestabilidad de Gemini (503/timeouts) y cuota gratuita de 20/día por modelo | Corridas reducidas documentadas; no se inventan resultados |
| GAP-09 | `script_sql.sql` desactualizado y sin dump de datos | **Resuelto en F5.3**: regenerado y `dump.sql` restaurado/validado |
| GAP-10 | Corrida principal n = 9 y un modelo efectivo por corrida | Limitación declarada; conclusiones exploratorias |
| — | Sitio público verificado solo en login y dashboard de Administrador | Declarado; no se probaron flujos de escritura ni otros roles en producción; cuentas en `IMPORTANTE.txt` (privado) |
| — | CSP de vistas de importación | **Resuelto (25/12/2026):** scripts movidos a `public/assets/js/kb-importar.js`; E2E posterior 90 613 ms con 0 errores JavaScript |
| — | Avisos de dependencias (73 en 12 paquetes) | No actualizadas; revisar en rama controlada antes de difusión pública |
| — | Evaluación humana y ampliación a 30 casos | Trabajo futuro sujeto a evaluadores y cuota |
| — | Turnitin | **Exceptuado por el docente**; punto de rúbrica otorgado a favor; sin comprobante |

---

## 13. Conclusiones

1. **Producto funcional completo:** HelpDesk RAG cumple los 12 RF y 10 de 12 RNF; los dos parciales (rendimiento formal y CI/remoto) están declarados y no se presentan como terminados.
2. **Calidad verificada:** 219 pruebas / 1769 aserciones sin fallos, E2E de 17 pasos con 0 errores JavaScript (90 613 ms tras la corrección CSP), CSRF real 419 y control de acceso `/admin` 403.
3. **RAG operativo y medible:** tres métodos comparativos, dataset versionado, runner reproducible, métricas, validación 6/6, intervalos de confianza, evaluación humana ciega y paquete de reproducibilidad sin secretos.
4. **Evidencia real con límites:** la corrida principal (24/27 exitosas) muestra recuperación FULLTEXT perfecta en top 5 y clasificación 9/9 para RAG y recuperación pura, pero no permite afirmar superioridad del RAG sobre el LLM sin contexto: 3 fallos del proveedor explican la diferencia agregada, n = 9 y los intervalos son amplios. La prioridad sigue siendo un reto.
5. **Manejo honesto de fallos:** los errores 503/429/timeout se registran como `estado = error`, se conservan en los denominadores y no se convierten en recomendaciones inventadas.
6. **Base de datos portable:** `script_sql.sql` y `dump.sql` validados en bases temporales; la copia desplegada histórica y el ZIP original permanecieron intactos.
7. **Sitio público y CSP:** el sitio `https://u3-helpdeskrag.infinityfree.me/login` quedó verificado en login y dashboard de Administrador con 0 errores JavaScript, y la brecha de scripts inline se resolvió con `public/assets/js/kb-importar.js`, revalidada por el E2E.
8. **Trabajo pendiente declarado:** evaluación humana real, ampliación a 30 casos con repeticiones, calibración de prioridad, prueba de carga controlada, CI/remoto y ampliación de la verificación del sitio público a todos los roles y flujos de escritura. Turnitin no es un pendiente: fue exceptuado por el docente y el punto de rúbrica se otorga a favor.

---

## 14. Trabajo futuro

1. Aplicar el cuadernillo ciego a al menos dos evaluadores reales y reportar promedios por método/dimensión y acuerdo (coincidencia exacta, diferencia media absoluta o kappa/ICC).
2. Ampliar a los 30 casos y múltiples repeticiones cuando la cuota lo permita; aleatorizar el orden y registrar hora/estado del proveedor.
3. Calibrar la prioridad con reglas por servicio/categoría, ejemplos en el prompt o modelo separado con revisión humana.
4. Explorar recuperación híbrida (FULLTEXT + embeddings) y medir su efecto frente al recuperador léxico.
5. Añadir SRI o alojamiento local de Bootstrap/Bootstrap Icons, y actualizar dependencias con auditoría posterior (CSP de scripts ya corregida).
6. Implementar prueba de carga/concurrencia controlada (sin tocar `AUDITORIA_K6`) y publicar el repositorio con CI que ejecute Pint, suite y E2E.
7. Ampliar la verificación del sitio público a todos los roles y flujos de escritura con datos de prueba aprobados, sin reutilizar credenciales históricas ni publicar secretos.

---

## 15. Referencias

- HelpDesk RAG. (2026). *Arquitectura — Avance U3* [`arquitectura.md`](arquitectura.md).
- HelpDesk RAG. (2026). *Modelo entidad-relación y diccionario de datos* [`erd.md`](erd.md).
- HelpDesk RAG. (2026). *Base de datos — Avance U3* [`base_de_datos.md`](base_de_datos.md).
- HelpDesk RAG. (2026). *Seguridad — Avance U3* [`seguridad.md`](seguridad.md).
- HelpDesk RAG. (2026). *Pruebas y validación — Avance U3* [`pruebas.md`](pruebas.md).
- HelpDesk RAG. (2026). *Trazabilidad requisito–módulo–prueba — Avance U3* [`trazabilidad.md`](trazabilidad.md).
- HelpDesk RAG. (2026). *Asistente RAG* [`asistente_rag.md`](asistente_rag.md).
- HelpDesk RAG. (2026). *Manual técnico* [`manual_tecnico.md`](manual_tecnico.md) y *Manual de usuario* [`manual_usuario.md`](manual_usuario.md).
- HelpDesk RAG. (2026). *Despliegue y operación* [`despliegue.md`](despliegue.md).
- HelpDesk RAG. (2026). *Evidencias F3 — Seguridad, E2E y validación* [`evidencias/F3_seguridad_validacion.md`](evidencias/F3_seguridad_validacion.md).
- HelpDesk RAG. (2026). *Artículo: Evaluación comparativa de un asistente RAG frente a un LLM sin contexto…* `06_Investigacion/articulo.md`.
- OWASP Foundation. (2021). *OWASP Top 10:2021*. https://owasp.org/Top10/
- Lewis, P., et al. (2020). Retrieval-Augmented Generation for Knowledge-Intensive NLP Tasks. *NeurIPS 33*.
- Ji, Z., et al. (2023). Survey of Hallucination in Natural Language Generation. *ACM Computing Surveys, 55*(12).

---

## Anexo A. Usuarios de demostración

| Rol | Correo | Contraseña | Nombre | Código |
|---|---|---|---|---|
| Administrador | `admin.demo@demo.test` | `123456` | Administrador Demo (dato sintético) | ADM-2026-99 |
| Supervisor | `supervisor.demo@demo.test` | `123456` | Supervisor Demo (dato sintético) | SUP-2026-01 |
| Técnico 1 | `tecnico1.demo@demo.test` | `123456` | Técnico Demo Uno (dato sintético) | TEC-2026-01 |
| Técnico 2 | `tecnico2.demo@demo.test` | `123456` | Técnico Demo Dos (dato sintético) | TEC-2026-02 |
| Solicitante (docente) | `docente.demo@demo.test` | `123456` | Docente Demo (dato sintético) | DOC-2026-01 |
| Solicitante (registro) | `registro.demo@demo.test` | `123456` | Registro Demo (dato sintético) | ADM-2026-02 |

Todos los usuarios, tickets, artículos y datos de esta tabla son sintéticos y corresponden a instalaciones locales. Las **cuentas de evaluación del sitio público** están en `PRODUCTO/IMPORTANTE.txt` (documento privado fuera de la entrega): una por rol (Administrador, Supervisor TI, Técnico 1, Técnico 2, Solicitante docente y Solicitante registro). Sus contraseñas no se incluyen ni se versionan en el repositorio, en este informe ni en capturas.

## Anexo B. Comandos de instalación, pruebas y experimento

```powershell
cd GRUPO_02\Avance_U3
composer install
Copy-Item .env.example .env
php artisan key:generate

# Base de demostración
& 'C:\xampp\mysql\bin\mysql.exe' -u root -e "CREATE DATABASE IF NOT EXISTS helpdesk_rag_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
php artisan migrate:fresh --seed
php artisan serve

# Suite, formato y E2E
php artisan test
vendor\bin\pint --test
npm install
npm run e2e

# Experimento (BD aislada; requiere GEMINI_API_KEY local)
$env:DB_DATABASE = 'helpdesk_rag_eval_db'
php artisan migrate:fresh --seed --no-interaction
php artisan db:seed --class=EvaluacionRagSeeder --no-interaction
& 'C:\xampp\mysql\bin\mysql.exe' -u root -e "DELETE FROM helpdesk_rag_eval_db.base_conocimiento WHERE codigo_articulo NOT LIKE 'KB-EVAL-%'; DELETE FROM helpdesk_rag_eval_db.asistente_rag_evaluaciones;"
$env:GEMINI_MODEL = 'gemini-3.5-flash-lite'
$env:GEMINI_MODEL_FALLBACK = 'gemini-3.5-flash'
$env:GEMINI_TIMEOUT = '120'
php artisan rag:experiment --metodo=Asistente_RAG,LLM_Sin_Contexto,Recuperacion_KB `
  --casos=EVAL-001,EVAL-003,EVAL-007,EVAL-009,EVAL-012,EVAL-015,EVAL-017,EVAL-025,EVAL-030 `
  --intentos=1 --espera-ms=0 --pausa-ms=2500 --repeticiones=1 `
  --run-id=u3-formal-reducido-flashlite-2026-12-21
php artisan rag:metrics storage/app/private/experimentos/rag/u3-formal-reducido-flashlite-2026-12-21/resultados.json
php artisan rag:validar storage/app/private/experimentos/rag/u3-formal-reducido-flashlite-2026-12-21/resultados.json --estricto --guardar
php artisan rag:evaluacion-humana exportar --resultados=storage/app/private/experimentos/rag/u3-formal-reducido-flashlite-2026-12-21/resultados.json
php artisan rag:reproducibilidad --resultados=storage/app/private/experimentos/rag/u3-formal-reducido-flashlite-2026-12-21/resultados.json
```

## Anexo C. Evidencias y trazabilidad de archivos

| Evidencia | Ubicación en `Avance_U3` |
|---|---|
| Resultados, métricas, validación e intervalos de la corrida principal | `storage/app/private/experimentos/rag/u3-formal-reducido-flashlite-2026-12-21/` y copia en `06_Investigacion/resultados/` |
| Resultados de la corrida de incidencia | `storage/app/private/experimentos/rag/u3-formal-reducido-2026-12-21/` |
| Cuadernillos ciegos (sin mapa en entregas públicas) | `storage/app/private/evaluacion_humana/` y copia del cuadernillo en `06_Investigacion/resultados/` |
| Paquete de reproducibilidad de la corrida principal | `storage/app/private/reproducibilidad/rag/u3-formal-reducido-flashlite-2026-12-21/` |
| E2E: resultado JSON y 10 capturas | `docs/evidencias/e2e/` |
| Capturas actuales de interfaz y ERD (25/12/2026) | `docs/capturas_u3/` (13 PNG) |
| Verificación del sitio público | `docs/evidencias/despliegue_publico/` (2 PNG) |
| Evidencia de modelo Gemini | `docs/evidencias/F2_modelo_gemini.md`, `F3_seguridad_validacion.md` |
| Dataset, rúbrica, figuras, artículo y script de intervalos | `06_Investigacion/` |
| Esquema y dump | `database/script_sql.sql`, `database/dump.sql` |

## Anexo D. Documentación del proyecto

| Documento | Contenido |
|---|---|
| [`README.md`](../README.md) | Presentación, instalación, estructura y estado final |
| [`arquitectura.md`](arquitectura.md) | Arquitectura, módulos, flujos experimentales, decisiones y riesgos |
| [`erd.md`](erd.md) | ERD, diccionario, índices e integridad |
| [`base_de_datos.md`](base_de_datos.md) | Bases dedicadas, migraciones, SQL, respaldo y restauración |
| [`seguridad.md`](seguridad.md) | Controles, matriz, E2E, checklist y brechas |
| [`pruebas.md`](pruebas.md) | Estrategia, 219 pruebas, E2E, validación y resultados reales |
| [`trazabilidad.md`](trazabilidad.md) | RF/RNF, casos de uso, suites y brechas |
| [`asistente_rag.md`](asistente_rag.md) | Métodos, prompts, comandos, persistencia y experimento |
| [`manual_tecnico.md`](manual_tecnico.md) | Operación técnica, comandos y solución de problemas |
| [`manual_usuario.md`](manual_usuario.md) | Guía por rol |
| [`despliegue.md`](despliegue.md) | Instalación, respaldo, verificación y rollback |
| [`evaluacion/rubrica_evaluacion_humana.md`](evaluacion/rubrica_evaluacion_humana.md) | Rúbrica 1–5 y procedimiento de evaluación humana |
| [`evidencias/F2_modelo_gemini.md`](evidencias/F2_modelo_gemini.md) | Verificación real de modelos Gemini |
| [`evidencias/F2_dataset.md`](evidencias/F2_dataset.md) | Construcción y verificación del dataset sintético |
| [`evidencias/F3_seguridad_validacion.md`](evidencias/F3_seguridad_validacion.md) | Matriz de seguridad, E2E y validación de corridas |
| `06_Investigacion/articulo.md` | Artículo de investigación U3 (DOCX/PDF y figuras) |

## Anexo E. Declaración de uso de inteligencia artificial

La aplicación utiliza la API de Google Gemini como proveedor de generación de lenguaje para el asistente RAG; las pruebas automatizadas y el E2E usan HTTP simulado/stub local y no consumen cuota. Durante el desarrollo se emplearon asistentes de programación como apoyo de edición y revisión de código y documentación. El diseño experimental, la ejecución, la validación de resultados, la interpretación y las conclusiones son responsabilidad de los autores. No se generaron resultados, métricas, calificaciones humanas ni citas simuladas; los errores del proveedor se conservan y reportan.
