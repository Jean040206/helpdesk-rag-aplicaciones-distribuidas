# Manual de usuario — HelpDesk RAG (Avance U3)

**Proyecto:** HelpDesk RAG — Plataforma web para gestión inteligente de tickets y soporte TI  
**Grupo:** 02 — Aplicaciones Distribuidas I  
**Árbol de trabajo:** `GRUPO_02/Avance_U3` (rama local `u3`)  
**Entorno local:** `http://127.0.0.1:8000`  
**Sitio público:** `https://u3-helpdeskrag.infinityfree.me/login`  
**Datos:** sintéticos en local; en el sitio público las cuentas de evaluación están en `PRODUCTO/IMPORTANTE.txt` (privado, fuera de la entrega)  
**Fecha de actualización:** 25/12/2026

> **Nota sobre versiones:** este manual describe `Avance_U3`, que incluye las funcionalidades incorporadas en U3 (dashboard por servicio, administración de usuarios y servicios, auditoría filtrable, importación de manuales PDF/MD, aplicación de sugerencias RAG y bitácora RAG). La copia desplegada `GRUPO_02/HelpDesRAG/htdocs/` corresponde a un despliegue anterior protegido y no se actualizó en este avance; no debe modificarse sin respaldo y aprobación explícita (`docs/00_politica_entregables.md`). El sitio público U3 verificado es `https://u3-helpdeskrag.infinityfree.me/login` (ver sección 1).

## 1. Antes de empezar

1. Iniciar MySQL/MariaDB desde XAMPP (el proyecto usa MariaDB 10.11.16 en `127.0.0.1:3306`).
2. En la carpeta `GRUPO_02/Avance_U3`, ejecutar `php artisan serve`.
3. Abrir `http://127.0.0.1:8000` en el navegador.
4. Usar una de las cuentas de demostración. La contraseña común es `123456`.

| Rol | Correo | Código | Uso recomendado |
|---|---|---|---|
| Solicitante | `docente.demo@demo.test` | DOC-2026-01 | Registrar y seguir tickets propios |
| Solicitante | `registro.demo@demo.test` | ADM-2026-02 | Segundo solicitante para probar visibilidad entre usuarios |
| Supervisor | `supervisor.demo@demo.test` | SUP-2026-01 | Asignar, priorizar, supervisar y gestionar conocimiento |
| Técnico | `tecnico1.demo@demo.test` | TEC-2026-01 | Atender los tickets asignados y usar el asistente RAG |
| Técnico | `tecnico2.demo@demo.test` | TEC-2026-02 | Segundo técnico para probar asignaciones y accesos |
| Administrador | `admin.demo@demo.test` | ADM-2026-99 | Acceso completo, administración de usuarios/servicios y auditoría |

En la pantalla de login, los botones de **Cuentas de demostración** completan el formulario automáticamente. Este listado solo aparece en entornos local/testing; en producción no se muestra.

> Todos los datos son ficticios. No ingresar datos personales reales ni contraseñas en tickets o descripciones, porque el contenido del ticket puede enviarse a Gemini al generar una recomendación.

### 1.1 Uso del sitio público

El Avance U3 está publicado en **`https://u3-helpdeskrag.infinityfree.me/login`**. Para evaluar el sitio público, use las cuentas por rol de `PRODUCTO/IMPORTANTE.txt` (documento privado que no forma parte de la entrega): Administrador, Supervisor TI, Técnico 1, Técnico 2, Solicitante docente y Solicitante registro. Sus contraseñas no se reproducen en este manual ni en capturas. El 25/12/2026 se verificaron el inicio de sesión de Administrador y el dashboard con 0 errores JavaScript; los flujos de escritura y los demás roles están verificados en el entorno local (suite y E2E), no en producción. No ejecute pruebas destructivas en el sitio público.

## 2. Inicio de sesión

1. Ingresar correo y contraseña.
2. Pulsar **Ingresar al Sistema**.
3. El sistema muestra el dashboard correspondiente al rol.
4. Para salir, usar **Cerrar sesión** en la barra lateral (se envía por `POST` con protección CSRF).

Si la cuenta está inactiva o las credenciales son incorrectas, el acceso se rechaza. Después de cinco intentos fallidos en un minuto se aplica un bloqueo temporal. Si un administrador desactiva una cuenta mientras tiene sesión abierta, la siguiente petición cierra la sesión y registra el evento en auditoría.

![Pantalla de login](capturas_u3/login.png)

## 3. Navegación y dashboard

El menú lateral muestra las opciones permitidas según el rol:

- **Inicio / Dashboard** (todos).
- **Nuevo Ticket** y **Tickets** (todos los usuarios autenticados).
- **Base Conocimiento** (Técnico, Supervisor y Administrador).
- **Evaluaciones RAG** (Supervisor y Administrador).
- **Usuarios y Roles**, **Catálogo de Servicios** y **Auditoría** (solo Administrador).

Cada usuario ve en la barra lateral su nombre, rol y código institucional.

El dashboard presenta:

- Indicadores generales: **TOTAL TICKETS**, **ABIERTOS**, **EN ATENCIÓN** y **RESUELTOS O CERRADOS**.
- La tabla **Tickets por servicio**, con código, servicio, cantidad de tickets, abiertos, barra de distribución y la etiqueta de tickets visibles según el alcance del usuario. Esta agrupación agregada es la novedad RF07 de U3.
- La lista **Últimas incidencias registradas**, con el botón **Abrir** y el enlace **Ver bandeja completa**.
- Un panel lateral de tarjetas que depende del rol:
  - **Técnico:** tarjeta **Base de conocimiento** (artículos activos) con el botón **Consultar base de conocimiento**.
  - **Supervisor:** tarjetas de **Base de conocimiento** y **Asistente RAG** (recomendaciones evaluadas y aceptadas).
  - **Administrador:** las anteriores más **Administración** (usuarios registrados) con **Revisar usuarios y roles**.
  - **Solicitante:** no ve el panel lateral de métricas.

Las métricas y listados respetan el alcance de visibilidad: el Solicitante ve solo sus tickets, el Técnico los asignados y Supervisor/Administrador el total.

![Dashboard](capturas_u3/dashboard.png)

## 4. Rol Solicitante

### 4.1 Registrar un ticket

1. Ir a **Nuevo Ticket**.
2. Seleccionar **Servicio afectado** y **Categoría**. La categoría debe corresponder al servicio elegido; el servidor rechaza combinaciones que no coincidan.
3. Elegir la **Prioridad** (Baja: 48 h de SLA; Media: 24 h; Alta: 8 h; Crítica: 2 h).
4. El campo **Estado** es solo lectura y muestra **Abierto** al crear.
5. Escribir un **Asunto** (entre 5 y 180 caracteres) y una **Descripción** (entre 20 y 5000 caracteres). El formulario advierte: “No incluya contraseñas ni datos sensibles.”
6. Adjuntar opcionalmente hasta 5 **Evidencias** de máximo 2 MB cada una. Se aceptan JPG/JPEG, PNG, PDF y DOCX (la ayuda del formulario menciona JPG, PNG, PDF o DOCX; JPEG también es válido).
7. Pulsar **Registrar ticket**.

El sistema genera un código `TKT-AAAA-NNNN`, asigna el estado **Abierto**, registra el primer evento del historial y guarda la auditoría dentro de una transacción.

![Formulario de nuevo ticket](capturas_u3/ticket_nuevo.png)

### 4.2 Consultar y seguir un ticket

1. Ir a **Tickets**; se muestra la bandeja con el alcance indicado para el rol.
2. Usar la búsqueda por código o asunto y los filtros de estado, prioridad y servicio; pulsar **Filtrar** para aplicar.
3. Abrir un ticket con **Abrir**.
4. Revisar la descripción, las evidencias disponibles (botón de descarga), el seguimiento y el historial de estados.
5. En **Agregar seguimiento**, escribir un comentario (máximo 2000 caracteres) y pulsar **Publicar comentario**.
6. Mientras el ticket esté **Abierto**, el Solicitante propietario puede usar **Editar** para corregir los datos del ticket.
7. Cuando el ticket esté **Resuelto**, en la sección **Actualizar estado** se habilita el cierre; confirmar el texto de cierre y pulsar **Confirmar cambio**.

El Solicitante solo ve sus propios tickets y no puede asignar técnicos, cambiar estados distintos del cierre de un ticket resuelto, eliminar tickets, usar el asistente RAG ni acceder a la base de conocimiento o a la administración.

![Bandeja de tickets](capturas_u3/tickets_bandeja.png)

![Detalle del ticket](capturas_u3/ticket_detalle.png)

## 5. Rol Técnico

### 5.1 Atender un ticket

1. Abrir **Tickets**; aparecen los tickets asignados al técnico.
2. Abrir el ticket y revisar la descripción, las evidencias y el seguimiento.
3. En **Actualizar estado**, elegir **En Proceso** y, si corresponde, registrar el **Diagnóstico técnico**; confirmar con **Confirmar cambio**.
4. Publicar avances en **Agregar seguimiento**.
5. Al terminar, escribir la **Solución aplicada** (máximo 5000 caracteres) y cambiar el estado a **Resuelto**; la solución es obligatoria para resolver.
6. El cierre final lo realiza el Solicitante sobre el ticket resuelto (Supervisor y Administrador también pueden cerrarlo).

Reglas del flujo: el Técnico asignado solo puede avanzar de **Asignado** a **En Proceso** y de **En Proceso** a **Resuelto** (sin saltos ni retrocesos); no puede editar los campos del ticket, asignar técnicos ni eliminar. Un ticket **Cerrado** no se reabre y bloquea comentarios y acciones RAG.

### 5.2 Generar una recomendación con el asistente RAG

1. Abrir un ticket asignado que no esté **Cerrado**.
2. En la tarjeta **Asistente RAG**, pulsar **Generar recomendación** (o **Regenerar recomendación** si ya existía una). La generación está limitada a 6 solicitudes por minuto por usuario.
3. Esperar la respuesta del modelo. Se muestran:
   - estado de la evaluación (recomendación generada o error), decisión, proveedor y modelo, fecha, duración y tokens;
   - confianza declarada por el modelo;
   - **Categoría sugerida**, **Prioridad sugerida** y **Servicio sugerido**;
   - **Posible causa** y **Solución recomendada**;
   - **Fuentes recuperadas de la base de conocimiento** (artículo, score y fragmento), con enlace al artículo cuando el usuario tiene permiso para verlo.
4. Si el botón aparece deshabilitado con el aviso “Configure `GEMINI_API_KEY` en el archivo `.env` para habilitar el asistente real. No se generan recomendaciones simuladas.”, el entorno no tiene clave configurada: no se generará una recomendación ficticia.

La evaluación queda registrada de forma persistente con el prompt, la respuesta del proveedor, las fuentes y los datos de la interacción. El botón **Historial** (visible para Supervisor y Administrador) abre la bitácora filtrada por el código del ticket.

![Panel RAG del ticket](capturas_u3/ticket_panel_rag.png)

### 5.3 Decidir la recomendación

En la tarjeta **Asistente RAG**, cuando la última evaluación está **Exitosa** y **Pendiente**, el Técnico asignado (o Supervisor/Administrador) ve el formulario **Decisión del técnico**:

1. Elegir **Aceptar**, **Modificar** o **Descartar**.
   - **Aceptar:** conserva la solución recomendada.
   - **Modificar:** exige escribir la **Solución final del técnico** (máximo 10 000 caracteres).
   - **Descartar:** exige un **Comentario de la decisión** (máximo 2000 caracteres).
2. Pulsar **Guardar decisión**.

La decisión queda registrada con fecha, evaluador, solución final y comentario; se audita como `DECISION_RAG`. Una decisión ya registrada no se puede cambiar. Las evaluaciones con estado **error** no permiten decidir. El botón **Copiar a solución aplicada** traslada el texto de la solución recomendada al campo **Solución aplicada** del formulario de cambio de estado, para que el técnico pueda revisarlo antes de guardar.

### 5.4 Aplicar las sugerencias al ticket

Si la evaluación es **Exitosa**, la decisión no es **Descartada** y existen sugerencias de servicio, categoría o prioridad, aparece el botón **Aplicar sugerencias al ticket** (el Técnico asignado puede usarlo en su ticket no cerrado, igual que Supervisor y Administrador):

- El sistema valida que el servicio sugerido exista y esté activo, que la categoría pertenezca a ese servicio y que la prioridad exista.
- Si la clasificación del ticket cambia, se actualiza y se registra `APLICAR_SUGERENCIAS_RAG` en auditoría.
- Si el ticket ya tenía esa clasificación, se informa “El ticket ya tiene aplicada la clasificación sugerida.”
- La acción se confirma antes de enviarse y no requiere que la decisión esté en estado Aceptada (basta con que no esté Descartada).

### 5.5 Métodos de IA registrados

El sistema registra el método de IA en cada evaluación:

| Método | Qué hace | Dónde se usa |
|---|---|---|
| `Asistente_RAG` | Recupera hasta 5 artículos activos de la base de conocimiento y genera una recomendación con Gemini. | Es el método predeterminado y el único que se ejecuta desde la pantalla del ticket. |
| `LLM_Sin_Contexto` | Genera una recomendación con el modelo sin recuperar artículos de la base de conocimiento. | Solo se ejecuta en el experimento comparativo con `php artisan rag:experiment` (ver manual técnico); no se elige desde la pantalla del ticket. |
| `Recuperacion_KB` | Solo recupera artículos de la base de conocimiento, sin invocar al modelo; no sugiere prioridad. | Solo en el experimento comparativo con `php artisan rag:experiment`. |

La pantalla del ticket no ofrece un selector de método: el formulario de generación no envía `metodo_ia`, por lo que la ruta aplica el valor predeterminado `Asistente_RAG`.

### 5.6 Consultar la base de conocimiento

1. Ir a **Base Conocimiento**.
2. Buscar por texto y filtrar por servicio, categoría, tipo de documento y estado (el Técnico solo ve artículos activos).
3. Abrir un artículo para leer **Síntomas o problema** y **Pasos de solución**.
4. Si el artículo tiene **Documento original**, revisar nombre, formato, tamaño y hash abreviado, y usar **Descargar archivo original** (descarga autorizada desde almacenamiento privado).

El Técnico puede consultar y descargar artículos activos, pero no crear, editar, eliminar ni importar manuales.

## 6. Rol Supervisor

### 6.1 Dashboard y supervisión

El Supervisor ve el dashboard global con los indicadores, la tabla **Tickets por servicio** y las tarjetas de **Base de conocimiento** y **Asistente RAG**. Puede abrir todos los tickets y consultar la bitácora global de evaluaciones.

### 6.2 Asignar y priorizar

1. Abrir **Tickets** y localizar la incidencia.
2. En **Asignación y prioridad**, elegir un **Técnico responsable** (solo se listan usuarios activos con rol Técnico) y la **Prioridad con SLA**.
3. Escribir opcionalmente una **Observación** (máximo 255 caracteres).
4. Pulsar **Guardar asignación**.

Si el ticket estaba **Abierto**, pasa a **Asignado** y se registra el cambio en el historial. Si ya tenía otro estado distinto de Resuelto/Cerrado, se reasigna y se agrega un comentario de seguimiento. No se puede asignar un ticket **Resuelto** o **Cerrado**. La acción se audita como `ASIGNAR_TECNICO`.

### 6.3 Supervisar el flujo de estados

En **Actualizar estado** se muestran los estados disponibles según el rol y el estado actual. Supervisor y Administrador pueden gestionar las transiciones sin reabrir tickets cerrados; para pasar a estados que implican atención (Asignado, En Proceso, Resuelto, Cerrado) debe existir un técnico asignado. La solución aplicada es obligatoria para **Resuelto**. Cada cambio guarda historial, seguimiento cuando corresponde y auditoría `CAMBIO_ESTADO`.

### 6.4 Gestionar la base de conocimiento

1. Ir a **Base Conocimiento**.
2. Pulsar **Nuevo artículo** para crear uno con servicio, categoría, tipo de documento (`Manual`, `Procedimiento`, `FAQ`, `Solución anterior`, `Documentación técnica`), título, síntomas, pasos de solución y palabras clave.
3. Usar **Editar** para modificar un artículo o cambiar su estado; los artículos inactivos no se usan como contexto del RAG.
4. **Eliminar** solo está disponible si el artículo no tiene evaluaciones RAG asociadas; si las tiene, el sistema pide **desactivarlo** en lugar de eliminarlo.

![Base de conocimiento](capturas_u3/base_conocimiento.png)

### 6.5 Importar un manual (PDF o Markdown)

1. En **Base Conocimiento**, pulsar **Importar manual (PDF/MD)**.
2. Completar:
   - **Archivo:** PDF con texto seleccionable o Markdown (`.md`). Tamaño máximo 5 MB. Un PDF escaneado sin texto seleccionable no se puede importar porque no hay OCR.
   - **Título base del manual** (opcional, máximo 150 caracteres).
   - **Palabras clave** (opcional, máximo 200 caracteres).
   - **Clasificación inicial:** servicio, categoría y tipo de documento.
3. Pulsar **Extraer texto y previsualizar**. El `.md` se divide por encabezados `##` y el PDF por párrafos; si se generan más de 30 fragmentos, el sistema pide dividir el archivo.
4. En **Vista previa de importación**, revisar y editar los fragmentos (título entre 3 y 180 caracteres; contenido entre 20 y 9000), los síntomas o problema (20–5000), las palabras clave (3–200) y la clasificación.
5. Pulsar **Confirmar importación** para crear un artículo activo por fragmento (códigos `KB-AAAA-NNN`), guardar el original en almacenamiento privado con hash SHA-256 y registrar `IMPORTAR_DOCUMENTO_KB`; o **Cancelar y descartar** / **Cargar otro documento** para volver.

El contenido importado queda disponible de inmediato para la búsqueda y el asistente RAG. El artículo muestra el **Documento original** y permite **Descargar archivo original** a usuarios autorizados.

Al elegir el servicio, el selector de **Categoría** se filtra automáticamente para mostrar solo las categorías de ese servicio (el filtro se carga desde `public/assets/js/kb-importar.js`, compatible con la CSP). El servidor valida igualmente la pertenencia categoría–servicio y rechaza una combinación inválida.

![Detalle de artículo de conocimiento](capturas_u3/kb_detalle.png)

### 6.6 Generar, decidir y aplicar RAG

Como Supervisor, puede generar recomendaciones, decidir (Aceptar/Modificar/Descartar), aplicar sugerencias y cerrar tickets desde el detalle de cualquier ticket no cerrado. El procedimiento es el mismo descrito en las secciones 5.2 a 5.4.

### 6.7 Revisar la bitácora RAG

1. Ir a **Evaluaciones RAG**. Este acceso es exclusivo de Supervisor y Administrador; el Técnico solo puede abrir el detalle de las evaluaciones de sus tickets desde el ticket.
2. Filtrar por texto (código de ticket, asunto o modelo; máximo 100 caracteres), **Estado** (Todos, Exitosa, Error) y **Decisión** (Todas, Pendiente, Aceptada, Modificada, Descartada).
3. Revisar la tabla: fecha con duración, ticket, modelo/proveedor/método, estado, confianza, decisión, evaluador y número de fuentes.
4. Pulsar **Ver** para abrir el detalle: recomendación, fuentes recuperadas, trazabilidad técnica (prompt enviado, respuesta estructurada y respuesta cruda del proveedor), datos de la interacción (proveedor, modelo, método, fecha, latencia, tokens, confianza, dato sintético) y decisión del técnico.

Las evaluaciones exitosas y fallidas se conservan. Las fallidas muestran el error y no permiten decisión.

![Bitácora de evaluaciones RAG](capturas_u3/rag_evaluaciones.png)

![Detalle de evaluación RAG exitosa](capturas_u3/rag_detalle_exitosa.png)

![Detalle de evaluación RAG con error](capturas_u3/rag_detalle_error.png)

## 7. Rol Administrador

El Administrador puede realizar las mismas acciones que el Supervisor sobre tickets, base de conocimiento, RAG y bitácora, además de:

- editar cualquier ticket;
- eliminar tickets (junto con sus evidencias);
- acceder a todas las métricas del dashboard;
- administrar usuarios y el catálogo de servicios;
- consultar la auditoría del sistema.

### 7.1 Panel de usuarios y roles

1. Ir a **Usuarios y Roles** (`/admin`).
2. Revisar las tarjetas por rol con su conteo y descripción, y la tabla **Cuentas registradas** (código, nombre completo y especialidad, correo institucional, dependencia/oficina, rol, estado y acciones).
3. Pulsar **Nuevo usuario** y completar: nombre completo, código institucional, correo electrónico, rol, dependencia/oficina, especialidad TI (opcional), contraseña y confirmación (mínimo 8, máximo 100 caracteres).
4. En **Editar** se puede cambiar el rol, los datos o la contraseña (dejar la contraseña vacía para conservarla). El Administrador no puede cambiar su propio rol.
5. El botón de estado activa o desactiva la cuenta. No se puede desactivar la propia cuenta ni desactivar al último administrador activo. La desactivación invalida la sesión del usuario en la siguiente petición.

No existe borrado físico de usuarios: la baja se realiza desactivando la cuenta. Cada alta, edición, activación o desactivación queda auditada (`REGISTRO_USUARIO`, `ACTUALIZACION_USUARIO`, `ACTIVACION_USUARIO`, `DESACTIVACION_USUARIO`).

![Panel de usuarios y roles](capturas_u3/admin_usuarios.png)

### 7.2 Catálogo de servicios

1. Ir a **Catálogo de Servicios** (`/admin/servicios`).
2. Usar los filtros **Buscar** (código, nombre o descripción; máximo 100 caracteres) y **Estado** (Todos, Activos, Inactivos), y pulsar **Filtrar** o **Limpiar**.
3. La tabla muestra código, nombre, descripción, número de categorías, tickets y artículos, estado y acciones.
4. Pulsar **Nuevo servicio** y completar **Código** (hasta 20 caracteres, mayúsculas/números/guiones, por ejemplo `SRV-EJEMPLO`), **Nombre** (único, máximo 100 caracteres), **Descripción** (máximo 255 caracteres) y el interruptor **Servicio activo**.
5. En **Editar** se modifican los datos y el estado. El botón de estado activa o desactiva el servicio. Los servicios inactivos no aparecen al registrar tickets.

No existe borrado físico de servicios. Las acciones se auditan (`REGISTRO_SERVICIO`, `ACTUALIZACION_SERVICIO`, `ACTIVACION_SERVICIO`, `DESACTIVACION_SERVICIO`).

> **Alcance de catálogos:** la interfaz administrativa permite gestionar **servicios** y **usuarios**, pero no incluye una pantalla de alta/edición de **categorías**. Las categorías y su relación con los servicios provienen de las migraciones y seeders.

### 7.3 Auditoría del sistema

1. Ir a **Auditoría** (`/admin/auditoria`).
2. Filtrar por:
   - **Buscar:** descripción, usuario, acción o IP (máximo 100 caracteres);
   - **Módulo** y **Acción**;
   - **Usuario**;
   - **Desde** y **Hasta** con formato `AAAA-MM-DD`.
3. Pulsar **Filtrar** o **Limpiar filtros**.
4. Revisar la tabla con fecha, usuario (nombre/correo), módulo, acción, descripción e IP, ordenada de más reciente a más antigua y paginada de 20 en 20.

La auditoría registra, entre otros, inicios y cierres de sesión, cambios de estado, asignaciones, generación/error/decisión RAG, aplicación de sugerencias, altas y bajas lógicas de usuarios y servicios, e importaciones de manuales. No existe una pantalla separada de detalle de auditoría.

### 7.4 Eliminar un ticket

Desde el detalle de un ticket, el Administrador ve el botón **Eliminar** con confirmación. La eliminación borra el ticket y sus evidencias asociadas y queda auditada (`ELIMINAR_TICKET`). El resto de roles no ve este botón ni puede ejecutar la acción.

## 8. Preguntas frecuentes

**¿Por qué no veo un ticket?**

La visibilidad depende del rol: el Solicitante ve los propios, el Técnico los asignados y Supervisor/Administrador ven todos. Un técnico no asignado recibe 403 aunque conozca la URL del ticket.

**¿Por qué no aparece la tarjeta Asistente RAG?**

Solo se muestra al Técnico asignado, Supervisor y Administrador, y el ticket no debe estar **Cerrado**. El Solicitante nunca ve el panel RAG.

**¿Qué pasa si Gemini falla o no hay clave?**

- Sin `GEMINI_API_KEY`, el botón de generación aparece deshabilitado con un aviso y no se generan recomendaciones simuladas.
- Si el modelo principal responde 404, 503 o 400 por modelo no disponible, el sistema intenta automáticamente el modelo de respaldo configurado (`GEMINI_MODEL_FALLBACK`, por ejemplo `gemini-helium`), siempre que esté configurado y sea distinto del principal.
- En errores 401, 403, 429 (cuota agotada), 500, timeout o respuesta inválida **no** hay respaldo: la evaluación se guarda con estado `error`, se audita el fallo y se muestra el mensaje. Se puede reintentar cuando el servicio o la cuota se recuperen.

**¿Puedo cambiar una decisión ya tomada?**

No. La decisión es definitiva y queda auditada con fecha y evaluador.

**¿Puedo aplicar sugerencias sin aceptar la decisión?**

Sí, siempre que la evaluación sea exitosa, la decisión no sea **Descartada** y existan sugerencias. El botón **Aplicar sugerencias al ticket** aparece para el Técnico asignado, Supervisor y Administrador en tickets no cerrados. Si la decisión es **Descartada**, el botón no se muestra.

**¿Dónde se guardan las evidencias y los documentos importados?**

En el disco privado de Laravel (`storage/app/private`), fuera de `public/`. La descarga pasa por una ruta autorizada; en evidencias se valida la pertenencia al ticket y en documentos de conocimiento se exige permiso de lectura del artículo.

**¿Cómo cierro un ticket?**

El Técnico lo deja en **Resuelto** con la solución aplicada y el Solicitante lo cierra. Supervisor y Administrador también pueden cerrarlo.

**¿Cómo se filtra la categoría al elegir el servicio en la importación?**

El selector de **Categoría** se filtra automáticamente según el servicio elegido mediante `public/assets/js/kb-importar.js`, archivo externo permitido por la CSP. Si no hay categorías para el servicio, se muestra el aviso correspondiente. Si se envía una combinación que no pertenece al servicio, el servidor la rechaza con un error de validación.

**¿Por qué un Técnico no ve artículos inactivos o no ve la bitácora completa?**

El Técnico solo consulta artículos activos y no tiene acceso a `/rag/evaluaciones`; puede abrir el detalle de las evaluaciones de sus propios tickets desde el ticket. La bitácora global es para Supervisor y Administrador.

## 9. Limitaciones de esta versión

- Sin notificaciones por correo (el correo se registra en log local).
- Sin recuperación de contraseña autoservicio ni verificación en dos pasos; la gestión de contraseñas es administrativa.
- Sin alta/edición de categorías desde la interfaz; solo catálogo de servicios y usuarios.
- Sin borrado físico de usuarios ni de servicios (desactivación lógica).
- **Sin API REST:** la aplicación es un monolito MVC con rutas web y no expone API pública ni aplicación móvil; no aplica documentación de endpoints REST.
- Sin OCR: los PDF escaneados sin texto seleccionable deben convertirse antes de importar; tablas y formatos complejos pueden perder estructura.
- Sin análisis antivirus de archivos.
- Sin pruebas de carga formales ni porcentaje de cobertura (sin Xdebug/PCOV).
- Sin integración continua ni repositorio remoto: la rama `u3` es local.
- **Sitio público verificado en alcance acotado:** el 25/12/2026 se probaron login y dashboard de Administrador en `https://u3-helpdeskrag.infinityfree.me/login` con 0 errores JavaScript; no se probaron flujos de escritura ni los demás roles en producción (sí en local mediante suite y E2E).
- Los avisos de dependencias de Composer (73 en 12 paquetes, `composer audit --locked` del 21/12/2026) siguen pendientes de revisión en una rama controlada.

El detalle técnico, las brechas y la matriz de permisos están en [`manual_tecnico.md`](manual_tecnico.md), [`despliegue.md`](despliegue.md), [`seguridad.md`](seguridad.md), [`trazabilidad.md`](trazabilidad.md) y [`pruebas.md`](pruebas.md).
