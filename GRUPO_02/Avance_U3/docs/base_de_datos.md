# Base de datos — Avance U3 (HelpDesk RAG)

**Fecha de actualización:** 25/12/2026  
**Motor:** MySQL / MariaDB de XAMPP - versión verificada **MariaDB 10.11.16**  
**Codificación:** `utf8mb4` / `utf8mb4_unicode_ci` — almacenamiento **InnoDB**

La fuente de verdad del esquema son las **8 migraciones** de `database/migrations`. El modelo completo, las cardinalidades, los índices y el diccionario de las 14 tablas de negocio están en [`erd.md`](erd.md). Este documento se enfoca en la operación de la base de datos: instancias, migraciones, scripts SQL, respaldo, restauración y verificación.

## 1. Bases de datos usadas en el proyecto

| Base | Uso | Origen / cuidado |
|---|---|---|
| `helpdesk_rag_db` | Demostración y operación local | `migrate:fresh --seed` o restauración de `database/dump.sql`. No usarla para pruebas destructivas. |
| `helpdesk_rag_db_test` | Suite PHPUnit | Fijada en `phpunit.xml`; se recrea con `RefreshDatabase` / truncado. |
| `helpdesk_rag_eval_db` | Experimento RAG | Se prepara con `migrate:fresh --seed`, `EvaluacionRagSeeder` y limpieza de artículos demo (deja solo `KB-EVAL-001..018`). |
| `helpdesk_rag_db_e2e` | E2E Playwright | `e2e/preparar_db.php` + `migrate:fresh --seed`; servidor y navegador reales. |

La conexión local se configura solo en `.env` (`DB_CONNECTION=mysql`, `DB_HOST=127.0.0.1`, `DB_PORT=3306`, `DB_USERNAME=root`, `DB_PASSWORD=` vacío en XAMPP). Ningún archivo versionado contiene credenciales reales. Las variables de entorno permiten sobrescribir `DB_DATABASE` por proceso, por ejemplo `$env:DB_DATABASE='helpdesk_rag_eval_db'`.

## 2. Tablas

**14 tablas de negocio** (las 13 del Avance U1 más `asistente_rag_fuentes`) y la tabla de infraestructura `migrations`:

1. `roles`
2. `usuarios`
3. `servicios`
4. `categorias`
5. `prioridades`
6. `estados`
7. `tickets`
8. `ticket_evidencias`
9. `ticket_seguimiento`
10. `ticket_historial`
11. `base_conocimiento`
12. `asistente_rag_evaluaciones`
13. `asistente_rag_fuentes`
14. `auditoria`
15. `migrations` (infraestructura Laravel, 8 filas)

No se agregaron tablas nuevas en U3. Los cambios de U3 son de uso de campos existentes y de documentación del modelo:

- **`base_conocimiento`**: la migración `2026_12_20_000008_add_documento_fields_to_base_conocimiento_table.php` (F1.7) añade `archivo_original`, `archivo_ruta`, `archivo_hash` y `archivo_mime` para los manuales importados. El original se guarda fuera de la base (almacenamiento privado) y la fila conserva metadatos e integridad.
- **`asistente_rag_evaluaciones`**: se usan `metodo_ia` (`Asistente_RAG`, `LLM_Sin_Contexto`, `Recuperacion_KB`), `parametros` (JSON con temperatura, límites y datos del prompt), `prompt_enviado`, `respuesta_cruda`, `respuesta_estructurada`, `intentos`/historial de intentos, `fuentes`, tokens, latencia, `confianza`, `estado`, `error_mensaje`, `es_dato_sintetico` y campos de decisión humana. `Recuperacion_KB` persiste sin modelo ni tokens porque no llama al LLM.
- **`auditoria`**: registra además `APLICAR_SUGERENCIAS_RAG` (F1.5), acciones de administración de usuarios y servicios (F1.2/F1.3), `IMPORTAR_DOCUMENTO_KB` (F1.7) y acciones del experimento cuando corresponde.
- **Índice FULLTEXT** `idx_kb_busqueda_rag` sobre `titulo`, `sintomas_problema`, `pasos_solucion` y `palabras_clave`: base de la recuperación RAG (`KnowledgeRetriever`) y de la búsqueda de artículos/fragmentos importados.
- **Catálogo de evaluación**: los 18 artículos `KB-EVAL-001..018` y los 30 casos `EVAL-001..030` viven en `database/data/evaluacion_rag/corpus_v1.json` y `casos_v1.json`; `EvaluacionRagSeeder` inserta el corpus en `base_conocimiento` de la base de evaluación. Los casos no se crean como tickets: el runner los carga en memoria.

El detalle de columnas, tipos, claves foráneas, índices BTREE y reglas de normalización está en [`erd.md`](erd.md).

## 3. Migraciones

```bash
php artisan migrate:status
php artisan migrate:fresh --seed
php artisan db:seed --class=EvaluacionRagSeeder
```

Orden de las 8 migraciones:

| # | Migración | Contenido |
|---:|---|---|
| 1 | `2026_11_09_000001_create_catalogos_tables.php` | `roles`, `servicios`, `categorias`, `prioridades`, `estados` |
| 2 | `2026_11_09_000002_create_usuarios_table.php` | `usuarios` |
| 3 | `2026_11_09_000003_create_tickets_table.php` | `tickets` |
| 4 | `2026_11_09_000004_create_ticket_related_tables.php` | `ticket_evidencias`, `ticket_seguimiento`, `ticket_historial` |
| 5 | `2026_11_09_000005_create_base_conocimiento_table.php` | `base_conocimiento` con índice FULLTEXT |
| 6 | `2026_11_09_000006_create_asistente_rag_tables.php` | `asistente_rag_evaluaciones`, `asistente_rag_fuentes` |
| 7 | `2026_11_09_000007_create_auditoria_table.php` | `auditoria` |
| 8 | `2026_12_20_000008_add_documento_fields_to_base_conocimiento_table.php` | campos de documento en `base_conocimiento` |

## 4. Datos semilla

`DatabaseSeeder` ejecuta los seeders de catálogos, usuarios, base de conocimiento y tickets de demostración. Datos esperados tras `migrate:fresh --seed`:

| Entidad | Cantidad |
|---|---:|
| Roles | 4 (Solicitante, Supervisor, Técnico, Administrador) |
| Servicios | 6 |
| Categorías | 6 |
| Prioridades | 4 |
| Estados | 5 (IDs fijos: 1 Abierto, 2 Asignado, 3 En Proceso, 4 Resuelto, 5 Cerrado) |
| Usuarios | 6 |
| Artículos KB demo | 4 (`KB-2026-001..004`) |
| Tickets demo | 3 |
| Evaluaciones RAG | 0 (no se siembran recomendaciones ficticias) |

Las contraseñas de demostración se almacenan como hash **bcrypt** (`Hash::make`). La contraseña común de demostración (`123456`) es sintética y solo aplica a usuarios `@demo.test`.

`EvaluacionRagSeeder` es independiente del seeder principal y solo se usa en `helpdesk_rag_eval_db` para cargar el corpus `KB-EVAL-*` (18 artículos). No debe ejecutarse sobre la base de demostración si se desea mantener el corpus demo puro.

## 5. Scripts SQL: `script_sql.sql` y `dump.sql`

| Archivo | Contenido | Uso |
|---|---|---|
| `database/script_sql.sql` | Esquema consolidado sin datos de negocio: `CREATE DATABASE`/`USE helpdesk_rag_db`, 15 tablas, claves, índices (incluido FULLTEXT), campos de documento y las 8 filas de `migrations`. | Alternativa portable a las migraciones para crear el esquema desde cero. |
| `database/dump.sql` | Respaldo consolidado con **esquema + datos semilla** generados desde `migrate:fresh --seed`: 15 tablas, 8 migraciones, 6 usuarios, 4 artículos, 3 tickets, catálogos y relaciones. No contiene `.env`, claves API ni logs. | Restauración completa del entorno de demostración en una base nueva. |

Ambos fueron regenerados el 21/12/2026 desde una base temporal limpia (`migrate:fresh --seed`) y validados:

- **`script_sql.sql`**: cargado en una base temporal → 15 tablas, 8 filas en `migrations`, índice `idx_kb_busqueda_rag` con sus 4 columnas, 4 campos `archivo_*` en `base_conocimiento` y 0 artículos (es solo esquema).
- **`dump.sql`**: restaurado con `mysql -u root < database/dump.sql` en una base temporal vacía → 15 tablas, 8 migraciones, 6 usuarios, 4 artículos, 3 tickets y los 4 campos `archivo_*`. La copia entregada en `Entregas/U3/03_Base_Datos/`, `05_Documentacion/` y el ZIP limpio es la versión versionada en Git (datos sintéticos); una modificación local posterior de `database/dump.sql` no se versionó ni se incluyó en la entrega.

Ninguno de los dos scripts se ejecutó sobre `helpdesk_rag_db`, para no borrar la evidencia de demostración. Para una instalación nueva:

```bash
mysql -u root < database/script_sql.sql
cd Avance_U3
php artisan db:seed
```

o bien, para restaurar también los datos semilla:

```bash
mysql -u root -e "CREATE DATABASE helpdesk_rag_db_u3 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql -u root helpdesk_rag_db_u3 < database/dump.sql
```

La ruta recomendada para desarrollo sigue siendo `php artisan migrate:fresh --seed`, porque las migraciones son la fuente de verdad.

## 6. Respaldo y restauración

Respaldo lógico con `mysqldump` (MariaDB de XAMPP):

```powershell
& 'C:\xampp\mysql\bin\mysqldump.exe' -u root --single-transaction `
  --default-character-set=utf8mb4 --add-drop-table `
  --result-file='C:\ruta\segura\helpdesk_rag_db_2026-12-21.sql' helpdesk_rag_db
```

Restauración en una base nueva (no sobrescribir `helpdesk_rag_db` sin respaldo previo):

```powershell
& 'C:\xampp\mysql\bin\mysql.exe' -u root -e `
  "CREATE DATABASE helpdesk_rag_db_restaurada CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
Get-Content 'C:\ruta\segura\helpdesk_rag_db_2026-12-21.sql' -Raw -Encoding utf8 |
  & 'C:\xampp\mysql\bin\mysql.exe' -u root --default-character-set=utf8mb4 helpdesk_rag_db_restaurada
```

Verificación mínima tras restaurar:

```sql
SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'helpdesk_rag_db_restaurada';
SELECT COUNT(*) FROM helpdesk_rag_db_restaurada.migrations;
SELECT COUNT(*) FROM helpdesk_rag_db_restaurada.usuarios;
SELECT COUNT(*) FROM helpdesk_rag_db_restaurada.base_conocimiento;
```

Los respaldos con datos de una instalación real no deben guardarse en el repositorio ni compartirse; `dump.sql` versionado contiene únicamente datos sintéticos de demostración. El procedimiento completo de despliegue y rollback está en [`despliegue.md`](despliegue.md).

## 7. Comandos frecuentes

```bash
cd Avance_U3
php artisan migrate:status
php artisan migrate:fresh --seed
php artisan db:seed --class=EvaluacionRagSeeder
php artisan test                     # usa helpdesk_rag_db_test
php artisan rag:experiment --help    # usa DB_DATABASE=helpdesk_rag_eval_db
```

## 8. Documentos relacionados

- [`erd.md`](erd.md): ERD, relaciones, diccionario de datos, índices, integridad y normalización.
- [`despliegue.md`](despliegue.md): instalación, respaldo/restauración y verificación.
- [`manual_tecnico.md`](manual_tecnico.md): operación técnica y comandos.
- [`trazabilidad.md`](trazabilidad.md): requisito–módulo–prueba.
- [`informe_u3.md`](informe_u3.md): informe técnico del Avance U3.
