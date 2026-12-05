
# HelpDesk RAG – Segundo avance

Proyecto desarrollado por el Grupo 02 para el curso de Aplicaciones Distribuidas I de la Universidad Nacional del Santa.

## 1. Descripción del proyecto

HelpDesk RAG es una plataforma web orientada a la gestión de tickets de soporte TI que incorpora una base de conocimiento y un asistente basado en Retrieval-Augmented Generation (RAG).

Durante el segundo avance se desarrolló una aplicación funcional utilizando Laravel, arquitectura MVC, MySQL e integración con Google Gemini.

El sistema permite registrar incidencias, asignar técnicos, realizar seguimiento de tickets y generar recomendaciones de solución utilizando información recuperada desde la base de conocimiento.

## 2. Tecnologías utilizadas

- PHP.
- Laravel 13.
- MySQL / MariaDB.
- Eloquent ORM.
- Blade.
- HTML5.
- CSS3.
- JavaScript.
- Bootstrap 5.
- Composer.
- Vite.
- Google Gemini API.
- PHPUnit.
- Git y GitHub.

## 3. Funcionalidades implementadas

- Autenticación de usuarios.
- Autorización mediante roles.
- Registro y consulta de tickets.
- Asignación de técnicos.
- Actualización de estados y prioridades.
- Registro de diagnósticos y soluciones.
- Seguimiento e historial de tickets.
- Gestión de evidencias.
- Gestión de la base de conocimiento.
- Recuperación de artículos mediante FULLTEXT.
- Generación de recomendaciones mediante Google Gemini.
- Validación humana de recomendaciones.
- Registro de evaluaciones RAG y fuentes recuperadas.
- Dashboard de indicadores.
- Consulta administrativa de usuarios y roles.
- Registro de auditoría.

## 4. Arquitectura del sistema

La aplicación utiliza el patrón MVC (Modelo-Vista-Controlador) proporcionado por Laravel.

Adicionalmente, se emplean servicios, políticas de autorización, middleware y clases de validación para organizar las responsabilidades del sistema.

- Modelo: representación de entidades y acceso a datos mediante Eloquent ORM.
- Vista: presentación de información mediante plantillas Blade.
- Controlador: procesamiento de solicitudes y coordinación de operaciones.
- Servicios: lógica relacionada con recuperación de conocimiento e integración con inteligencia artificial.
- Middleware: controles de acceso y procesamiento de solicitudes.
- Policies: autorización de operaciones sobre los recursos del sistema.
- Form Requests: validación de los datos recibidos.

## 5. Estructura del proyecto

El código fuente correspondiente al segundo avance se encuentra en:

`GRUPO_02/Avance_U2/`

```text
Avance_U2/
├── app/
├── bootstrap/
├── config/
├── database/
├── public/
├── resources/
├── routes/
├── storage/
├── tests/
├── .editorconfig
├── .env.example
├── .gitattributes
├── .gitignore
├── README.md
├── artisan
├── composer.json
├── composer.lock
├── package.json
├── phpunit.xml
└── vite.config.js
```

### Descripción de directorios y archivos

| Directorio o archivo | Descripción |
|---|---|
| `app/` | Lógica de la aplicación, controladores, modelos, servicios y políticas. |
| `bootstrap/` | Inicialización de Laravel. |
| `config/` | Archivos de configuración de la aplicación. |
| `database/` | Migraciones, seeders y recursos de base de datos. |
| `public/` | Punto de entrada web y recursos públicos. |
| `resources/` | Vistas Blade y recursos de la interfaz. |
| `routes/` | Definición de las rutas del sistema. |
| `storage/` | Almacenamiento de archivos, registros y caché. |
| `tests/` | Pruebas automatizadas. |
| `.editorconfig` | Configuración del estilo de edición del código. |
| `.env.example` | Plantilla de variables de entorno. |
| `.gitattributes` | Configuración de atributos de Git. |
| `.gitignore` | Archivos y directorios excluidos del control de versiones. |
| `README.md` | Documentación general del proyecto. |
| `artisan` | Interfaz de comandos de Laravel. |
| `composer.json` | Dependencias y configuración de PHP. |
| `composer.lock` | Versiones exactas de las dependencias de Composer. |
| `package.json` | Dependencias y scripts del frontend. |
| `phpunit.xml` | Configuración del entorno de pruebas. |
| `vite.config.js` | Configuración de Vite. |

## 6. Base de datos

La base de datos utilizada por el proyecto se denomina `helpdesk_rag_db`.

Está conformada por 14 tablas de negocio:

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

La estructura de la base de datos se administra mediante siete migraciones de Laravel.

La tabla `asistente_rag_fuentes` permite registrar los artículos recuperados durante la generación de recomendaciones.

## 7. Requisitos de instalación

Para ejecutar la aplicación en un entorno local se requiere:

- PHP 8.5 recomendado, sujeto a los requisitos de Composer.
- Composer 2.
- MySQL o MariaDB con soporte FULLTEXT.
- Extensión PDO MySQL habilitada.
- Node.js compatible con las dependencias de Vite.
- npm.
- Git.
- Navegador web.
- Clave API de Google Gemini para utilizar el asistente RAG.

## 8. Instalación y ejecución

### 8.1. Clonar el repositorio

```bash
git clone https://github.com/Jean040206/helpdesk-rag-aplicaciones-distribuidas.git
```

### 8.2. Ingresar al directorio del segundo avance

```bash
cd helpdesk-rag-aplicaciones-distribuidas/GRUPO_02/Avance_U2
```

### 8.3. Instalar las dependencias de PHP

```bash
composer install
```

### 8.4. Crear el archivo de variables de entorno

En Windows (CMD):

```cmd
copy .env.example .env
```

En Windows (PowerShell):

```powershell
Copy-Item .env.example .env
```

En Linux o macOS:

```bash
cp .env.example .env
```

Generar la clave de la aplicación:

```bash
php artisan key:generate
```

### 8.5. Crear la base de datos

Ejecutar la siguiente instrucción en MySQL o MariaDB:

```sql
CREATE DATABASE helpdesk_rag_db
CHARACTER SET utf8mb4
COLLATE utf8mb4_unicode_ci;
```

### 8.6. Configurar la conexión a la base de datos

Modificar los siguientes parámetros del archivo `.env`:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=helpdesk_rag_db
DB_USERNAME=root
DB_PASSWORD=
```

Los valores deben ajustarse según las credenciales y la configuración del entorno local.

### 8.7. Ejecutar las migraciones

```bash
php artisan migrate
```

Verificar el estado de las migraciones:

```bash
php artisan migrate:status
```

### 8.8. Cargar los datos de demostración

```bash
php artisan db:seed
```

Los seeders incorporan los siguientes datos sintéticos:

| Información | Cantidad inicial |
|---|---:|
| Roles | 4 |
| Servicios | 6 |
| Categorías | 6 |
| Prioridades | 4 |
| Estados | 5 |
| Usuarios de prueba | 6 |
| Tickets de prueba | 3 |
| Artículos de conocimiento | 4 |

Estos datos se utilizan para la demostración y validación inicial del sistema.

### 8.9. Configurar Google Gemini

Configurar las variables correspondientes en el archivo `.env`:

```env
GEMINI_API_KEY=TU_CLAVE_API
GEMINI_TIMEOUT=45
GEMINI_TEMPERATURE=0.2
GEMINI_MAX_OUTPUT_TOKENS=2048
```

Configurar también la variable `GEMINI_MODEL` con un identificador de modelo disponible y compatible con la cuenta utilizada.

La clave API puede obtenerse desde Google AI Studio:

https://aistudio.google.com/

Por motivos de seguridad, no se debe publicar la clave API ni el archivo `.env` en GitHub.

Después de modificar las variables de entorno, ejecutar:

```bash
php artisan config:clear
```

### 8.10. Instalar dependencias del frontend

```bash
npm install
```

Compilar los recursos:

```bash
npm run build
```

### 8.11. Ejecutar la aplicación

```bash
php artisan serve
```

Ingresar desde el navegador a:

http://127.0.0.1:8000

## 9. Roles del sistema

| Rol | Responsabilidad |
|---|---|
| Solicitante | Registrar y consultar sus incidencias. |
| Técnico | Diagnosticar, atender y resolver tickets asignados. |
| Supervisor | Asignar técnicos y supervisar la atención de incidencias. |
| Administrador | Supervisar la plataforma y consultar información administrativa. |

Los permisos de acceso se encuentran controlados mediante roles, middleware y políticas de autorización.

## 10. Funcionamiento del asistente RAG

El asistente utiliza la información almacenada en la base de conocimiento para generar recomendaciones relacionadas con las incidencias registradas.

El flujo de funcionamiento es el siguiente:

1. Selección de un ticket de soporte.
2. Preparación de la búsqueda utilizando los datos del ticket.
3. Recuperación de artículos mediante FULLTEXT.
4. Búsqueda complementaria mediante filtros por servicio y categoría.
5. Construcción del contexto y del prompt.
6. Envío de la solicitud a Google Gemini.
7. Generación de una recomendación.
8. Revisión de la recomendación por un usuario autorizado.
9. Registro de la evaluación y las fuentes utilizadas.

La recuperación considera un máximo de cinco artículos activos, evitando fuentes duplicadas.

Las recomendaciones pueden ser aceptadas, modificadas o descartadas.

La decisión final sobre la solución de una incidencia corresponde al personal de soporte técnico.

## 11. Seguridad

La aplicación incorpora los siguientes mecanismos de seguridad:

- Autenticación mediante sesiones.
- Almacenamiento de contraseñas mediante hash.
- Autorización mediante roles.
- Políticas de acceso a los recursos.
- Validación de formularios del lado del servidor.
- Protección frente a CSRF.
- Escape de contenido mediante Blade.
- Consultas parametrizadas mediante Eloquent y Query Builder.
- Validación de archivos adjuntos.
- Protección de credenciales mediante variables de entorno.
- Registro de acciones de auditoría.

## 12. Pruebas automatizadas

Para ejecutar las pruebas se recomienda utilizar una base de datos independiente del entorno principal.

Crear una base de datos de pruebas:

```sql
CREATE DATABASE helpdesk_rag_db_test
CHARACTER SET utf8mb4
COLLATE utf8mb4_unicode_ci;
```

Verificar que la configuración del archivo `phpunit.xml` utilice la base de datos de pruebas correspondiente.

Ejecutar las pruebas disponibles:

```bash
php artisan test
```

No se debe utilizar la base de datos principal para ejecutar pruebas que puedan modificar o eliminar información.

Las pruebas relacionadas con servicios externos pueden utilizar respuestas simuladas para evitar el consumo innecesario de la API.

## 13. Verificación funcional

Para comprobar el funcionamiento de la aplicación se recomienda realizar las siguientes actividades:

1. Iniciar sesión con un usuario de demostración.
2. Registrar un ticket de soporte.
3. Consultar el ticket desde la bandeja.
4. Asignar un técnico responsable.
5. Actualizar el estado de la incidencia.
6. Registrar el diagnóstico y seguimiento.
7. Consultar la base de conocimiento.
8. Generar una recomendación mediante el asistente RAG.
9. Revisar y registrar una decisión sobre la recomendación.
10. Registrar la solución y verificar el historial del ticket.

## 14. Limitaciones del segundo avance

- Conjunto reducido de datos sintéticos.
- Evaluación experimental preliminar.
- Comparación entre LLM sin recuperación de contexto y RAG pendiente.
- Funciones administrativas parcialmente implementadas.
- Dependencia de un proveedor externo de inteligencia artificial.
- Recuperación textual sin implementación de embeddings ni almacenamiento vectorial.

## 15. Estado del proyecto

**Segundo avance – Semana 11**

Aplicación web funcional desarrollada con Laravel, arquitectura MVC, MySQL e integración inicial con inteligencia artificial.

El proyecto se encuentra en desarrollo académico y los resultados experimentales obtenidos hasta esta etapa son preliminares.

## 16. Integrantes – Grupo 02

- Flores Vásquez, Walter Jeanpierre.
- Prado Rímac, Dastin Joel.
- Chávez Huingo, Luis Angel.
- Salinas Pinedo, Carlos Yampier.
- Olortigue Gil, Sander Sleyther.

## 17. Información académica

- **Universidad:** Universidad Nacional del Santa.
- **Escuela profesional:** Ingeniería de Sistemas e Informática.
- **Curso:** Aplicaciones Distribuidas I.
- **Docente:** Dr. Mirko Manrique Ronceros.
- **Grupo:** 02.
- **Unidad:** II.
- **Proyecto:** HelpDesk RAG.
