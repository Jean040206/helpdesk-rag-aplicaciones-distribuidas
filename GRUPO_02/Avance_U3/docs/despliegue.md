# Despliegue y operación — HelpDesk RAG (Avance U3)

**Fecha de actualización:** 25/12/2026  
**Ámbito:** instalación local reproducible en Windows/XAMPP (verificada) y sitio público del Avance U3 en hosting InfinityFree (verificado en su alcance declarado).  
**Principio de protección:** `GRUPO_02/HelpDesRAG/htdocs/` (copia desplegada histórica) y `GRUPO_02/HelpDesRAG.zip` **no se tocaron**; no se copiaron a entregables ni se modificó su `.env`, código o logs. Ver [`00_politica_entregables.md`](00_politica_entregables.md).

## 1. Alcance y estado real del despliegue

- **Despliegue local:** entorno **verificado** en U3. Se ejecuta con `php artisan serve` sobre XAMPP/MariaDB 10.11.16 y PHP 8.5.12, y se valida con la suite PHPUnit (219 pruebas) y el E2E Playwright (17 pasos, 90 613 ms tras mover los scripts de importación a un archivo externo).
- **Sitio público U3 (InfinityFree):** **`https://u3-helpdeskrag.infinityfree.me/login`**. Verificado el 25/12/2026 con navegador real (Playwright/Chrome): el reto JavaScript del hosting se supera, el inicio de sesión con la cuenta de **Administrador** es correcto y el dashboard carga con sus módulos U3 y **0 errores JavaScript**. Las **cuentas de evaluación por rol** (Administrador, Supervisor TI, Técnico 1, Técnico 2, Solicitante docente y Solicitante registro) están en `PRODUCTO/IMPORTANTE.txt`, documento privado del grupo que **no forma parte del repositorio ni de la entrega**; sus contraseñas no se reproducen en la documentación. Evidencia: `docs/evidencias/despliegue_publico/01_login_publico.png` y `02_dashboard_admin_publico.png`.
- **Alcance verificado en producción:** únicamente inicio de sesión y dashboard de Administrador. **No se probaron** en el sitio público flujos de escritura (crear/editar tickets, generar RAG, importar KB, administración) ni el resto de roles; esos flujos están verificados en local mediante la suite y el E2E. No se cargan datos de prueba en producción sin autorización.
- **Copia desplegada `GRUPO_02/HelpDesRAG/htdocs`:** existe como evidencia histórica del avance anterior. No fue verificada funcionalmente en esta revisión ni actualizada con los cambios de U3; **no debe editarse** desde este flujo. Cualquier actualización futura exige respaldo previo, aprobación explícita y un procedimiento de despliegue propio.
- **Repositorio:** Git local, rama `u3`, sin remoto ni CI (decisión E1). La publicación del repositorio y una eventual pipeline quedan a cargo del grupo.

## 2. Requisitos del entorno

| Componente | Versión probada / recomendada |
|---|---|
| PHP | 8.5.12 probado (mínimo `^8.3`); extensiones `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `curl`, `dom`, `xml`, `zip`, `tokenizer` |
| Composer | 2.11.1 (2.x) |
| Base de datos | MariaDB 10.11.16 (XAMPP) o MySQL 8 compatible con InnoDB y FULLTEXT |
| Node.js / npm | Solo para E2E: 22.23.4 / 10.9.9 |
| Navegador | Chrome o Edge instalado (Playwright Core) |
| Almacenamiento | Escritura en `storage/` y `bootstrap/cache/`; `storage/app/private/documentos_kb` guarda originales importados |

La aplicación no necesita compilación de assets: Bootstrap 5 e iconos se cargan por CDN y los estilos propios están en `public/assets`.

## 3. Despliegue local reproducible

### 3.1 Instalación desde cero

```powershell
cd GRUPO_02\Avance_U3

composer install
Copy-Item .env.example .env
php artisan key:generate
```

Editar `.env` local (nunca versionar) con la conexión y la clave de Gemini:

```dotenv
APP_ENV=local
APP_DEBUG=true
APP_URL=http://127.0.0.1:8000
APP_TIMEZONE=America/Lima

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=helpdesk_rag_db
DB_USERNAME=root
DB_PASSWORD=

SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=false

GEMINI_API_KEY=
GEMINI_MODEL=gemini-4-hydrogen
GEMINI_MODEL_FALLBACK=gemini-helium
GEMINI_TIMEOUT=45
GEMINI_TEMPERATURE=0.2
GEMINI_MAX_OUTPUT_TOKENS=2048
```

Si MariaDB no está activo:

```powershell
Start-Process 'C:\xampp\mysql\bin\mysqld.exe' -ArgumentList '--defaults-file=C:\xampp\mysql\bin\my.ini' -WindowStyle Hidden
```

### 3.2 Base de datos

Opción A — migraciones (recomendada, fuente de verdad):

```powershell
& 'C:\xampp\mysql\bin\mysql.exe' -u root -e "CREATE DATABASE IF NOT EXISTS helpdesk_rag_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
php artisan migrate:fresh --seed
```

Opción B — restaurar el respaldo consolidado con datos semilla (útil para una base nueva o de contingencia):

```powershell
mysql -u root -e "CREATE DATABASE helpdesk_rag_db_u3 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql -u root helpdesk_rag_db_u3 < database/dump.sql
```

> **Advertencia:** no ejecutar `database/script_sql.sql` ni `database/dump.sql` sobre `helpdesk_rag_db` si contiene evaluaciones RAG o tickets que se quieran conservar: ambos incluyen `DROP TABLE IF EXISTS`. Para una instalación limpia, usar una base nueva o `migrate:fresh` de forma deliberada.

Las bases auxiliares (`helpdesk_rag_db_test`, `helpdesk_rag_eval_db`, `helpdesk_rag_db_e2e`) se crean solas al ejecutar pruebas, experimento o E2E; ver [`base_de_datos.md`](base_de_datos.md).

### 3.3 Arranque

```powershell
php artisan config:clear
php artisan serve
```

Abrir `http://127.0.0.1:8000` e iniciar sesión con una cuenta sintética (`@demo.test`, contraseña de demostración `123456`). El manual de uso está en [`manual_usuario.md`](manual_usuario.md).

## 4. Respaldo y restauración

### 4.1 Respaldo

```powershell
& 'C:\xampp\mysql\bin\mysqldump.exe' -u root --single-transaction `
  --default-character-set=utf8mb4 --add-drop-table `
  --result-file='C:\ruta\segura\helpdesk_rag_db_AAAAMMDD.sql' helpdesk_rag_db
```

Buenas prácticas:

- Guardar el respaldo fuera del repositorio y de las carpetas de entrega si contiene datos reales.
- No respaldar `.env` ni logs en el paquete de entrega.
- Para respaldar solo el esquema: añadir `--no-data`.
- Para el paquete limpio de demostración, el respaldo versionado es `database/dump.sql` (datos sintéticos).

### 4.2 Restauración verificada del dump consolidado (F5.3)

El 21/12/2026 se generó `database/dump.sql` desde una base temporal creada con `migrate:fresh --seed` y se restauró en una base vacía `helpdesk_rag_db_restorecheck`. Resultado verificado:

| Verificación | Resultado |
|---|---|
| Tablas creadas | 15 (14 de negocio + `migrations`) |
| Filas en `migrations` | 8 |
| Usuarios | 6 |
| Artículos de conocimiento demo | 4 |
| Tickets demo | 3 |
| Campos de documento en `base_conocimiento` (`archivo_original`, `archivo_ruta`, `archivo_hash`, `archivo_mime`) | 4 presentes |

También se validó `database/script_sql.sql` en una base temporal `helpdesk_rag_db_sqlcheck`: 15 tablas, 8 migraciones, índice FULLTEXT `idx_kb_busqueda_rag` con sus 4 columnas, los 4 campos de documento y 0 artículos (es solo esquema). Las bases temporales se eliminaron después. El script de esquema conserva el `USE helpdesk_rag_db` original; para validarlo en otra base debe sustituirse ese nombre.

### 4.3 Procedimiento de restauración

```powershell
# 1. Respaldo de seguridad de la base actual (si existe)
& 'C:\xampp\mysql\bin\mysqldump.exe' -u root --single-transaction --result-file='C:\ruta\segura\backup_previo.sql' helpdesk_rag_db

# 2. Restaurar en una base nueva (recomendado para verificar antes de conmutar)
& 'C:\xampp\mysql\bin\mysql.exe' -u root -e "CREATE DATABASE helpdesk_rag_db_restaurada CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
Get-Content 'C:\ruta\segura\helpdesk_rag_db_AAAAMMDD.sql' -Raw -Encoding utf8 |
  & 'C:\xampp\mysql\bin\mysql.exe' -u root --default-character-set=utf8mb4 helpdesk_rag_db_restaurada

# 3. Verificar
& 'C:\xampp\mysql\bin\mysql.exe' -u root -e "SELECT COUNT(*) AS tablas FROM information_schema.TABLES WHERE TABLE_SCHEMA='helpdesk_rag_db_restaurada'; SELECT COUNT(*) AS migraciones FROM helpdesk_rag_db_restaurada.migrations; SELECT COUNT(*) AS usuarios FROM helpdesk_rag_db_restaurada.usuarios; SELECT COUNT(*) AS articulos FROM helpdesk_rag_db_restaurada.base_conocimiento;"
```

Si la verificación es correcta, apuntar `DB_DATABASE` a la base restaurada o renombrar la base anterior como respaldo y la restaurada como `helpdesk_rag_db`.

## 5. Verificación posterior al despliegue

1. `php artisan migrate:status` muestra las 8 migraciones en estado `Ran`.
2. `php artisan test` → **219 passed (1769 assertions)** sobre `helpdesk_rag_db_test`.
3. `npm run e2e` → `resultado: ok`, 17 pasos, 90 613 ms, 0 errores JavaScript, 419 sin CSRF, 403 en `/admin` para Solicitante (base `helpdesk_rag_db_e2e`).
4. Verificación funcional manual: login con cada rol, creación de ticket, asignación, generación RAG (si hay clave y cuota), aplicar sugerencias, cierre, búsqueda KB, auditoría y dashboard por servicio.
5. `php artisan ia:verificar-modelo` (si se usa IA real) confirma el modelo o el respaldo; no ejecutar en cada despliegue si no se desea consumir cuota.
6. Revisar cabeceras de seguridad (`X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, CSP) y que `APP_DEBUG=false` en un entorno compartido. La CSP ya no bloquea scripts de la aplicación: los filtros de importación de KB se cargan desde `public/assets/js/kb-importar.js`.
7. Confirmar que `storage/logs/laravel.log` y `.env` no quedan dentro de paquetes de entrega.
8. **Sitio público:** abrir `https://u3-helpdeskrag.infinityfree.me/login`, iniciar sesión con la cuenta del rol indicada en `IMPORTANTE.txt` y comprobar el dashboard. Para la evidencia del cierre se verificaron login y dashboard de Administrador (25/12/2026); no ejecutar flujos de escritura ni pruebas destructivas en producción sin autorización.

## 6. Notas de despliegue en hosting compartido (referencia)

El Avance U3 cuenta con un **sitio público verificado** en InfinityFree: **`https://u3-helpdeskrag.infinityfree.me/login`**. Las cuentas de evaluación por rol están en `PRODUCTO/IMPORTANTE.txt` (privado, fuera de la entrega); no se publican contraseñas, claves ni secretos. La verificación del 25/12/2026 cubrió el reto JavaScript del hosting, el login de Administrador y la carga del dashboard con 0 errores JavaScript (ver `docs/evidencias/despliegue_publico/`). No se probaron en producción flujos de escritura ni el resto de roles.

Notas de referencia para hosting compartido (aplicables a cualquier redepliegue):

- **Document root:** el hosting debe apuntar a `public/` (o configurarse un `.htaccess` que reescriba hacia `public/`). No exponer `.env`, `storage/`, `vendor/` ni `database/`.
- **PHP:** seleccionar PHP 8.3 o superior; verificar extensiones `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `curl`, `zip`. Si el hosting no permite `zip`/`dom` requeridos por la extracción de PDF/DOCX, la importación de manuales o evidencias puede degradarse: probar en el hosting antes de prometer la función.
- **Base de datos:** crear una base y un usuario dedicados con permisos mínimos; ejecutar migraciones o importar `database/dump.sql`; no usar `root` sin contraseña.
- **Entorno:** `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://<dominio>`, `SESSION_SECURE_COOKIE=true`, `SESSION_ENCRYPT=true`. El middleware de seguridad activa HSTS solo en producción con HTTPS. Configurar `GEMINI_API_KEY` en las variables de entorno/archivo protegido del hosting, nunca en el repositorio.
- **Archivos escribibles:** `storage/` y `bootstrap/cache/` deben ser escribibles por el servidor; los originales importados se guardan en `storage/app/private/documentos_kb` (fuera de la web pública).
- **Rendimiento y cuotas:** hosting compartido puede limitar tiempo de ejecución y llamadas salientes; el timeout de Gemini (45 s por defecto) puede exceder límites de PHP-FPM. Ajustar `GEMINI_TIMEOUT` y probar una generación real.
- **Programaciones/colas:** no se usan; `QUEUE_CONNECTION=sync`.
- **Respaldos:** el hosting puede ofrecer respaldo propio; aun así programar `mysqldump` o exportación periódica y conservarlo fuera del hosting.
- **Limitación:** el sitio público se verificó solo en login y dashboard de Administrador (25/12/2026). No hay evidencia de todos los roles ni de flujos de escritura en producción; el respaldo y la ventana de mantenimiento del hosting son responsabilidad del grupo.

## 7. Rollback y contingencia

- **Antes de cualquier cambio:** respaldar base y archivos (carpeta completa o zip fuera de `HelpDesRAG/htdocs`).
- **Rollback de aplicación:** restaurar la carpeta anterior o desplegar la versión previa; si cambió el esquema, restaurar el respaldo SQL correspondiente.
- **Rollback de base de datos:** renombrar la base actual como `helpdesk_rag_db_rollback_AAAAMMDD` y restaurar el respaldo verificado como `helpdesk_rag_db`; actualizar `DB_DATABASE` si se usa otra base.
- **Rollback de configuración:** conservar copia del `.env` fuera de la entrega; tras restaurar, `php artisan config:clear`.
- **Fallo de Gemini:** la aplicación registra `estado = error` y no inventa respuestas. Alternativas: reintentar más tarde, usar el respaldo configurado (solo 404/400-modelo/503) o cambiar `GEMINI_MODEL` por variable de entorno de forma temporal y documentada.
- **Incidente de secretos:** si una clave se expusiera, revocarla en el proveedor, generar otra, actualizar `.env`, limpiar cachés y revisar logs/paquetes compartidos.

## 8. Registro de cambios de despliegue en U3

| Fecha | Cambio | Estado |
|---|---|---|
| 21/12/2026 | Regeneración de `database/script_sql.sql` (8 migraciones, 15 tablas, índice FULLTEXT, campos de documento) y validación en base temporal. | Verificado |
| 21/12/2026 | Generación de `database/dump.sql` con esquema + datos semilla y restauración verificada en base temporal. | Verificado |
| 21/12/2026 | Ejecución local del experimento reducido en `helpdesk_rag_eval_db`, validación con `rag:validar --estricto --guardar`, E2E y suite completa. | Verificado |
| 25/12/2026 | Corrección CSP: scripts de importación de KB movidos a `public/assets/js/kb-importar.js`; E2E re-ejecutado (`resultado: ok`, 17 pasos, 90 613 ms, 0 errores JavaScript). | Verificado en local |
| 25/12/2026 | Verificación del sitio público `https://u3-helpdeskrag.infinityfree.me/login`: login de Administrador y dashboard con 0 errores JavaScript; 2 capturas en `docs/evidencias/despliegue_publico/`. | Verificado en el alcance declarado (sin flujos de escritura ni otros roles) |
