# ERD y diccionario de datos — Avance U3 (HelpDesk RAG)

**Proyecto:** HelpDesk RAG — Plataforma web para gestión inteligente de tickets y soporte TI
**Curso:** Aplicaciones Distribuidas I — T1
**Grupo:** 02
**Árbol de trabajo:** `GRUPO_02/Avance_U3`
**Base de datos:** `helpdesk_rag_db` (MySQL/MariaDB, InnoDB, `utf8mb4_unicode_ci`); bases dedicadas de prueba, evaluación y E2E descritas en [`base_de_datos.md`](base_de_datos.md)
**Fecha de actualización:** 21/12/2026

Este documento reemplaza y amplía el diseño del Avance U2. Las migraciones de Laravel son la fuente de verdad del esquema. En U3 se añadió la migración `2026_12_20_000008_add_documento_fields_to_base_conocimiento_table`, que agrega seis columnas documentales y un índice a `base_conocimiento`; no se crearon tablas nuevas. El modelo conserva **14 tablas de negocio** más la tabla de infraestructura `migrations` (15 tablas en total). El esquema consolidado está en `database/script_sql.sql` y el respaldo con datos semilla en `database/dump.sql`.

## 1. Resumen del modelo

El modelo conserva las 13 tablas de negocio del Avance U1, añade `asistente_rag_fuentes` (tabla pivote de fuentes recuperadas por cada evaluación RAG, incorporada en U2) y, en U3, amplía `base_conocimiento` para registrar el documento original importado (PDF/Markdown) y agrupar los fragmentos generados. El total es de **14 tablas de negocio** más la tabla de infraestructura `migrations`.

| Grupo | Tablas |
|---|---|
| Catálogos | `roles`, `servicios`, `categorias`, `prioridades`, `estados` |
| Identidad | `usuarios` |
| Operación de soporte | `tickets`, `ticket_evidencias`, `ticket_seguimiento`, `ticket_historial` |
| Conocimiento y RAG | `base_conocimiento`, `asistente_rag_evaluaciones`, `asistente_rag_fuentes` |
| Auditoría | `auditoria` |

## 2. Diagrama entidad-relación

El siguiente diagrama muestra las entidades principales y sus relaciones. Para evitar ruido visual se incluyen los campos clave; el diccionario de la sección 5 contiene todas las columnas.

```mermaid
erDiagram
    ROLES ||--o{ USUARIOS : "id_rol"
    SERVICIOS ||--o{ CATEGORIAS : "id_servicio_default"
    SERVICIOS ||--o{ TICKETS : "id_servicio"
    CATEGORIAS ||--o{ TICKETS : "id_categoria"
    PRIORIDADES ||--o{ TICKETS : "id_prioridad"
    ESTADOS ||--o{ TICKETS : "id_estado"
    USUARIOS ||--o{ TICKETS : "id_solicitante"
    USUARIOS ||--o{ TICKETS : "id_tecnico_asignado"
    USUARIOS ||--o{ TICKETS : "id_supervisor_asignador"
    TICKETS ||--o{ TICKET_EVIDENCIAS : "id_ticket"
    TICKETS ||--o{ TICKET_SEGUIMIENTO : "id_ticket"
    USUARIOS ||--o{ TICKET_SEGUIMIENTO : "id_usuario"
    TICKETS ||--o{ TICKET_HISTORIAL : "id_ticket"
    ESTADOS ||--o{ TICKET_HISTORIAL : "id_estado_anterior"
    ESTADOS ||--o{ TICKET_HISTORIAL : "id_estado_nuevo"
    USUARIOS ||--o{ TICKET_HISTORIAL : "id_usuario_responsable"
    SERVICIOS ||--o{ BASE_CONOCIMIENTO : "id_servicio"
    CATEGORIAS ||--o{ BASE_CONOCIMIENTO : "id_categoria"
    USUARIOS ||--o{ BASE_CONOCIMIENTO : "id_autor"
    TICKETS ||--o{ ASISTENTE_RAG_EVALUACIONES : "id_ticket"
    USUARIOS ||--o{ ASISTENTE_RAG_EVALUACIONES : "id_tecnico_evaluador"
    BASE_CONOCIMIENTO ||--o{ ASISTENTE_RAG_EVALUACIONES : "id_articulo_recuperado"
    ASISTENTE_RAG_EVALUACIONES ||--o{ ASISTENTE_RAG_FUENTES : "id_evaluacion_rag"
    BASE_CONOCIMIENTO ||--o{ ASISTENTE_RAG_FUENTES : "id_articulo"
    USUARIOS ||--o{ AUDITORIA : "id_usuario"

    ROLES {
        int id_rol PK
        varchar nombre UK
    }
    USUARIOS {
        int id_usuario PK
        int id_rol FK
        varchar codigo_institucional UK
        varchar email UK
    }
    SERVICIOS {
        int id_servicio PK
        varchar codigo_servicio UK
        varchar nombre UK
    }
    CATEGORIAS {
        int id_categoria PK
        int id_servicio_default FK
        varchar nombre UK
    }
    PRIORIDADES {
        int id_prioridad PK
        varchar nombre UK
        int sla_horas
    }
    ESTADOS {
        int id_estado PK
        varchar nombre UK
        boolean es_cerrado
    }
    TICKETS {
        int id_ticket PK
        varchar codigo_ticket UK
        int id_solicitante FK
        int id_tecnico_asignado FK
        int id_servicio FK
        int id_categoria FK
        int id_prioridad FK
        int id_estado FK
        varchar asunto
    }
    TICKET_EVIDENCIAS {
        int id_evidencia PK
        int id_ticket FK
        varchar ruta_archivo
    }
    TICKET_SEGUIMIENTO {
        int id_seguimiento PK
        int id_ticket FK
        int id_usuario FK
        text comentario
    }
    TICKET_HISTORIAL {
        int id_historial PK
        int id_ticket FK
        int id_estado_anterior FK
        int id_estado_nuevo FK
        int id_usuario_responsable FK
    }
    BASE_CONOCIMIENTO {
        int id_articulo PK
        varchar codigo_articulo UK
        int id_servicio FK
        int id_categoria FK
        int id_autor FK
        varchar titulo
        boolean activo
        char archivo_hash
        varchar documento_grupo
    }
    ASISTENTE_RAG_EVALUACIONES {
        int id_evaluacion_rag PK
        int id_ticket FK
        int id_tecnico_evaluador FK
        varchar metodo_ia
        varchar estado
        enum decision_tecnico
        boolean es_dato_sintetico
        decimal confianza
    }
    ASISTENTE_RAG_FUENTES {
        int id_fuente PK
        int id_evaluacion_rag FK
        int id_articulo FK
        int posicion
        decimal score
    }
    AUDITORIA {
        int id_auditoria PK
        int id_usuario FK
        varchar modulo
        varchar accion
        timestamp fecha_evento
    }
```

## 3. Relaciones y cardinalidad

| Relación | Cardinalidad | Columna(s) | Regla de negocio |
|---|---|---|---|
| `roles` → `usuarios` | 1 : N | `usuarios.id_rol` | Todo usuario tiene exactamente un rol. |
| `servicios` → `categorias` | 1 : N | `categorias.id_servicio_default` | Una categoría puede tener un servicio por defecto; es nullable. |
| `servicios` → `tickets` | 1 : N | `tickets.id_servicio` | Todo ticket pertenece a un servicio. |
| `categorias` → `tickets` | 1 : N | `tickets.id_categoria` | La categoría debe corresponder al servicio elegido (validación de aplicación). |
| `prioridades` → `tickets` | 1 : N | `tickets.id_prioridad` | Prioridad inicial y prioridad de asignación. |
| `estados` → `tickets` | 1 : N | `tickets.id_estado` | Estado actual; el histórico se conserva aparte. |
| `usuarios` → `tickets` (solicitante) | 1 : N | `tickets.id_solicitante` | Obligatorio. Un usuario puede registrar varios tickets. |
| `usuarios` → `tickets` (técnico) | 1 : N | `tickets.id_tecnico_asignado` | Opcional hasta la asignación. |
| `usuarios` → `tickets` (supervisor) | 1 : N | `tickets.id_supervisor_asignador` | Opcional; registra quién asignó. |
| `tickets` → `ticket_evidencias` | 1 : N | `ticket_evidencias.id_ticket` | Hasta 5 archivos por alta; borrado en cascada. |
| `tickets` → `ticket_seguimiento` | 1 : N | `ticket_seguimiento.id_ticket` | Comentarios, diagnósticos y soluciones. |
| `tickets` → `ticket_historial` | 1 : N | `ticket_historial.id_ticket` | Cada cambio de estado genera un registro. |
| `estados` → `ticket_historial` | 1 : N | `id_estado_anterior`, `id_estado_nuevo` | `id_estado_anterior` es nulo en la creación. |
| `servicios` → `base_conocimiento` | 1 : N | `base_conocimiento.id_servicio` | Clasificación del artículo. |
| `categorias` → `base_conocimiento` | 1 : N | `base_conocimiento.id_categoria` | Debe corresponder al servicio del artículo. |
| `usuarios` → `base_conocimiento` | 1 : N | `base_conocimiento.id_autor` | Autor del artículo. |
| `tickets` → `asistente_rag_evaluaciones` | 1 : N | `asistente_rag_evaluaciones.id_ticket` | Cada generación RAG queda registrada; borrado en cascada. |
| `usuarios` → `asistente_rag_evaluaciones` | 1 : N | `id_tecnico_evaluador` | Opcional; se conserva la evaluación si el usuario se elimina. |
| `base_conocimiento` → `asistente_rag_evaluaciones` | 1 : N | `id_articulo_recuperado` | Artículo principal; nullable y `ON DELETE SET NULL`. |
| `asistente_rag_evaluaciones` → `asistente_rag_fuentes` | 1 : N | `asistente_rag_fuentes.id_evaluacion_rag` | Fuentes recuperadas, máximo 5 por evaluación. |
| `base_conocimiento` → `asistente_rag_fuentes` | 1 : N | `asistente_rag_fuentes.id_articulo` | Borrado en cascada si se elimina el artículo. |
| `usuarios` → `auditoria` | 1 : N | `auditoria.id_usuario` | `ON DELETE SET NULL` para conservar el evento. |

U3 no agrega relaciones foráneas ni tablas: las columnas documentales de `base_conocimiento` son atributos opcionales del mismo artículo y `documento_grupo` agrupa lógicamente los fragmentos creados por una misma importación (no es FK). La relación entre un ticket y sus evaluaciones RAG, y entre cada evaluación y sus fuentes, se mantiene como en U2.

## 4. Claves, índices y restricciones

### 4.1 Claves primarias y únicas

| Tabla | Clave primaria | Claves únicas |
|---|---|---|
| `roles` | `id_rol` | `nombre` |
| `servicios` | `id_servicio` | `codigo_servicio`, `nombre` |
| `categorias` | `id_categoria` | `nombre` |
| `prioridades` | `id_prioridad` | `nombre` |
| `estados` | `id_estado` | `nombre` |
| `usuarios` | `id_usuario` | `codigo_institucional`, `email` |
| `tickets` | `id_ticket` | `codigo_ticket` |
| `base_conocimiento` | `id_articulo` | `codigo_articulo` |
| `asistente_rag_evaluaciones` | `id_evaluacion_rag` | — |
| `asistente_rag_fuentes` | `id_fuente` | (`id_evaluacion_rag`, `id_articulo`) |
| `ticket_evidencias` | `id_evidencia` | — |
| `ticket_seguimiento` | `id_seguimiento` | — |
| `ticket_historial` | `id_historial` | — |
| `auditoria` | `id_auditoria` | — |

### 4.2 Índices de búsqueda y desempeño

| Índice | Tabla | Columnas | Tipo | Uso |
|---|---|---|---|---|
| `idx_kb_busqueda_rag` | `base_conocimiento` | `titulo`, `sintomas_problema`, `pasos_solucion`, `palabras_clave` | FULLTEXT | Recuperación del asistente RAG y búsqueda de la KB. En U3 mantiene las mismas 4 columnas; no incluye campos documentales. |
| `idx_kb_documento_grupo` | `base_conocimiento` | `documento_grupo` | BTREE | Agrupa los artículos creados por una misma importación de documento (migración `000008`). |
| `idx_tickets_estado_prioridad` | `tickets` | `id_estado`, `id_prioridad` | BTREE | Filtros de bandeja y dashboard. |
| `idx_tickets_solicitante_fecha` | `tickets` | `id_solicitante`, `fecha_registro` | BTREE | Bandeja del solicitante y últimos tickets. |
| `idx_hist_ticket_fecha` | `ticket_historial` | `id_ticket`, `fecha_cambio` | BTREE | Línea de tiempo del ticket. |
| `idx_rag_ticket_estado` | `asistente_rag_evaluaciones` | `id_ticket`, `estado` | BTREE | Panel RAG del ticket y filtros. |
| `idx_auditoria_modulo_accion` | `auditoria` | `modulo`, `accion` | BTREE | Consultas de auditoría. |
| `idx_auditoria_fecha` | `auditoria` | `fecha_evento` | BTREE | Orden cronológico. |

`asistente_rag_fuentes` tiene además la clave única `uq_rag_fuente_articulo` sobre (`id_evaluacion_rag`, `id_articulo`), que impide duplicar un artículo dentro de una misma evaluación.

### 4.3 Acciones referenciales

| Constraint | Acción al borrar | Justificación |
|---|---|---|
| `fk_usuarios_rol` | `RESTRICT` | No se elimina un rol con usuarios. |
| `fk_categoria_servicio` | `SET NULL` | La categoría puede quedar sin servicio por defecto. |
| `fk_ticket_*` (catálogos y usuarios) | `RESTRICT` | No se borran catálogos o usuarios con tickets. |
| `fk_evidencia_ticket`, `fk_seguimiento_ticket`, `fk_hist_ticket` | `CASCADE` | El detalle no existe sin el ticket. |
| `fk_rag_ticket` | `CASCADE` | Las evaluaciones pertenecen al ticket. |
| `fk_rag_fuente_evaluacion` | `CASCADE` | Las fuentes pertenecen a la evaluación. |
| `fk_rag_fuente_articulo` | `CASCADE` | La fuente no existe sin el artículo; la aplicación impide borrar artículos con RAG. |
| `fk_rag_articulo` | `SET NULL` | Se conserva la evaluación aunque el artículo se elimine. |
| `fk_rag_tecnico` | `SET NULL` | Se conserva la evaluación aunque el usuario se elimine. |
| `fk_auditoria_usuario` | `SET NULL` | La auditoría debe sobrevivir al usuario. |

## 5. Diccionario de datos

Convenciones: `PK` = clave primaria, `FK` = clave foránea, `UK` = clave única. Los tipos se muestran tal como los reporta MariaDB 10.11.16.

### 5.1 `roles`

| Campo | Tipo | Nulo | Clave / Default | Descripción |
|---|---|:---:|---|---|
| `id_rol` | `int unsigned` | No | PK, autoincremental | Identificador del rol. |
| `nombre` | `varchar(50)` | No | UK | Nombre del rol: Solicitante, Supervisor, Tecnico, Administrador. |
| `descripcion` | `varchar(200)` | No | — | Descripción funcional del rol. |

### 5.2 `usuarios`

| Campo | Tipo | Nulo | Clave / Default | Descripción |
|---|---|:---:|---|---|
| `id_usuario` | `int unsigned` | No | PK, autoincremental | Identificador del usuario. |
| `id_rol` | `int unsigned` | No | FK → `roles.id_rol` | Rol asignado. |
| `codigo_institucional` | `varchar(20)` | No | UK | Código institucional visible. |
| `nombre_completo` | `varchar(120)` | No | — | Nombre completo. |
| `email` | `varchar(120)` | No | UK | Correo de acceso. |
| `password_hash` | `varchar(255)` | No | — | Hash bcrypt; nunca se almacena texto plano. |
| `dependencia_oficina` | `varchar(100)` | No | — | Área u oficina del usuario. |
| `especialidad_ti` | `varchar(100)` | Sí | `NULL` | Especialidad del técnico. |
| `activo` | `tinyint(1)` | No | `1` | Habilita el acceso; un usuario inactivo no inicia sesión. |
| `creado_en` | `timestamp` | No | `CURRENT_TIMESTAMP` | Fecha de alta. |
| `remember_token` | `varchar(100)` | Sí | `NULL` | Token de “recordarme” de Laravel. |

### 5.3 `servicios`

| Campo | Tipo | Nulo | Clave / Default | Descripción |
|---|---|:---:|---|---|
| `id_servicio` | `int unsigned` | No | PK, autoincremental | Identificador del servicio. |
| `codigo_servicio` | `varchar(20)` | No | UK | Código corto, por ejemplo `SRV-SIS`. |
| `nombre` | `varchar(100)` | No | UK | Nombre del servicio. |
| `descripcion` | `varchar(255)` | No | — | Alcance del servicio. |
| `activo` | `tinyint(1)` | No | `1` | Disponibilidad del servicio. |

### 5.4 `categorias`

| Campo | Tipo | Nulo | Clave / Default | Descripción |
|---|---|:---:|---|---|
| `id_categoria` | `int unsigned` | No | PK, autoincremental | Identificador de la categoría. |
| `id_servicio_default` | `int unsigned` | Sí | FK → `servicios.id_servicio`, `NULL` | Servicio sugerido por defecto. |
| `nombre` | `varchar(100)` | No | UK | Nombre de la categoría. |
| `descripcion` | `varchar(200)` | No | — | Descripción de la categoría. |

### 5.5 `prioridades`

| Campo | Tipo | Nulo | Clave / Default | Descripción |
|---|---|:---:|---|---|
| `id_prioridad` | `int unsigned` | No | PK, autoincremental | Identificador de la prioridad. |
| `nombre` | `varchar(40)` | No | UK | Baja, Media, Alta o Crítica. |
| `nivel_orden` | `int` | No | — | Orden de urgencia (1 = menor). |
| `sla_horas` | `int` | No | `24` | Horas objetivo de atención. |
| `color_badge` | `varchar(30)` | No | `secondary` | Color Bootstrap para la interfaz. |

### 5.6 `estados`

| Campo | Tipo | Nulo | Clave / Default | Descripción |
|---|---|:---:|---|---|
| `id_estado` | `int unsigned` | No | PK, autoincremental | Identificador del estado. |
| `nombre` | `varchar(40)` | No | UK | Abierto, Asignado, En Proceso, Resuelto o Cerrado. |
| `descripcion` | `varchar(150)` | No | — | Significado del estado. |
| `es_cerrado` | `tinyint(1)` | No | `0` | Indica si el estado es final. |
| `color_badge` | `varchar(30)` | No | `primary` | Color Bootstrap para la interfaz. |

### 5.7 `tickets`

| Campo | Tipo | Nulo | Clave / Default | Descripción |
|---|---|:---:|---|---|
| `id_ticket` | `int unsigned` | No | PK, autoincremental | Identificador del ticket. |
| `codigo_ticket` | `varchar(25)` | No | UK | Código legible `TKT-AAAA-NNNN`. |
| `id_solicitante` | `int unsigned` | No | FK → `usuarios.id_usuario` | Usuario que reporta la incidencia. |
| `id_tecnico_asignado` | `int unsigned` | Sí | FK → `usuarios.id_usuario` | Técnico responsable; nulo mientras no se asigne. |
| `id_supervisor_asignador` | `int unsigned` | Sí | FK → `usuarios.id_usuario` | Supervisor o administrador que asignó. |
| `id_servicio` | `int unsigned` | No | FK → `servicios.id_servicio` | Servicio afectado. |
| `id_categoria` | `int unsigned` | No | FK → `categorias.id_categoria` | Categoría de la incidencia. |
| `id_prioridad` | `int unsigned` | No | FK → `prioridades.id_prioridad` | Prioridad vigente. |
| `id_estado` | `int unsigned` | No | FK → `estados.id_estado`, `1` | Estado actual; inicia en Abierto. |
| `asunto` | `varchar(180)` | No | — | Resumen breve de la incidencia. |
| `descripcion` | `text` | No | — | Detalle reportado por el solicitante. |
| `diagnostico_tecnico` | `text` | Sí | `NULL` | Diagnóstico registrado por el técnico. |
| `solucion_aplicada` | `text` | Sí | `NULL` | Solución aplicada antes de resolver. |
| `fecha_registro` | `timestamp` | No | `CURRENT_TIMESTAMP` | Fecha de creación. |
| `fecha_asignacion` | `datetime` | Sí | `NULL` | Fecha de la primera asignación. |
| `fecha_resolucion` | `datetime` | Sí | `NULL` | Fecha en que pasó a Resuelto. |

### 5.8 `ticket_evidencias`

| Campo | Tipo | Nulo | Clave / Default | Descripción |
|---|---|:---:|---|---|
| `id_evidencia` | `int unsigned` | No | PK, autoincremental | Identificador de la evidencia. |
| `id_ticket` | `int unsigned` | No | FK → `tickets.id_ticket` | Ticket asociado. |
| `nombre_original` | `varchar(180)` | No | — | Nombre original saneado. |
| `ruta_archivo` | `varchar(255)` | No | — | Ruta relativa dentro de `storage/app/private`. |
| `extension` | `varchar(20)` | No | — | Extensión validada (`jpg`, `jpeg`, `png`, `pdf`, `docx`). |
| `tamano_kb` | `int` | No | `0` | Tamaño en kilobytes. |
| `fecha_subida` | `timestamp` | No | `CURRENT_TIMESTAMP` | Fecha de carga. |

### 5.9 `ticket_seguimiento`

| Campo | Tipo | Nulo | Clave / Default | Descripción |
|---|---|:---:|---|---|
| `id_seguimiento` | `int unsigned` | No | PK, autoincremental | Identificador del registro. |
| `id_ticket` | `int unsigned` | No | FK → `tickets.id_ticket` | Ticket asociado. |
| `id_usuario` | `int unsigned` | No | FK → `usuarios.id_usuario` | Autor del comentario o avance. |
| `comentario` | `text` | No | — | Contenido del seguimiento. |
| `tipo_registro` | `enum` | No | `Comentario` | `Comentario`, `Diagnostico` o `Solucion`. |
| `fecha_registro` | `timestamp` | No | `CURRENT_TIMESTAMP` | Fecha del registro. |

### 5.10 `ticket_historial`

| Campo | Tipo | Nulo | Clave / Default | Descripción |
|---|---|:---:|---|---|
| `id_historial` | `int unsigned` | No | PK, autoincremental | Identificador del cambio. |
| `id_ticket` | `int unsigned` | No | FK → `tickets.id_ticket` | Ticket asociado. |
| `id_estado_anterior` | `int unsigned` | Sí | FK → `estados.id_estado`, `NULL` | Estado previo; nulo en la creación. |
| `id_estado_nuevo` | `int unsigned` | No | FK → `estados.id_estado` | Estado resultante. |
| `id_usuario_responsable` | `int unsigned` | No | FK → `usuarios.id_usuario` | Usuario que ejecutó el cambio. |
| `observacion` | `varchar(255)` | No | — | Motivo o nota del cambio. |
| `fecha_cambio` | `timestamp` | No | `CURRENT_TIMESTAMP` | Fecha del cambio. |

### 5.11 `base_conocimiento`

| Campo | Tipo | Nulo | Clave / Default | Descripción |
|---|---|:---:|---|---|
| `id_articulo` | `int unsigned` | No | PK, autoincremental | Identificador del artículo. |
| `codigo_articulo` | `varchar(20)` | No | UK | Código legible `KB-AAAA-NNN`. |
| `id_servicio` | `int unsigned` | No | FK → `servicios.id_servicio` | Servicio al que pertenece. |
| `id_categoria` | `int unsigned` | No | FK → `categorias.id_categoria` | Categoría del artículo. |
| `id_autor` | `int unsigned` | No | FK → `usuarios.id_usuario` | Autor del artículo. |
| `tipo_documento` | `enum` | No | — | `Manual`, `Procedimiento`, `FAQ`, `Solucion_Anterior` o `Doc_Tecnica`. |
| `titulo` | `varchar(180)` | No | — | Título del artículo. |
| `sintomas_problema` | `text` | No | — | Síntomas o problema descrito. |
| `pasos_solucion` | `text` | No | — | Procedimiento de solución. |
| `palabras_clave` | `varchar(200)` | No | — | Términos separados por espacios para búsqueda. |
| `activo` | `tinyint(1)` | No | `1` | Solo los artículos activos se recuperan para RAG. |
| `archivo_original` | `varchar(255)` | Sí | `NULL` | Nombre original del archivo importado (PDF/Markdown). Nulo en artículos creados o editados manualmente. |
| `archivo_ruta` | `varchar(255)` | Sí | `NULL` | Ruta relativa en el disco privado: `documentos_kb/{archivo_hash}.{pdf\|md}`. |
| `archivo_hash` | `char(64)` | Sí | `NULL` | SHA-256 del documento; se verifica al confirmar la importación y forma parte del nombre permanente. |
| `archivo_mime` | `varchar(100)` | Sí | `NULL` | Tipo MIME validado del archivo (PDF o texto/Markdown). |
| `archivo_tamano` | `int unsigned` | Sí | `NULL` | Tamaño del archivo en bytes (máximo de carga: 5120 KB). |
| `documento_grupo` | `varchar(64)` | Sí | `NULL` | UUID del token de importación que agrupa todos los artículos/fragmentos creados desde un mismo documento. |
| `fecha_publicacion` | `timestamp` | No | `CURRENT_TIMESTAMP` | Fecha de publicación. |

Las seis columnas documentales fueron añadidas por la migración `2026_12_20_000008_add_documento_fields_to_base_conocimiento_table` como nullables. Solo `DocumentoKbController` las completa al confirmar una importación; los artículos manuales y los del seeder las dejan en `NULL`. La descarga del documento original (`GET /kb/{articulo}/documento`) comprueba la existencia del archivo en `archivo_ruta`.

### 5.12 `asistente_rag_evaluaciones`

| Campo | Tipo | Nulo | Clave / Default | Descripción |
|---|---|:---:|---|---|
| `id_evaluacion_rag` | `int unsigned` | No | PK, autoincremental | Identificador de la interacción. |
| `id_ticket` | `int unsigned` | No | FK → `tickets.id_ticket` | Ticket evaluado. |
| `id_articulo_recuperado` | `int unsigned` | Sí | FK → `base_conocimiento.id_articulo`, `NULL` | Artículo principal recuperado (primera fuente); nulo si no hubo recuperación. |
| `id_tecnico_evaluador` | `int unsigned` | Sí | FK → `usuarios.id_usuario`, `NULL` | Usuario que generó la evaluación; al registrar la decisión se actualiza con el usuario que valida. |
| `metodo_ia` | `enum` | No | `Asistente_RAG` | `Recuperacion_KB`, `LLM_Sin_Contexto` o `Asistente_RAG` (por defecto en la ruta web). En U3 se persiste también en los experimentos comparativos. |
| `proveedor` | `varchar(40)` | Sí | `NULL` | Proveedor del modelo: `Google` cuando el método usa LLM; `NULL` en `Recuperacion_KB`. |
| `modelo_utilizado` | `varchar(80)` | Sí | `NULL` | Modelo reportado por la API (`modelVersion`) o el configurado si falló la llamada; `NULL` sin LLM. |
| `categoria_sugerida` | `varchar(100)` | Sí | `NULL` | Categoría propuesta por el modelo, o la del artículo principal en `Recuperacion_KB`. |
| `prioridad_sugerida` | `varchar(40)` | Sí | `NULL` | Prioridad propuesta por el modelo; nula en `Recuperacion_KB` y en ejecuciones fallidas. |
| `servicio_sugerido` | `varchar(100)` | Sí | `NULL` | Servicio propuesto, o el del artículo principal en `Recuperacion_KB`. |
| `posible_causa` | `text` | Sí | `NULL` | Causa probable según el contexto (en `Recuperacion_KB`, los síntomas del artículo principal). |
| `solucion_recomendada` | `text` | Sí | `NULL` | Pasos recomendados por el modelo (en `Recuperacion_KB`, `pasos_solucion` del artículo); nula si la generación falla. |
| `decision_tecnico` | `enum` | No | `Pendiente` | `Pendiente`, `Aceptada`, `Modificada` o `Descartada`. Solo cambia una vez desde `Pendiente` tras una evaluación `exitosa`. |
| `solucion_final_tecnico` | `text` | Sí | `NULL` | Solución validada o ajustada por el técnico; en `Aceptada` toma `solucion_recomendada` si no se envía otra. |
| `tiempo_procesamiento_ms` | `int` | No | `0` | Latencia medida de la generación o de la recuperación, en milisegundos. |
| `es_dato_sintetico` | `tinyint(1)` | No | `0` | Marca de dato sintético. Las ejecuciones web operativas quedan en `0`; el ejecutor experimental y `rag:reproducibilidad` trabajan con corridas marcadas en `1`. Los seeders no crean evaluaciones. |
| `prompt_enviado` | `longtext` | Sí | `NULL` | Prompt completo con instrucciones y contexto; nulo en `Recuperacion_KB`. En el experimento usa prompt ciego (sin clasificación actual del ticket). |
| `respuesta_cruda` | `longtext` | Sí | `NULL` | Respuesta original del proveedor; nula sin LLM o si falló antes de responder. |
| `respuesta_estructurada` | `json` | Sí | `NULL` | JSON parseado y validado (`posible_causa` y `solucion_recomendada` obligatorios); nulo en `Recuperacion_KB` y en error. |
| `estado` | `varchar(20)` | No | `pendiente` | `pendiente`, `exitosa` o `error`. Las filas `error` se conservan con su mensaje y sin solución inventada. |
| `error_mensaje` | `text` | Sí | `NULL` | Detalle del error, con la API key sustituida por `[API_KEY_OCULTA]`. |
| `tokens_entrada` | `int` | Sí | `NULL` | Tokens de entrada reportados por el proveedor; `NULL` sin LLM. |
| `tokens_salida` | `int` | Sí | `NULL` | Tokens de salida reportados por el proveedor; `NULL` sin LLM. |
| `parametros` | `json` | Sí | `NULL` | Trazabilidad de la ejecución: `metodo`, `temperatura`, `modelo_configurado`, `modelo_respaldo`, `max_fuentes`, `consulta_recuperacion`, `fuentes_recuperadas` y `clasificacion_actual_en_prompt`. En corridas experimentales incluye `experimento` (`run_id`, `caso_id`, `metodo`, `repeticion`, `intento`, `intentos_maximos`, `prompt_ciego`, `corpus_version`). |
| `confianza` | `decimal(5,2)` | Sí | `NULL` | Confianza declarada, acotada entre 0 y 100; nula en `Recuperacion_KB` o cuando el modelo no la entrega. |
| `fecha_evento` | `timestamp` | No | `CURRENT_TIMESTAMP` | Fecha de la interacción. |
| `fecha_decision` | `timestamp` | Sí | `NULL` | Fecha de la decisión humana. |
| `comentario_tecnico` | `text` | Sí | `NULL` | Justificación de la decisión; obligatoria en `Descartada` según `RagDecisionRequest`. |

> En MariaDB, las columnas `json` se almacenan como `longtext` con validación JSON. Laravel las expone como `array` mediante *casts*.

### 5.13 `asistente_rag_fuentes`

| Campo | Tipo | Nulo | Clave / Default | Descripción |
|---|---|:---:|---|---|
| `id_fuente` | `int unsigned` | No | PK, autoincremental | Identificador de la fuente. |
| `id_evaluacion_rag` | `int unsigned` | No | FK → `asistente_rag_evaluaciones.id_evaluacion_rag` | Evaluación asociada. |
| `id_articulo` | `int unsigned` | No | FK → `base_conocimiento.id_articulo` | Artículo recuperado. |
| `posicion` | `int` | No | — | Orden de relevancia (1 = primero). |
| `score` | `decimal(8,4)` | Sí | `NULL` | Puntaje FULLTEXT. |
| `fragmento` | `text` | Sí | `NULL` | Fragmento de contexto enviado al modelo. |
| `fecha_recuperacion` | `timestamp` | No | `CURRENT_TIMESTAMP` | Fecha de recuperación. |

### 5.14 `auditoria`

| Campo | Tipo | Nulo | Clave / Default | Descripción |
|---|---|:---:|---|---|
| `id_auditoria` | `int unsigned` | No | PK, autoincremental | Identificador del evento. |
| `id_usuario` | `int unsigned` | Sí | FK → `usuarios.id_usuario`, `NULL` | Usuario que ejecutó la acción; nulo si no aplica. |
| `modulo` | `varchar(60)` | No | — | Módulo afectado. |
| `accion` | `varchar(80)` | No | — | Acción registrada, por ejemplo `LOGIN_EXITOSO`. |
| `descripcion_evento` | `text` | No | — | Descripción legible del evento. |
| `ip_origen` | `varchar(45)` | No | `127.0.0.1` | IP de origen (IPv4 o IPv6). |
| `user_agent` | `varchar(255)` | Sí | `NULL` | Agente de usuario, truncado. |
| `fecha_evento` | `timestamp` | No | `CURRENT_TIMESTAMP` | Fecha del evento. |

## 6. Reglas de integridad y negocio

1. **Códigos legibles:** los tickets usan `TKT-AAAA-NNNN` y los artículos `KB-AAAA-NNN`; se generan en el servidor dentro de una transacción.
2. **Estado inicial:** todo ticket nuevo se crea en `Abierto` (`id_estado = 1`).
3. **Flujo de estados:** `Abierto → Asignado → En Proceso → Resuelto → Cerrado`. El técnico solo avanza sus propios tickets y no puede saltar estados. El solicitante solo cierra un ticket resuelto. Supervisor y Administrador pueden corregir el flujo, pero no reabrir un ticket cerrado.
4. **Asignación:** solo Supervisor y Administrador; el técnico debe tener rol `Tecnico` y estar activo. La asignación registra `fecha_asignacion`, cambia el estado a `Asignado` y deja historial y auditoría.
5. **Resolución:** para pasar a `Resuelto` se exige `solucion_aplicada`; se registra `fecha_resolucion`.
6. **Cierre:** un ticket cerrado no admite comentarios, generación RAG ni decisiones RAG.
7. **Categoría coherente:** la categoría debe pertenecer al servicio seleccionado; se valida en `TicketRequest` y `BaseConocimientoRequest`.
8. **Evidencias:** máximo 5 archivos por alta, 2 MB por archivo, extensiones `jpg`, `jpeg`, `png`, `pdf` y `docx`; el nombre se sanea y la ruta se confina al disco privado.
9. **Base de conocimiento:** solo los artículos activos se recuperan para RAG. Un artículo con evaluaciones o fuentes RAG no se elimina; se desactiva.
10. **RAG:** cada generación persiste prompt, respuesta, fuentes, tokens, latencia, modelo y estado. Si falla, se guarda `estado = error` y no se inventa una solución.
11. **Decisión humana:** la recomendación nace `Pendiente`; solo el técnico asignado, Supervisor o Administrador pueden aceptarla, modificarla o descartarla. `Modificada` exige solución final.
12. **Auditoría:** los eventos relevantes se registran en `auditoria`; no se actualizan ni eliminan desde la interfaz.
13. **Borrado de tickets:** solo el Administrador; elimina evidencias físicas y el ticket con su detalle en cascada.
14. **Privacidad:** los datos de demostración son sintéticos; no se almacenan claves API ni contraseñas en claro.

## 7. Normalización

| Forma normal | Cumplimiento | Observación |
|---|---|---|
| 1FN | Cumple en las entidades relacionales | Todos los campos son atómicos. `palabras_clave` es una cadena de búsqueda, no una relación multivaluada; se mantiene así por el índice FULLTEXT. |
| 2FN | Cumple | Las claves primarias son simples y todos los atributos dependen de la clave completa. |
| 3FN | Cumple | Roles, servicios, categorías, prioridades y estados están separados; no hay dependencias transitivas. `categorias.id_servicio_default` es una clasificación por defecto, no un atributo derivado del ticket. |

La única desnormalización deliberada es el texto de búsqueda (`palabras_clave`) y los campos JSON de trazabilidad RAG (`respuesta_estructurada`, `parametros`). Ambos son datos de apoyo, no reemplazan relaciones ni se usan como claves.

## 8. Migraciones y script SQL

| Orden | Migración | Tablas |
|---:|---|---|
| 1 | `2026_11_09_000001_create_catalogos_tables` | `roles`, `servicios`, `categorias`, `prioridades`, `estados` |
| 2 | `2026_11_09_000002_create_usuarios_table` | `usuarios` |
| 3 | `2026_11_09_000003_create_tickets_table` | `tickets` |
| 4 | `2026_11_09_000004_create_ticket_related_tables` | `ticket_evidencias`, `ticket_seguimiento`, `ticket_historial` |
| 5 | `2026_11_09_000005_create_base_conocimiento_table` | `base_conocimiento` |
| 6 | `2026_11_09_000006_create_asistente_rag_tables` | `asistente_rag_evaluaciones`, `asistente_rag_fuentes` |
| 7 | `2026_11_09_000007_create_auditoria_table` | `auditoria` |

- Fuente de verdad: `database/migrations/`.
- Script consolidado: `database/script_sql.sql` (crea la base, las 15 tablas incluyendo `migrations`, los índices y las 7 filas de migraciones).
- Datos de demostración: `php artisan db:seed` (catálogos, usuarios, artículos y tickets sintéticos).
- Validación del script: se ejecutó sobre una base temporal `helpdesk_rag_db_sqlcheck`; se verificaron 15 tablas, el índice FULLTEXT con sus 4 columnas y las 7 migraciones. Luego se eliminó la base temporal.

## 9. Volumen de datos de demostración

| Tabla | Filas |
|---|---:|
| `roles` | 4 |
| `usuarios` | 6 |
| `servicios` | 6 |
| `categorias` | 6 |
| `prioridades` | 4 |
| `estados` | 5 |
| `tickets` | 3 |
| `base_conocimiento` | 4 |
| `asistente_rag_evaluaciones` | 2 (evidencia de validación real) |
| `asistente_rag_fuentes` | 6 (3 por evaluación) |
| `auditoria` | 64 al cierre de M7; crece con el uso |
| `ticket_evidencias` | 0 (el seeder no adjunta archivos) |
| `ticket_seguimiento` | 2 |
| `ticket_historial` | 5 |

Los conteos de `asistente_rag_evaluaciones` y `asistente_rag_fuentes` corresponden a la validación manual con Gemini real documentada en `docs/asistente_rag.md`; no son datos sembrados.

## 10. Documentos relacionados

- [`base_de_datos.md`](base_de_datos.md): decisiones de migración y cambios respecto a U1.
- [`asistente_rag.md`](asistente_rag.md): arquitectura RAG, prompts y evidencia real.
- [`tickets.md`](historico_U2/tickets.md): flujo funcional de tickets (documento histórico U2).
- [`base_conocimiento.md`](historico_U2/base_conocimiento.md): CRUD y búsqueda FULLTEXT (documento histórico U2; la importación de manuales se describe en [`informe_u3.md`](informe_u3.md)).
- [`seguridad.md`](seguridad.md): controles y pruebas de seguridad.
- [`pruebas.md`](pruebas.md): suites, casos y resultados.
- [`trazabilidad.md`](trazabilidad.md): matriz requisito–módulo–prueba.
