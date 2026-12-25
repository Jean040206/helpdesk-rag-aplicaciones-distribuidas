
# HelpDesk RAG – Primer avance

Proyecto desarrollado por el Grupo 02 para el curso de Aplicaciones Distribuidas I de la Universidad Nacional del Santa.

## Descripción

HelpDesk RAG es una aplicación web orientada a la gestión de tickets de soporte TI.

Durante el primer avance se desarrolló un prototipo navegable conectado a una base de datos MySQL, que permite registrar, consultar y visualizar incidencias de soporte tecnológico.

## Tecnologías utilizadas

- PHP
- PDO (PHP Data Objects)
- HTML5
- CSS3
- JavaScript
- MySQL
- XAMPP
- Git y GitHub

## Funcionalidades del primer avance

- Visualización del dashboard.
- Pantalla de inicio de sesión.
- Registro de tickets.
- Persistencia de información en MySQL.
- Consulta de tickets registrados.
- Visualización del detalle de un ticket.
- Consulta de la base de conocimiento.
- Visualización de indicadores y registros de auditoría.

## Estructura del proyecto

El código correspondiente al primer avance se encuentra en:

`GRUPO_02/Avance_U1/`

```text
Avance_U1/
├── assets/
├── config/
│   └── database.php
├── database/
│   └── DataBase.sql
├── src/
│   ├── config/
│   │   └── db.php
│   ├── includes/
│   ├── index.php
│   ├── login.php
│   ├── nuevo_ticket.php
│   ├── tickets.php
│   ├── detalle_ticket.php
│   └── base_conocimiento.php
└── README.md
```

## Base de datos

La base de datos se denomina `helpdesk_rag_db` y está conformada por 13 tablas:

1. roles
2. usuarios
3. servicios
4. categorias
5. prioridades
6. estados
7. tickets
8. ticket_evidencias
9. ticket_seguimiento
10. ticket_historial
11. base_conocimiento
12. asistente_rag_evaluaciones
13. auditoria

El script SQL se encuentra en:

`database/DataBase.sql`

Este archivo contiene la estructura de la base de datos y los datos iniciales utilizados para la demostración del prototipo.

## Requisitos de instalación

- XAMPP instalado.
- Apache y MySQL.
- PHP con la extensión PDO MySQL habilitada.
- Navegador web.
- Git (opcional, si se descarga el repositorio como ZIP).

## Instalación y ejecución

### 1. Descargar el proyecto

Clonar el repositorio mediante Git:

```bash
git clone https://github.com/Jean040206/helpdesk-rag-aplicaciones-distribuidas.git
```

También es posible descargar el repositorio como archivo ZIP.

### 2. Copiar el proyecto a XAMPP

Copiar la carpeta `Avance_U1` dentro del directorio `htdocs` de XAMPP.

```text
C:\xampp\htdocs\Avance_U1\
```

### 3. Iniciar los servicios

Abrir el panel de control de XAMPP e iniciar:

- Apache.
- MySQL.

### 4. Importar la base de datos

Ingresar a phpMyAdmin:

http://localhost/phpmyadmin/

Importar el archivo:

`database/DataBase.sql`

Verificar que se haya creado la base de datos `helpdesk_rag_db` con sus 13 tablas.

### 5. Configurar la conexión

Revisar el archivo:

`config/database.php`

Los parámetros utilizados en el entorno local de demostración son:

- Servidor: 127.0.0.1
- Base de datos: helpdesk_rag_db
- Usuario: root
- Contraseña: vacía
- Codificación: utf8mb4

Estos valores deben ajustarse según la configuración del entorno local.

No se deben utilizar ni publicar credenciales reales en el repositorio.

### 6. Ejecutar la aplicación

Abrir el navegador e ingresar a:

http://localhost/Avance_U1/src/

### 7. Verificar el funcionamiento

Para comprobar el funcionamiento del prototipo:

1. Acceder al dashboard.
2. Ingresar a la pantalla de registro de tickets.
3. Completar los campos requeridos.
4. Registrar un ticket.
5. Consultar el ticket desde la bandeja.
6. Verificar su persistencia en la tabla `tickets` mediante phpMyAdmin.

## Limitaciones del primer avance

El prototipo corresponde a una versión inicial destinada a comprobar la navegación, conexión PHP–MySQL y persistencia de información.

La sesión de demostración utiliza un usuario predeterminado.

La integración real con un modelo de lenguaje todavía no forma parte de este avance.

## Estado del proyecto

Primer avance – Semana 6.

Prototipo web navegable con persistencia de información en MySQL.

## Integrantes – Grupo 02

- Flores Vásquez, Walter Jeanpierre.
- Prado Rímac, Dastin Joel.
- Chávez Huingo, Luis Angel.
- Salinas Pinedo, Carlos Yampier.
- Olortigue Gil, Sander Sleyther.

## Información académica

- Universidad: Universidad Nacional del Santa.
- Escuela: Ingeniería de Sistemas e Informática.
- Curso: Aplicaciones Distribuidas I.
- Docente: Dr. Mirko Manrique Ronceros.

