# Autenticación y roles — Avance U2

> **Documento histórico — Avance U2 (Semana 11).** El detalle vigente de seguridad y roles está en [`../seguridad.md`](../seguridad.md).

## Alcance

Módulo M2 del Avance U2. Implementa el acceso al sistema con las cuentas institucionales almacenadas en `usuarios`, la sesión de Laravel, el cierre de sesión, el control de acceso por rol y el registro de eventos en `auditoria`.

No se implementa recuperación de contraseña ni registro público: las cuentas son creadas por administración.

## Flujo de inicio de sesión

1. El invitado accede a `/login`.
2. Se validan el correo institucional y la contraseña en el servidor.
3. Se aplica un límite de **5 intentos fallidos por correo + IP** durante **60 segundos**.
4. `Auth::attempt()` verifica la contraseña bcrypt almacenada en `usuarios.password_hash` y exige `activo = 1`.
5. Si las credenciales son correctas:
   - se regenera el identificador de sesión;
   - se registra `LOGIN_EXITOSO` en `auditoria`;
   - se redirige al dashboard o a la ruta solicitada originalmente.
6. Si las credenciales fallan:
   - se incrementa el contador de intentos;
   - se registra `LOGIN_FALLIDO` sin almacenar la contraseña;
   - se devuelve un mensaje genérico para no revelar si el correo existe.
7. Al superar el límite se registra `LOGIN_BLOQUEADO` y se muestra el tiempo restante.
8. El cierre de sesión es una petición `POST` con token CSRF; registra `LOGOUT`, invalida la sesión y regenera el token.

## Usuario activo

El middleware global `EnsureUserIsActive` se ejecuta en cada petición web autenticada. Si el usuario fue desactivado después de iniciar sesión:

- registra `SESION_INACTIVA` en auditoría;
- cierra la sesión;
- invalida la sesión y el token CSRF;
- redirige al login con un mensaje de cuenta desactivada.

Además, el login exige `activo = true` dentro de las credenciales de `Auth::attempt()`, por lo que una cuenta inactiva no puede autenticarse.

## Control de acceso por rol

El middleware `RoleMiddleware` se registra con el alias `role` y acepta uno o varios roles:

```php
Route::get('/admin', [AdminController::class, 'index'])
    ->middleware('role:Administrador');
```

Si el usuario no tiene el rol requerido:

- se registra `ACCESO_DENEGADO` en auditoría con la ruta solicitada;
- se responde con HTTP **403** y la vista `resources/views/errors/403.blade.php`.

### Matriz de acceso actual

| Recurso | Solicitante | Supervisor | Técnico | Administrador |
|---|:---:|:---:|:---:|:---:|
| Login / logout | Sí | Sí | Sí | Sí |
| Dashboard | Sí | Sí | Sí | Sí |
| Base de conocimiento | No | Gestión | Consulta | Gestión |
| Asistente RAG: generar y decidir | No | Sí | Solo tickets asignados | Sí |
| Bitácora `/rag/evaluaciones` | No | Sí | No | Sí |
| Panel `/admin` de usuarios y roles | No | No | No | Sí |

Los permisos de tickets se detallan en [tickets.md](tickets.md). Los de base de conocimiento se detallan en [base_conocimiento.md](base_conocimiento.md). El flujo RAG vigente se detalla en [asistente_rag.md](../asistente_rag.md).

### Alcance del dashboard

- **Solicitante:** solo sus tickets registrados.
- **Técnico:** solo los tickets asignados a su usuario.
- **Supervisor:** todos los tickets, para revisión y asignación.
- **Administrador:** todos los tickets y acceso al panel de usuarios.

## Seguridad aplicada

- Contraseñas con `Hash::make()` y verificación bcrypt; nunca en texto plano.
- Sin auto-login ni cambio de perfil por parámetro de URL (se elimina el atajo inseguro del Avance U1).
- Sin fallback de contraseña en texto plano (se elimina la comparación directa del Avance U1).
- Formularios con `@csrf` y logout por `POST`.
- Regeneración de sesión al autenticar e invalidación al salir.
- Validación del correo y la contraseña en el servidor.
- Límite de intentos con `RateLimiter`.
- Mensaje de error genérico para evitar enumeración de cuentas.
- Registro de eventos de autenticación y de accesos denegados.
- Cuentas de demostración visibles solo en entorno `local` o `testing`.

## Cuentas de prueba

Contraseña común: `123456`.

| Rol | Correo |
|---|---|
| Solicitante | `docente.demo@demo.test` |
| Solicitante | `registro.demo@demo.test` |
| Supervisor | `supervisor.demo@demo.test` |
| Técnico | `tecnico1.demo@demo.test` |
| Técnico | `tecnico2.demo@demo.test` |
| Administrador | `admin.demo@demo.test` |

Los botones de la pantalla de login solo completan el formulario; el envío y la validación siguen siendo responsabilidad del usuario.

## Base de datos de pruebas

Las pruebas usan una base separada para no alterar los datos de demostración:

```bash
mysql -u root -e "CREATE DATABASE IF NOT EXISTS helpdesk_rag_db_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
php artisan test
```

Configuración en `phpunit.xml`:

```text
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=helpdesk_rag_db_test
DB_USERNAME=root
DB_PASSWORD=
```

Se usa MySQL/MariaDB en lugar de SQLite porque el esquema requiere el índice `FULLTEXT` de `base_conocimiento`.

## Pruebas ejecutadas

### Autenticación

- Renderizado de la pantalla de login.
- Redirección de usuarios autenticados fuera del login.
- Login con credenciales válidas.
- Rechazo de contraseña incorrecta.
- Rechazo de usuario inactivo.
- Bloqueo tras cinco intentos fallidos.
- Registro de login exitoso, login fallido y logout en auditoría.
- Cierre de sesión y redirección al login.
- Protección de rutas para invitados.

### Roles

- Acceso al dashboard para los cuatro roles.
- Acceso al panel de administración solo para Administrador.
- Registro del acceso denegado en auditoría.
- Cierre automático de la sesión cuando el usuario es desactivado.

Resultado verificado: **18 pruebas aprobadas, 75 aserciones**.

## Rutas del módulo

| Método | Ruta | Nombre | Middleware |
|---|---|---|---|
| GET | `/login` | `login` | `guest` |
| POST | `/login` | `login.store` | `guest` |
| POST | `/logout` | `logout` | `auth` |
| GET | `/dashboard` | `dashboard` | `auth` |
| GET | `/admin` | `admin.index` | `auth`, `role:Administrador` |

## Archivos principales

- `app/Http/Controllers/AuthController.php`
- `app/Http/Controllers/DashboardController.php`
- `app/Http/Controllers/AdminController.php`
- `app/Http/Middleware/EnsureUserIsActive.php`
- `app/Http/Middleware/RoleMiddleware.php`
- `resources/views/layouts/app.blade.php`
- `resources/views/auth/login.blade.php`
- `resources/views/dashboard.blade.php`
- `resources/views/admin/index.blade.php`
- `resources/views/errors/403.blade.php`
- `tests/Feature/AuthenticationTest.php`
- `tests/Feature/RoleAccessTest.php`
