# Base de conocimiento — Avance U2

> **Documento histórico — Avance U2 (Semana 11).** En U3 se añadieron la importación de manuales PDF/MD y los campos de documento; ver [`../informe_u3.md`](../informe_u3.md) y [`../base_de_datos.md`](../base_de_datos.md).

## Alcance

Módulo M4 del Avance U2. Implementa la gestión de artículos de conocimiento sobre la tabla `base_conocimiento` creada en M1:

- alta, consulta, edición y eliminación de artículos;
- clasificación por servicio, categoría y tipo de documento;
- búsqueda FULLTEXT sobre título, síntomas, pasos de solución y palabras clave;
- activación y desactivación lógica de artículos;
- generación automática de códigos `KB-YYYY-###`;
- auditoría de las operaciones de gestión.

No se modificó el esquema de base de datos en este módulo. Se reutiliza el índice `idx_kb_busqueda_rag` creado en la migración de M1.

## Roles y permisos

| Acción | Solicitante | Supervisor | Técnico | Administrador |
|---|:---:|:---:|:---:|:---:|
| Ver bandeja de artículos | No | Sí | Sí | Sí |
| Consultar un artículo activo | No | Sí | Sí | Sí |
| Consultar un artículo inactivo | No | Sí | No | Sí |
| Crear artículos | No | Sí | No | Sí |
| Editar artículos | No | Sí | No | Sí |
| Eliminar artículos | No | Sí | No | Sí |

El acceso se controla con `BaseConocimientoPolicy`. El menú lateral y el acceso directo del dashboard se ocultan al Solicitante mediante la directiva `@can`.

## Tipos de documento

Los valores almacenados en la base de datos y sus etiquetas de interfaz son:

| Valor | Etiqueta |
|---|---|
| `Manual` | Manual |
| `Procedimiento` | Procedimiento |
| `FAQ` | FAQ |
| `Solucion_Anterior` | Solución anterior |
| `Doc_Tecnica` | Documentación técnica |

La lista se centraliza en `BaseConocimiento::TIPOS_DOCUMENTO` y se usa tanto en el formulario como en la validación.

## Búsqueda FULLTEXT

La búsqueda usa el índice:

```text
idx_kb_busqueda_rag (titulo, sintomas_problema, pasos_solucion, palabras_clave)
```

Comportamiento implementado en `BaseConocimiento::scopeBuscar()`:

1. Se recibe el texto y se eliminan los operadores reservados de MySQL (`+ - < > ( ) ~ * " @`).
2. Los términos de 3 caracteres o más se convierten en prefijos (`termino*`) y se consultan con `MATCH ... AGAINST (... IN BOOLEAN MODE)`.
3. Si el texto solo contiene términos demasiado cortos, se aplica una búsqueda `LIKE` de respaldo sobre título y palabras clave.
4. La búsqueda se combina con filtros de servicio, categoría, tipo de documento y estado.

Ejemplos verificados:

- `correo` recupera el artículo de correo institucional.
- `cola impresion` recupera el artículo de cola de impresión.
- La búsqueda respeta el estado activo: un Técnico no ve artículos inactivos.

## Estados y ciclo de vida

- **Activo:** visible para Técnicos, Supervisores y Administradores.
- **Inactivo:** visible solo para Supervisores y Administradores; se conserva para trazabilidad y no se elimina.
- La desactivación se realiza desde el formulario de edición.
- La eliminación definitiva se bloquea si el artículo tiene evaluaciones RAG asociadas. En ese caso se solicita desactivarlo.

Motivo: las tablas `asistente_rag_evaluaciones` y `asistente_rag_fuentes` referencian los artículos utilizados por el asistente. La eliminación física de un artículo ya evaluado rompería la trazabilidad del RAG.

## Código de artículo

El código se genera automáticamente al crear:

```text
KB-{año actual}-{secuencia de 3 dígitos}
```

Ejemplo: `KB-2026-005`. La secuencia se calcula verificando que el código no exista, por lo que no se muestran códigos duplicados en el formulario.

## Validación en servidor

`BaseConocimientoRequest` valida:

| Campo | Regla |
|---|---|
| `id_servicio` | Obligatorio y existente |
| `id_categoria` | Obligatoria y debe pertenecer al servicio seleccionado |
| `tipo_documento` | Obligatorio y dentro de los valores permitidos |
| `titulo` | 5 a 180 caracteres |
| `sintomas_problema` | 20 a 5000 caracteres |
| `pasos_solucion` | 20 a 10000 caracteres |
| `palabras_clave` | 3 a 200 caracteres |
| `activo` | Booleano opcional; por defecto se guarda inactivo si no se marca |

El autor (`id_autor`) se toma del usuario autenticado y no puede modificarse desde el formulario.

## Rutas del módulo

| Método | Ruta | Nombre | Acceso |
|---|---|---|---|
| GET | `/kb` | `kb.index` | Supervisor, Técnico, Administrador |
| GET | `/kb/create` | `kb.create` | Supervisor, Administrador |
| POST | `/kb` | `kb.store` | Supervisor, Administrador |
| GET | `/kb/{articulo}` | `kb.show` | Política de visibilidad |
| GET | `/kb/{articulo}/edit` | `kb.edit` | Supervisor, Administrador |
| PUT/PATCH | `/kb/{articulo}` | `kb.update` | Supervisor, Administrador |
| DELETE | `/kb/{articulo}` | `kb.destroy` | Supervisor, Administrador |

## Interfaz

- **Bandeja (`kb.index`):** búsqueda FULLTEXT, filtros por servicio, categoría, tipo y estado; paginación de 10 artículos.
- **Formulario (`kb._form`):** alta y edición comparten validación y catálogos; las categorías se filtran dinámicamente según el servicio.
- **Detalle (`kb.show`):** título, estado, tipo, síntomas, pasos de solución, palabras clave, autor y fecha de publicación.
- **Dashboard:** tarjeta de base de conocimiento con acceso directo para los roles autorizados.

## Eventos de auditoría

| Acción | Momento |
|---|---|
| `CREAR_ARTICULO_KB` | Alta de un artículo |
| `ACTUALIZAR_ARTICULO_KB` | Edición o cambio de estado |
| `ELIMINAR_ARTICULO_KB` | Eliminación definitiva |

## Pruebas ejecutadas

Archivo: `tests/Feature/KnowledgeBaseTest.php`.

- Redirección de invitados al login.
- Bloqueo total del módulo para Solicitantes.
- Consulta para Técnicos sin permisos de gestión.
- Alta por Supervisor con código generado y auditoría.
- Validación de campos obligatorios y categoría por servicio.
- Edición por Supervisor.
- Visibilidad de artículos activos e inactivos según rol.
- Desactivación desde el formulario de edición.
- Búsqueda FULLTEXT por contenido y palabras clave.
- Filtro por servicio.
- Eliminación por Administrador y auditoría.
- Bloqueo de eliminación de artículos con evaluaciones RAG.

Resultado verificado: **13 pruebas aprobadas, 64 aserciones**.

Suite completa del proyecto: **57 pruebas aprobadas, 243 aserciones**.

### Nota sobre la base de pruebas

`KnowledgeBaseTest` usa `DatabaseTruncation` en lugar de `RefreshDatabase`. InnoDB no expone de forma fiable las filas recién insertadas al índice FULLTEXT dentro de la misma transacción de prueba; la truncación confirmada permite validar la búsqueda real contra MySQL/MariaDB.

## Archivos principales

- `app/Http/Controllers/BaseConocimientoController.php`
- `app/Policies/BaseConocimientoPolicy.php`
- `app/Http/Requests/BaseConocimientoRequest.php`
- `app/Models/BaseConocimiento.php`
- `resources/views/kb/index.blade.php`
- `resources/views/kb/_form.blade.php`
- `resources/views/kb/create.blade.php`
- `resources/views/kb/edit.blade.php`
- `resources/views/kb/show.blade.php`
- `tests/Feature/KnowledgeBaseTest.php`
