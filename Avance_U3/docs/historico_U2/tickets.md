# Gestión de tickets — Avance U2

> **Documento histórico — Avance U2 (Semana 11).** El estado vigente de seguridad y permisos está en [`../seguridad.md`](../seguridad.md) y la trazabilidad en [`../trazabilidad.md`](../trazabilidad.md).

## Alcance

Módulo M3 del Avance U2. Implementa el ciclo de vida completo de un ticket de soporte sobre las tablas creadas en M1:

- registro de incidencias por parte del solicitante;
- consulta y búsqueda con filtros;
- asignación de técnico y prioridad por Supervisor o Administrador;
- avance del estado por parte del técnico asignado;
- cierre del ticket por parte del solicitante;
- comentarios de seguimiento e historial de estados;
- carga y descarga protegida de evidencias.

No se modificó el esquema de base de datos en este módulo. Se reutilizan `tickets`, `ticket_historial`, `ticket_seguimiento`, `ticket_evidencias` y `auditoria`.

## Roles y visibilidad

| Acción | Solicitante | Supervisor | Técnico | Administrador |
|---|---|:---:|:---:|:---:|
| Ver bandeja | Solo sus tickets | Todos | Solo asignados | Todos |
| Registrar ticket | Sí | Sí | Sí | Sí |
| Editar ticket | Solo propio y en estado Abierto | No | No | Cualquiera |
| Asignar técnico | No | Sí | No | Sí |
| Avanzar estado | Solo cerrar un ticket Resuelto | Sí | Solo sus asignados | Sí |
| Comentar | Sí, si participa | Sí | Sí, si está asignado | Sí |
| Eliminar ticket | No | No | No | Sí |
| Descargar evidencias | Sí, si participa | Sí | Sí, si está asignado | Sí |

La visibilidad se aplica en dos capas:

1. **Consulta:** `Ticket::scopeVisiblesPara()` limita la bandeja y el dashboard según el rol.
2. **Acción:** `TicketPolicy` valida cada operación con `$this->authorize(...)`.

Un usuario que conoce el ID de un ticket ajeno recibe HTTP **403** al intentar abrirlo o descargar sus evidencias.

## Flujo de estados

```text
Abierto (1) ──asignación──> Asignado (2) ──técnico──> En Proceso (3)
                                                         │
                                                         └──técnico──> Resuelto (4)
                                                                          │
                                                                          └──solicitante──> Cerrado (5)
```

Reglas aplicadas en `TicketPolicy::updateStatus()`:

- El estado no puede repetirse.
- Un ticket **Cerrado** no admite más cambios.
- No se puede volver manualmente a **Abierto**.
- Los estados Asignado, En Proceso, Resuelto y Cerrado exigen un técnico asignado.
- El **Técnico** solo puede mover sus propios tickets: `Asignado → En Proceso` y `En Proceso → Resuelto`.
- El **Solicitante** solo puede mover su propio ticket de `Resuelto → Cerrado`.
- **Supervisor** y **Administrador** pueden aplicar las transiciones válidas.
- Para pasar a **Resuelto** se exige `solucion_aplicada`.

Cada cambio genera:

- una fila en `ticket_historial` con estado anterior, estado nuevo, responsable y observación;
- un evento en `auditoria` con la acción `CAMBIO_ESTADO`;
- un registro de seguimiento cuando se agrega o modifica el diagnóstico o la solución.

## Asignación

`POST /tickets/{ticket}/asignar` permite a Supervisor y Administrador:

- seleccionar un usuario activo con rol **Técnico**;
- definir la prioridad (Baja, Media, Alta o Crítica);
- registrar una observación opcional.

La operación guarda `id_tecnico_asignado`, `id_supervisor_asignador`, `id_prioridad`, `fecha_asignacion` y cambia el estado de **Abierto** a **Asignado** dentro de una transacción. Si el ticket ya estaba asignado, se reasigna y se registra un seguimiento en lugar de duplicar el historial de estado.

## Registro y validación

`TicketRequest` valida en el servidor:

| Campo | Regla |
|---|---|
| `id_servicio` | Obligatorio, existente y activo en el catálogo |
| `id_categoria` | Obligatoria y debe pertenecer al servicio seleccionado |
| `id_prioridad` | Obligatoria y existente |
| `asunto` | 5 a 180 caracteres |
| `descripcion` | 20 a 5000 caracteres |
| `evidencias` | Máximo 5 archivos |
| `evidencias.*` | JPG, JPEG, PNG, PDF o DOCX; máximo 2 MB cada uno |

Los demás formularios tienen sus propios Form Requests:

- `AssignTicketRequest` — técnico activo, prioridad y observación;
- `UpdateTicketStatusRequest` — estado, diagnóstico, solución y observación;
- `TicketCommentRequest` — comentario de 3 a 2000 caracteres.

El código de ticket se genera como `TKT-YYYY-####` de forma secuencial por año.

## Evidencias

- Se almacenan en el disco privado `local`, bajo `storage/app/private/ticket_evidencias/{id_ticket}`.
- No se sirven desde `public/`; la descarga pasa por la ruta `tickets.evidence.download`.
- La ruta verifica que el usuario pueda ver el ticket y que la evidencia pertenezca a ese ticket.
- Al eliminar un ticket, el Administrador elimina también sus archivos.
- Se guarda nombre original, ruta, extensión y tamaño en KB.

## Rutas del módulo

| Método | Ruta | Nombre | Acceso |
|---|---|---|---|
| GET | `/tickets` | `tickets.index` | Autenticado |
| GET | `/tickets/create` | `tickets.create` | Autenticado |
| POST | `/tickets` | `tickets.store` | Autenticado |
| GET | `/tickets/{ticket}` | `tickets.show` | Política de visibilidad |
| GET | `/tickets/{ticket}/edit` | `tickets.edit` | Propietario en Abierto o Administrador |
| PUT/PATCH | `/tickets/{ticket}` | `tickets.update` | Propietario en Abierto o Administrador |
| DELETE | `/tickets/{ticket}` | `tickets.destroy` | Administrador |
| POST | `/tickets/{ticket}/asignar` | `tickets.assign` | Supervisor o Administrador |
| POST | `/tickets/{ticket}/estado` | `tickets.status` | Política de transición |
| POST | `/tickets/{ticket}/seguimiento` | `tickets.comment` | Participantes |
| GET | `/tickets/{ticket}/evidencias/{evidencia}` | `tickets.evidence.download` | Participantes |

## Interfaz

- **Bandeja (`tickets.index`):** filtros por texto, estado, prioridad y servicio; paginación de 10 registros; indicador del alcance según el rol.
- **Formulario (`tickets._form`):** alta y edición comparten validación, catálogos y carga de evidencias; las categorías se filtran dinámicamente según el servicio.
- **Detalle (`tickets.show`):** descripción, diagnóstico, solución, seguimiento, historial, evidencias y paneles de asignación y cambio de estado según permisos.
- **Dashboard:** enlaces directos al detalle de cada ticket y acceso a la bandeja.

## Asistente RAG en el ticket

El detalle del ticket incluye el panel del asistente implementado en M5. Solo es visible para el Técnico asignado, Supervisores y Administradores. Permite generar una recomendación real con Gemini, revisar las fuentes de la base de conocimiento, copiar la solución al formulario de estado y registrar la decisión del técnico.

Las recomendaciones y sus decisiones quedan en `asistente_rag_evaluaciones` y `asistente_rag_fuentes`. El flujo completo se documenta en [asistente_rag.md](../asistente_rag.md).

## Eventos de auditoría

| Acción | Momento |
|---|---|
| `REGISTRO_TICKET` | Alta de un ticket |
| `ACTUALIZAR_TICKET` | Edición de datos |
| `ASIGNAR_TECNICO` | Asignación o reasignación |
| `CAMBIO_ESTADO` | Transición de estado |
| `AGREGAR_SEGUIMIENTO` | Comentario de seguimiento |
| `ELIMINAR_TICKET` | Eliminación por Administrador |

## Pruebas ejecutadas

Archivo: `tests/Feature/TicketManagementTest.php`.

- Acceso de invitados y redirección al login.
- Registro de ticket y generación del código.
- Validación de campos obligatorios, categoría por servicio y tipo de evidencia.
- Almacenamiento de evidencias en el disco privado.
- Visibilidad por rol: solicitante, técnico, supervisor y administrador.
- Bloqueo de acceso a tickets ajenos.
- Asignación de técnico y registro de historial y auditoría.
- Prohibición de asignación para técnicos.
- Transiciones `Asignado → En Proceso → Resuelto`.
- Exigencia de solución para resolver.
- Prohibición de modificar tickets no asignados.
- Cierre por el solicitante y bloqueo de cierres inválidos.
- Edición permitida solo al propietario en Abierto y al Administrador.
- Eliminación exclusiva del Administrador y borrado de archivos.
- Comentarios de participantes y bloqueo de usuarios ajenos.
- Descarga de evidencias restringida.
- Historial inicial del ticket.

Resultado verificado: **26 pruebas aprobadas, 104 aserciones**.

Suite completa del proyecto: **44 pruebas aprobadas, 179 aserciones**.

## Archivos principales

- `app/Http/Controllers/TicketController.php`
- `app/Policies/TicketPolicy.php`
- `app/Http/Requests/TicketRequest.php`
- `app/Http/Requests/AssignTicketRequest.php`
- `app/Http/Requests/UpdateTicketStatusRequest.php`
- `app/Http/Requests/TicketCommentRequest.php`
- `app/Models/Ticket.php`
- `app/Models/TicketEvidencia.php`
- `resources/views/tickets/index.blade.php`
- `resources/views/tickets/_form.blade.php`
- `resources/views/tickets/create.blade.php`
- `resources/views/tickets/edit.blade.php`
- `resources/views/tickets/show.blade.php`
- `database/seeders/CatalogoSeeder.php`
- `tests/Feature/TicketManagementTest.php`
