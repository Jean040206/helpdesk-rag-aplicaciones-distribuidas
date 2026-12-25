# Guion de demostración — HelpDesk RAG (Avance U3)

**Duración estimada:** 8–10 minutos (versión corta: 5 minutos omitiendo los pasos 6 y 8).  
**Audiencia:** docente y compañeros de Aplicaciones Distribuidas I.  
**Objetivo:** demostrar el producto web completo, el carácter human-in-the-loop del asistente RAG, la seguridad por roles y la evidencia experimental del Avance U3 sin simular resultados.  
**Sitio público de evaluación:** `https://u3-helpdeskrag.infinityfree.me/login` (cuentas por rol en `PRODUCTO/IMPORTANTE.txt`, privado; no leer contraseñas en voz alta ni mostrarlas en pantalla).  
**Presentación de apoyo:** `docs/sustentacion/Presentacion_Final.pptx` (copia en `Entregas/U3/07_Sustentacion/`).

## 1. Preparación (hacer antes de la exposición)

1. Iniciar MariaDB de XAMPP (si no está activo):
   ```powershell
   Start-Process 'C:\xampp\mysql\bin\mysqld.exe' -ArgumentList '--defaults-file=C:\xampp\mysql\bin\my.ini' -WindowStyle Hidden
   ```
2. Abrir una terminal en `GRUPO_02\Avance_U3`. No mostrar el archivo `.env` ni pegar su contenido en pantalla.
3. Base de demostración (solo si se quiere una demo limpia):
   ```powershell
   php artisan migrate:fresh --seed
   php artisan serve
   ```
4. Abrir `http://127.0.0.1:8000` en Chrome o Edge. Tener a mano:
   - `docs/evidencias/e2e/` (10 capturas del flujo automatizado y `resultados_e2e.json`, 90 613 ms).
   - `docs/capturas_u3/` (13 capturas actuales de interfaz y ERD, 25/12/2026).
   - `docs/evidencias/despliegue_publico/` (2 capturas del sitio público).
   - `06_Investigacion/articulo.pdf` y `06_Investigacion/resultados/README.md`.
   - Un archivo de manual para mostrar la importación: `docs/manuales/arch-install-03-internet.md` o `docs/manuales/puntovivo-printer-setup.md`.
5. Cuentas demo (contraseña común `123456`, datos sintéticos):

   | Rol | Correo |
   |---|---|
   | Solicitante | `docente.demo@demo.test` |
   | Solicitante 2 | `registro.demo@demo.test` |
   | Supervisor | `supervisor.demo@demo.test` |
   | Técnico 1 | `tecnico1.demo@demo.test` |
   | Técnico 2 | `tecnico2.demo@demo.test` |
   | Administrador | `admin.demo@demo.test` |

6. **Sitio público (si el docente pide verlo en vivo):** abrir `https://u3-helpdeskrag.infinityfree.me/login` en una pestaña aparte. Iniciar sesión con las cuentas por rol de `PRODUCTO/IMPORTANTE.txt` (documento privado; no mostrar contraseñas). Verificado el 25/12/2026: login de Administrador y dashboard con 0 errores JavaScript. En producción no se han probado flujos de escritura ni el resto de roles; no ejecutar acciones destructivas allí. La demo funcional completa se hace en local.
7. **Plan de contingencia de Gemini:** la clave gratuita puede responder HTTP 503, 429 o timeout. Eso no es un fallo del sistema: la recomendación queda en estado `error` y no se inventa una solución. Si ocurre durante la demo, mostrar la evaluación en `error`, explicar la regla de respaldo (solo 404/400 por modelo inexistente/503; nunca 429, autenticación o timeout) y apoyarse en las capturas E2E y en los resultados guardados en `06_Investigacion/resultados/`. No reintentar en bucle ni mostrar claves. Si falla la red o el proyector, usar las capturas de `docs/capturas_u3/` y `docs/evidencias/e2e/`, y el sitio público solo como respaldo de lectura del login/dashboard.

## 2. Recorrido guiado

### Paso 1 — Solicitante: dashboard y registro (1 min)
1. Iniciar sesión como `docente.demo@demo.test`.
2. Mostrar el **dashboard**: métricas del rol y tabla de **tickets por servicio** (RF07).
3. Ir a **Nuevo ticket**: llenar servicio, categoría, prioridad, asunto y descripción; adjuntar una evidencia permitida (PDF/PNG/JPG; TXT está excluido por seguridad).
4. Guardar y mostrar: código `TKT-2026-…`, estado **Abierto**, detalle, historial y evidencia descargable. Señalar que solo ve sus propios tickets.

### Paso 2 — Supervisor: gestión, base de conocimiento e importación (1,5 min)
1. Cerrar sesión y entrar como `supervisor.demo@demo.test`.
2. En la **bandeja de tickets**, abrir el ticket recién creado, asignarlo a `tecnico1.demo@demo.test` y mostrar el cambio de estado/historial.
3. Ir a **Base de conocimiento** (`/kb`): mostrar búsqueda FULLTEXT y un artículo.
4. Ir a **Importar manual** (`/kb/importar`): subir `arch-install-03-internet.md`, mostrar la vista previa con fragmentos por secciones, confirmar y mostrar los artículos generados y su disponibilidad inmediata en la búsqueda.
5. Señalar que el original queda en almacenamiento privado con hash SHA-256 y que la importación queda auditada como `IMPORTAR_DOCUMENTO_KB`. Aclarar la limitación: sin OCR para PDF escaneados.

### Paso 3 — Asistente RAG y decisión humana (1,5–2 min)
1. En el detalle del ticket, pulsar **Generar recomendación**. Mientras carga, explicar el flujo: recuperación FULLTEXT de hasta 5 artículos → prompt con fuentes → Gemini → persistencia.
2. Si responde: mostrar **fuentes recuperadas** con puntajes, clasificación sugerida, solución recomendada, confianza, tokens y latencia. Si queda en `error`: mostrar el mensaje registrado y aplicar el plan de contingencia.
3. Registrar una decisión **Aceptar** (o **Modificar** con solución final). Explicar que la IA nunca modifica el ticket por sí sola.
4. Pulsar **Aplicar sugerencias al ticket** (si hay cambios de clasificación): mostrar la confirmación, el cambio en el ticket y el registro `APLICAR_SUGERENCIAS_RAG` en auditoría. Destacar el enfoque **human-in-the-loop**.

### Paso 4 — Técnico: atención y cierre técnico (1 min)
1. Entrar como `tecnico1.demo@demo.test`.
2. Abrir su ticket asignado: comentar, pasar a **En Proceso** y luego a **Resuelto** escribiendo la **solución aplicada** (puede usar «Copiar a solución aplicada»).
3. Señalar que el Técnico asignado puede aplicar sugerencias RAG en un ticket no cerrado, pero no asignar, editar campos ni eliminar.
4. Verificar que no puede abrir tickets de otro técnico.

### Paso 5 — Solicitante: cierre (30 s)
1. Volver a `docente.demo@demo.test`, abrir el ticket **Resuelto** y cerrarlo.
2. Comprobar que un ticket **Cerrado** bloquea comentarios, generación, decisión y aplicación de sugerencias.

### Paso 6 — Administrador: usuarios, servicios, auditoría y bitácora RAG (1 min, opcional en versión corta)
1. Entrar como `admin.demo@demo.test`.
2. `/admin/usuarios`: mostrar creación/edición/activación de usuario y roles; mencionar la protección del último administrador activo.
3. `/admin/servicios`: mostrar alta/edición/activación de un servicio del catálogo.
4. `/admin/auditoria`: filtrar por acción `APLICAR_SUGERENCIAS_RAG`, `IMPORTAR_DOCUMENTO_KB` o por ticket; abrir el detalle.
5. `/rag/evaluaciones`: mostrar la bitácora con método, modelo, estado, tokens, latencia y decisión.

### Paso 7 — Seguridad visible (30 s)
1. Cerrar sesión y entrar como `docente.demo@demo.test`; intentar abrir `/admin` → **HTTP 403**.
2. Intentar abrir la URL de un ticket de otro usuario → **HTTP 403** sin cambios ni auditoría.
3. Señalar la evidencia: `SeguridadMatrizTest` (9 pruebas), CSRF real **HTTP 419**, E2E de 17 pasos sin errores JavaScript.

### Paso 8 — Evidencia experimental y cierre (1 min, opcional)
1. Abrir `06_Investigacion/articulo.pdf` (o `resultados/README.md`).
2. Resumir: 9 casos × 3 métodos = 27 filas; 24 exitosas y 3 errores; `Asistente_RAG` y `Recuperacion_KB` 9/9 en servicio/categoría, R@5 = 1,000, P@5 = 0,267, latencia mediana 7 278 ms frente a 52 ms de recuperación pura; `LLM_Sin_Contexto` 6/9 por fallos del proveedor y 6/6 en sus respuestas válidas; prioridad 22,2 % y 0 %.
3. Declarar con honestidad: n = 9, un modelo efectivo, intervalos amplios, sin notas humanas reales (cuadernillo ciego de 24 ítems listo) y cuota gratuita de 20 solicitudes/día/modelo. No se afirma superioridad estadística del RAG.
4. Cerrar con: 219 pruebas / 1769 aserciones, E2E `resultado: ok` (90 613 ms, CSP corregida), validación 6/6, base portable (`script_sql.sql` y `dump.sql`), sitio público verificado en login/dashboard (`https://u3-helpdeskrag.infinityfree.me/login`), entrega limpia en `Entregas/U3` y `Respaldos/despliegue/HelpDesRAG_ENTREGA_LIMPIA.zip`.
5. Si se pregunta por Turnitin: indicar que el docente lo exceptuó y que el punto de rúbrica se otorga a favor; no existe comprobante porque no se requirió. Si se pregunta por API REST: la aplicación es MVC web y no expone API REST, por lo que no aplica.

## 3. Frases clave para la sustentación

- «La IA propone, la persona decide y el sistema audita; aplicar sugerencias es una acción explícita y validada.»
- «Si Gemini falla, la evaluación queda en error y el error cuenta en las métricas; no inventamos respuestas ni notas humanas.»
- «La recuperación pura responde en 52 ms y encontró todos los artículos relevantes en el top 5; el RAG añade redacción y razonamiento, pero también latencia y dependencia del proveedor.»
- «Los resultados son exploratorios y así se reportan: n = 9, cuota gratuita e intervalos de confianza amplios.»

## 4. Qué no hacer durante la demo

- No abrir `.env` ni mostrar la API key, tokens de sesión o `storage/app/private`.
- No mostrar ni dictar las contraseñas de `IMPORTANTE.txt` en la demo pública.
- No ejecutar `migrate:fresh` sobre `helpdesk_rag_eval_db` si se quiere conservar la base del experimento.
- No presentar la corrida `gemini-helium` como resultados de calidad: es evidencia de incidencia (16/30 exitosas).
- No mencionar k6 como parte de U3 ni abrir `AUDITORIA_K6` como si fuera evidencia nueva.
- No afirmar que el RAG es estadísticamente superior al LLM sin contexto.
