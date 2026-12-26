-- =====================================================================
-- HelpDesk RAG - Avance U3 (Semana 12)
-- Respaldo SQL consolidado de la base de datos (esquema + datos semilla)
-- Motor: MySQL / MariaDB, InnoDB, utf8mb4 / utf8mb4_unicode_ci
-- Generado desde helpdesk_rag_db_dumpcheck (migrate:fresh --seed) el 21/12/2026.
--
-- Restauración en una base nueva:
--   mysql -u root -e "CREATE DATABASE helpdesk_rag_db_u3 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
--   mysql -u root helpdesk_rag_db_u3 < database/dump.sql
--
-- No contiene claves API, logs ni datos personales; usuarios y datos son sintéticos.
-- Las contraseñas se almacenan hasheadas (bcrypt) por los seeders.
-- =====================================================================
/*M!999999\- enable the sandbox mode */ 

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;
DROP TABLE IF EXISTS `asistente_rag_evaluaciones`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `asistente_rag_evaluaciones` (
  `id_evaluacion_rag` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `id_ticket` int(10) unsigned NOT NULL,
  `id_articulo_recuperado` int(10) unsigned DEFAULT NULL,
  `id_tecnico_evaluador` int(10) unsigned DEFAULT NULL,
  `metodo_ia` enum('Recuperacion_KB','LLM_Sin_Contexto','Asistente_RAG') NOT NULL DEFAULT 'Asistente_RAG',
  `proveedor` varchar(40) DEFAULT NULL,
  `modelo_utilizado` varchar(80) DEFAULT NULL,
  `categoria_sugerida` varchar(100) DEFAULT NULL,
  `prioridad_sugerida` varchar(40) DEFAULT NULL,
  `servicio_sugerido` varchar(100) DEFAULT NULL,
  `posible_causa` text DEFAULT NULL,
  `solucion_recomendada` text DEFAULT NULL,
  `decision_tecnico` enum('Pendiente','Aceptada','Modificada','Descartada') NOT NULL DEFAULT 'Pendiente',
  `solucion_final_tecnico` text DEFAULT NULL,
  `tiempo_procesamiento_ms` int(11) NOT NULL DEFAULT 0,
  `es_dato_sintetico` tinyint(1) NOT NULL DEFAULT 0,
  `prompt_enviado` longtext DEFAULT NULL,
  `respuesta_cruda` longtext DEFAULT NULL,
  `respuesta_estructurada` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`respuesta_estructurada`)),
  `estado` varchar(20) NOT NULL DEFAULT 'pendiente',
  `error_mensaje` text DEFAULT NULL,
  `tokens_entrada` int(11) DEFAULT NULL,
  `tokens_salida` int(11) DEFAULT NULL,
  `parametros` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`parametros`)),
  `confianza` decimal(5,2) DEFAULT NULL,
  `fecha_evento` timestamp NOT NULL DEFAULT current_timestamp(),
  `fecha_decision` timestamp NULL DEFAULT NULL,
  `comentario_tecnico` text DEFAULT NULL,
  PRIMARY KEY (`id_evaluacion_rag`),
  KEY `fk_rag_articulo` (`id_articulo_recuperado`),
  KEY `fk_rag_tecnico` (`id_tecnico_evaluador`),
  KEY `idx_rag_ticket_estado` (`id_ticket`,`estado`),
  CONSTRAINT `fk_rag_articulo` FOREIGN KEY (`id_articulo_recuperado`) REFERENCES `base_conocimiento` (`id_articulo`) ON DELETE SET NULL,
  CONSTRAINT `fk_rag_tecnico` FOREIGN KEY (`id_tecnico_evaluador`) REFERENCES `usuarios` (`id_usuario`) ON DELETE SET NULL,
  CONSTRAINT `fk_rag_ticket` FOREIGN KEY (`id_ticket`) REFERENCES `tickets` (`id_ticket`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `asistente_rag_evaluaciones` WRITE;
/*!40000 ALTER TABLE `asistente_rag_evaluaciones` DISABLE KEYS */;
/*!40000 ALTER TABLE `asistente_rag_evaluaciones` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `asistente_rag_fuentes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `asistente_rag_fuentes` (
  `id_fuente` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `id_evaluacion_rag` int(10) unsigned NOT NULL,
  `id_articulo` int(10) unsigned NOT NULL,
  `posicion` int(11) NOT NULL,
  `score` decimal(8,4) DEFAULT NULL,
  `fragmento` text DEFAULT NULL,
  `fecha_recuperacion` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_fuente`),
  UNIQUE KEY `uq_rag_fuente_articulo` (`id_evaluacion_rag`,`id_articulo`),
  KEY `fk_rag_fuente_articulo` (`id_articulo`),
  CONSTRAINT `fk_rag_fuente_articulo` FOREIGN KEY (`id_articulo`) REFERENCES `base_conocimiento` (`id_articulo`) ON DELETE CASCADE,
  CONSTRAINT `fk_rag_fuente_evaluacion` FOREIGN KEY (`id_evaluacion_rag`) REFERENCES `asistente_rag_evaluaciones` (`id_evaluacion_rag`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `asistente_rag_fuentes` WRITE;
/*!40000 ALTER TABLE `asistente_rag_fuentes` DISABLE KEYS */;
/*!40000 ALTER TABLE `asistente_rag_fuentes` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `auditoria`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `auditoria` (
  `id_auditoria` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `id_usuario` int(10) unsigned DEFAULT NULL,
  `modulo` varchar(60) NOT NULL,
  `accion` varchar(80) NOT NULL,
  `descripcion_evento` text NOT NULL,
  `ip_origen` varchar(45) NOT NULL DEFAULT '127.0.0.1',
  `user_agent` varchar(255) DEFAULT NULL,
  `fecha_evento` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_auditoria`),
  KEY `fk_auditoria_usuario` (`id_usuario`),
  KEY `idx_auditoria_modulo_accion` (`modulo`,`accion`),
  KEY `idx_auditoria_fecha` (`fecha_evento`),
  CONSTRAINT `fk_auditoria_usuario` FOREIGN KEY (`id_usuario`) REFERENCES `usuarios` (`id_usuario`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `auditoria` WRITE;
/*!40000 ALTER TABLE `auditoria` DISABLE KEYS */;
INSERT INTO `auditoria` VALUES
(1,1,'Tickets','REGISTRO_TICKET','Usuario registró el ticket TKT-2026-0001 (Sistemas Institucionales)','127.0.0.1',NULL,'2026-12-22 02:17:43'),
(2,3,'Supervisión','ASIGNAR_TECNICO','Supervisor asignó TKT-2026-0001 al técnico Técnico Demo Uno','127.0.0.1',NULL,'2026-12-22 02:17:43');
/*!40000 ALTER TABLE `auditoria` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `base_conocimiento`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `base_conocimiento` (
  `id_articulo` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `codigo_articulo` varchar(20) NOT NULL,
  `id_servicio` int(10) unsigned NOT NULL,
  `id_categoria` int(10) unsigned NOT NULL,
  `id_autor` int(10) unsigned NOT NULL,
  `tipo_documento` enum('Manual','Procedimiento','FAQ','Solucion_Anterior','Doc_Tecnica') NOT NULL,
  `titulo` varchar(180) NOT NULL,
  `sintomas_problema` text NOT NULL,
  `pasos_solucion` text NOT NULL,
  `palabras_clave` varchar(200) NOT NULL,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `archivo_original` varchar(255) DEFAULT NULL,
  `archivo_ruta` varchar(255) DEFAULT NULL,
  `archivo_hash` char(64) DEFAULT NULL,
  `archivo_mime` varchar(100) DEFAULT NULL,
  `archivo_tamano` int(10) unsigned DEFAULT NULL,
  `documento_grupo` varchar(64) DEFAULT NULL,
  `fecha_publicacion` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_articulo`),
  UNIQUE KEY `base_conocimiento_codigo_articulo_unique` (`codigo_articulo`),
  KEY `fk_kb_servicio` (`id_servicio`),
  KEY `fk_kb_categoria` (`id_categoria`),
  KEY `fk_kb_autor` (`id_autor`),
  KEY `idx_kb_documento_grupo` (`documento_grupo`),
  FULLTEXT KEY `idx_kb_busqueda_rag` (`titulo`,`sintomas_problema`,`pasos_solucion`,`palabras_clave`),
  CONSTRAINT `fk_kb_autor` FOREIGN KEY (`id_autor`) REFERENCES `usuarios` (`id_usuario`) ON UPDATE CASCADE,
  CONSTRAINT `fk_kb_categoria` FOREIGN KEY (`id_categoria`) REFERENCES `categorias` (`id_categoria`) ON UPDATE CASCADE,
  CONSTRAINT `fk_kb_servicio` FOREIGN KEY (`id_servicio`) REFERENCES `servicios` (`id_servicio`) ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `base_conocimiento` WRITE;
/*!40000 ALTER TABLE `base_conocimiento` DISABLE KEYS */;
INSERT INTO `base_conocimiento` VALUES
(1,'KB-2026-001',1,1,4,'Procedimiento','Restablecimiento de acceso y desbloqueo en el Sistema Académico','El usuario reporta que no puede acceder al sistema académico y al ingresar usuario y contraseña aparece un mensaje indicando que las credenciales son incorrectas.','1. Ingresar al módulo de Seguridad del Sistema Académico (Tabla SEG_USUARIOS).\n2. Verificar si el campo INTENTOS_FALLIDOS es mayor o igual a 3 (bloqueo preventivo).\n3. Reiniciar el contador de intentos a 0 y generar un token temporal de restablecimiento.\n4. Solicitar al usuario limpiar caché del navegador (Ctrl + F5) y cambiar su clave en el primer inicio.','sistema academico credenciales incorrectas usuario contrasena acceso bloqueo',1,NULL,NULL,NULL,NULL,NULL,NULL,'2026-12-22 02:17:43'),
(2,'KB-2026-002',2,2,4,'Procedimiento','Procedimiento de desbloqueo y recuperación de Correo Institucional','El usuario no puede acceder al correo institucional por bloqueo de seguridad, intentos fallidos o desconfiguración del cliente de correo.','1. Acceder al panel de administración de identidades institucionales.\n2. Comprobar si la cuenta presenta bloqueo por inicio de sesión desde ubicación inusual.\n3. Desbloquear cuenta, restablecer contraseña temporal y verificar licencia activa.\n4. Si usa cliente Outlook/Thunderbird, validar puertos IMAP (993 SSL) y SMTP (587 TLS).','correo institucional acceso bloqueo cuenta restablecimiento contrasena cliente correo',1,NULL,NULL,NULL,NULL,NULL,NULL,'2026-12-22 02:17:43'),
(3,'KB-2026-003',3,3,5,'Manual','Diagnóstico de pérdida de conectividad de red en oficinas y laboratorios','El equipo informático muestra ícono de red sin acceso a internet o no obtiene dirección IP válida.','1. Verificar estado de luces de enlace (Link/Act) en la roseta RJ45 y en el switch de distribución.\n2. Ejecutar ipconfig /release e ipconfig /renew para validar respuesta del servidor DHCP.\n3. Comprobar que el puerto del switch esté asignado a la VLAN correspondiente.','red conectividad internet wifi dhcp ip switch laboratorio',1,NULL,NULL,NULL,NULL,NULL,NULL,'2026-12-22 02:17:43'),
(4,'KB-2026-004',6,6,5,'FAQ','Solución a cola de impresión atascada en impresoras multifuncionales de red','Los documentos enviados a la impresora departamental se quedan en estado Imprimiendo y no salen.','1. En el equipo afectado, abrir services.msc y detener el servicio Spooler (Cola de impresión).\n2. Eliminar los archivos temporales dentro de C:\\Windows\\System32\\spool\\PRINTERS.\n3. Iniciar nuevamente el servicio Spooler y verificar ping hacia la IP fija de la impresora.','impresora red cola impresion atascada spooler driver',1,NULL,NULL,NULL,NULL,NULL,NULL,'2026-12-22 02:17:43');
/*!40000 ALTER TABLE `base_conocimiento` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `categorias`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `categorias` (
  `id_categoria` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `id_servicio_default` int(10) unsigned DEFAULT NULL,
  `nombre` varchar(100) NOT NULL,
  `descripcion` varchar(200) NOT NULL,
  PRIMARY KEY (`id_categoria`),
  UNIQUE KEY `categorias_nombre_unique` (`nombre`),
  KEY `fk_categoria_servicio` (`id_servicio_default`),
  CONSTRAINT `fk_categoria_servicio` FOREIGN KEY (`id_servicio_default`) REFERENCES `servicios` (`id_servicio`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `categorias` WRITE;
/*!40000 ALTER TABLE `categorias` DISABLE KEYS */;
INSERT INTO `categorias` VALUES
(1,1,'Acceso y Credenciales Incorrectas','Bloqueo de cuenta, olvido de clave o error de autenticación en sistemas'),
(2,2,'Sincronización y Bloqueo de Correo','Fallas de ingreso al correo institucional, buzón lleno o rebote SMTP'),
(3,3,'Caída de Conectividad / Sin Internet','Pérdida de conexión de red local, IP conflictiva o falla de Wi-Fi'),
(4,4,'Falla de Hardware / No Enciende','Averías físicas en fuente de poder, disco duro, memoria RAM o monitor'),
(5,5,'Instalación o Error de Software','Cierre inesperado de programas, vencimiento de licencia o actualización'),
(6,6,'Atasco o Desconfiguración de Impresora','Cola de impresión bloqueada, error de driver en red o falta de tóner');
/*!40000 ALTER TABLE `categorias` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `estados`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `estados` (
  `id_estado` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `nombre` varchar(40) NOT NULL,
  `descripcion` varchar(150) NOT NULL,
  `es_cerrado` tinyint(1) NOT NULL DEFAULT 0,
  `color_badge` varchar(30) NOT NULL DEFAULT 'primary',
  PRIMARY KEY (`id_estado`),
  UNIQUE KEY `estados_nombre_unique` (`nombre`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `estados` WRITE;
/*!40000 ALTER TABLE `estados` DISABLE KEYS */;
INSERT INTO `estados` VALUES
(1,'Abierto','Ticket registrado por el usuario solicitante, pendiente de asignación',0,'danger'),
(2,'Asignado','Ticket revisado por el supervisor y derivado a un técnico de soporte',0,'info'),
(3,'En Proceso','El técnico se encuentra diagnosticando o aplicando procedimientos',0,'warning'),
(4,'Resuelto','El técnico registró el diagnóstico y aplicó la solución a la incidencia',1,'success'),
(5,'Cerrado','Incidencia validada y archivada definitivamente en el historial',1,'dark');
/*!40000 ALTER TABLE `estados` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `migrations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `migrations` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `migration` varchar(255) NOT NULL,
  `batch` int(11) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `migrations` WRITE;
/*!40000 ALTER TABLE `migrations` DISABLE KEYS */;
INSERT INTO `migrations` VALUES
(1,'2026_11_09_000001_create_catalogos_tables',1),
(2,'2026_11_09_000002_create_usuarios_table',1),
(3,'2026_11_09_000003_create_tickets_table',1),
(4,'2026_11_09_000004_create_ticket_related_tables',1),
(5,'2026_11_09_000005_create_base_conocimiento_table',1),
(6,'2026_11_09_000006_create_asistente_rag_tables',1),
(7,'2026_11_09_000007_create_auditoria_table',1),
(8,'2026_12_20_000008_add_documento_fields_to_base_conocimiento_table',1);
/*!40000 ALTER TABLE `migrations` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `prioridades`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `prioridades` (
  `id_prioridad` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `nombre` varchar(40) NOT NULL,
  `nivel_orden` int(11) NOT NULL,
  `sla_horas` int(11) NOT NULL DEFAULT 24,
  `color_badge` varchar(30) NOT NULL DEFAULT 'secondary',
  PRIMARY KEY (`id_prioridad`),
  UNIQUE KEY `prioridades_nombre_unique` (`nombre`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `prioridades` WRITE;
/*!40000 ALTER TABLE `prioridades` DISABLE KEYS */;
INSERT INTO `prioridades` VALUES
(1,'Baja',1,48,'info'),
(2,'Media',2,24,'primary'),
(3,'Alta',3,8,'warning'),
(4,'Crítica',4,2,'danger');
/*!40000 ALTER TABLE `prioridades` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `roles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `roles` (
  `id_rol` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `nombre` varchar(50) NOT NULL,
  `descripcion` varchar(200) NOT NULL,
  PRIMARY KEY (`id_rol`),
  UNIQUE KEY `roles_nombre_unique` (`nombre`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `roles` WRITE;
/*!40000 ALTER TABLE `roles` DISABLE KEYS */;
INSERT INTO `roles` VALUES
(1,'Solicitante','Usuario institucional que registra tickets de soporte y adjunta evidencias'),
(2,'Supervisor','Revisa las incidencias entrantes y las asigna a los técnicos correspondientes'),
(3,'Tecnico','Visualiza tickets asignados, consulta base de conocimiento/RAG y registra soluciones'),
(4,'Administrador','Gestiona usuarios, roles, catálogo de servicios, categorías y auditoría');
/*!40000 ALTER TABLE `roles` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `servicios`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `servicios` (
  `id_servicio` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `codigo_servicio` varchar(20) NOT NULL,
  `nombre` varchar(100) NOT NULL,
  `descripcion` varchar(255) NOT NULL,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id_servicio`),
  UNIQUE KEY `servicios_codigo_servicio_unique` (`codigo_servicio`),
  UNIQUE KEY `servicios_nombre_unique` (`nombre`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `servicios` WRITE;
/*!40000 ALTER TABLE `servicios` DISABLE KEYS */;
INSERT INTO `servicios` VALUES
(1,'SRV-SIS','Sistemas Institucionales','Sistema Académico, intranet docente, matrícula y gestión administrativa',1),
(2,'SRV-COR','Cuentas de Usuario y Correo','Correo institucional @uns.edu.pe, Active Directory y credenciales SSO',1),
(3,'SRV-RED','Redes y Conectividad','Red cableada, Wi-Fi de campus, switches, puntos de acceso y VPN',1),
(4,'SRV-EQU','Equipos Informáticos','Computadoras de escritorio, estaciones de laboratorio y laptops asignadas',1),
(5,'SRV-SW','Software y Licencias','Sistemas operativos, suites de ofimática, antivirus y software de ingeniería',1),
(6,'SRV-IMP','Impresoras y Periféricos','Impresoras multifuncionales en red, escáneres y proyectores multimedia',1);
/*!40000 ALTER TABLE `servicios` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `ticket_evidencias`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `ticket_evidencias` (
  `id_evidencia` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `id_ticket` int(10) unsigned NOT NULL,
  `nombre_original` varchar(180) NOT NULL,
  `ruta_archivo` varchar(255) NOT NULL,
  `extension` varchar(20) NOT NULL,
  `tamano_kb` int(11) NOT NULL DEFAULT 0,
  `fecha_subida` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_evidencia`),
  KEY `fk_evidencia_ticket` (`id_ticket`),
  CONSTRAINT `fk_evidencia_ticket` FOREIGN KEY (`id_ticket`) REFERENCES `tickets` (`id_ticket`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `ticket_evidencias` WRITE;
/*!40000 ALTER TABLE `ticket_evidencias` DISABLE KEYS */;
/*!40000 ALTER TABLE `ticket_evidencias` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `ticket_historial`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `ticket_historial` (
  `id_historial` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `id_ticket` int(10) unsigned NOT NULL,
  `id_estado_anterior` int(10) unsigned DEFAULT NULL,
  `id_estado_nuevo` int(10) unsigned NOT NULL,
  `id_usuario_responsable` int(10) unsigned NOT NULL,
  `observacion` varchar(255) NOT NULL,
  `fecha_cambio` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_historial`),
  KEY `fk_hist_est_ant` (`id_estado_anterior`),
  KEY `fk_hist_est_nue` (`id_estado_nuevo`),
  KEY `fk_hist_usuario` (`id_usuario_responsable`),
  KEY `idx_hist_ticket_fecha` (`id_ticket`,`fecha_cambio`),
  CONSTRAINT `fk_hist_est_ant` FOREIGN KEY (`id_estado_anterior`) REFERENCES `estados` (`id_estado`),
  CONSTRAINT `fk_hist_est_nue` FOREIGN KEY (`id_estado_nuevo`) REFERENCES `estados` (`id_estado`),
  CONSTRAINT `fk_hist_ticket` FOREIGN KEY (`id_ticket`) REFERENCES `tickets` (`id_ticket`) ON DELETE CASCADE,
  CONSTRAINT `fk_hist_usuario` FOREIGN KEY (`id_usuario_responsable`) REFERENCES `usuarios` (`id_usuario`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `ticket_historial` WRITE;
/*!40000 ALTER TABLE `ticket_historial` DISABLE KEYS */;
INSERT INTO `ticket_historial` VALUES
(1,1,NULL,1,1,'Creación inicial del ticket por el usuario solicitante','2026-12-22 02:17:43'),
(2,1,1,2,3,'Asignado al técnico Técnico Demo Uno por el supervisor','2026-12-22 02:17:43'),
(3,2,NULL,1,2,'Creación inicial del ticket por el usuario solicitante','2026-12-22 02:17:43'),
(4,2,1,3,4,'Ticket en proceso de diagnóstico con apoyo de Base de Conocimiento','2026-12-22 02:17:43'),
(5,3,NULL,1,1,'Creación inicial del ticket por el usuario solicitante','2026-12-22 02:17:43');
/*!40000 ALTER TABLE `ticket_historial` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `ticket_seguimiento`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `ticket_seguimiento` (
  `id_seguimiento` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `id_ticket` int(10) unsigned NOT NULL,
  `id_usuario` int(10) unsigned NOT NULL,
  `comentario` text NOT NULL,
  `tipo_registro` enum('Comentario','Diagnostico','Solucion') NOT NULL DEFAULT 'Comentario',
  `fecha_registro` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_seguimiento`),
  KEY `fk_seguimiento_ticket` (`id_ticket`),
  KEY `fk_seguimiento_usuario` (`id_usuario`),
  CONSTRAINT `fk_seguimiento_ticket` FOREIGN KEY (`id_ticket`) REFERENCES `tickets` (`id_ticket`) ON DELETE CASCADE,
  CONSTRAINT `fk_seguimiento_usuario` FOREIGN KEY (`id_usuario`) REFERENCES `usuarios` (`id_usuario`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `ticket_seguimiento` WRITE;
/*!40000 ALTER TABLE `ticket_seguimiento` DISABLE KEYS */;
INSERT INTO `ticket_seguimiento` VALUES
(1,1,3,'Ticket revisado por supervisión y asignado al Técnico Demo Uno por corresponder a Sistemas Institucionales.','Comentario','2026-12-22 02:17:43'),
(2,2,4,'Se consultó el procedimiento KB-2026-002 en la base de conocimiento para desbloqueo de cuenta institucional.','Diagnostico','2026-12-22 02:17:43');
/*!40000 ALTER TABLE `ticket_seguimiento` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `tickets`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `tickets` (
  `id_ticket` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `codigo_ticket` varchar(25) NOT NULL,
  `id_solicitante` int(10) unsigned NOT NULL,
  `id_tecnico_asignado` int(10) unsigned DEFAULT NULL,
  `id_supervisor_asignador` int(10) unsigned DEFAULT NULL,
  `id_servicio` int(10) unsigned NOT NULL,
  `id_categoria` int(10) unsigned NOT NULL,
  `id_prioridad` int(10) unsigned NOT NULL,
  `id_estado` int(10) unsigned NOT NULL DEFAULT 1,
  `asunto` varchar(180) NOT NULL,
  `descripcion` text NOT NULL,
  `diagnostico_tecnico` text DEFAULT NULL,
  `solucion_aplicada` text DEFAULT NULL,
  `fecha_registro` timestamp NOT NULL DEFAULT current_timestamp(),
  `fecha_asignacion` datetime DEFAULT NULL,
  `fecha_resolucion` datetime DEFAULT NULL,
  PRIMARY KEY (`id_ticket`),
  UNIQUE KEY `tickets_codigo_ticket_unique` (`codigo_ticket`),
  KEY `fk_ticket_tecnico` (`id_tecnico_asignado`),
  KEY `fk_ticket_supervisor` (`id_supervisor_asignador`),
  KEY `fk_ticket_servicio` (`id_servicio`),
  KEY `fk_ticket_categoria` (`id_categoria`),
  KEY `fk_ticket_prioridad` (`id_prioridad`),
  KEY `idx_tickets_estado_prioridad` (`id_estado`,`id_prioridad`),
  KEY `idx_tickets_solicitante_fecha` (`id_solicitante`,`fecha_registro`),
  CONSTRAINT `fk_ticket_categoria` FOREIGN KEY (`id_categoria`) REFERENCES `categorias` (`id_categoria`) ON UPDATE CASCADE,
  CONSTRAINT `fk_ticket_estado` FOREIGN KEY (`id_estado`) REFERENCES `estados` (`id_estado`) ON UPDATE CASCADE,
  CONSTRAINT `fk_ticket_prioridad` FOREIGN KEY (`id_prioridad`) REFERENCES `prioridades` (`id_prioridad`) ON UPDATE CASCADE,
  CONSTRAINT `fk_ticket_servicio` FOREIGN KEY (`id_servicio`) REFERENCES `servicios` (`id_servicio`) ON UPDATE CASCADE,
  CONSTRAINT `fk_ticket_solicitante` FOREIGN KEY (`id_solicitante`) REFERENCES `usuarios` (`id_usuario`) ON UPDATE CASCADE,
  CONSTRAINT `fk_ticket_supervisor` FOREIGN KEY (`id_supervisor_asignador`) REFERENCES `usuarios` (`id_usuario`) ON UPDATE CASCADE,
  CONSTRAINT `fk_ticket_tecnico` FOREIGN KEY (`id_tecnico_asignado`) REFERENCES `usuarios` (`id_usuario`) ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `tickets` WRITE;
/*!40000 ALTER TABLE `tickets` DISABLE KEYS */;
INSERT INTO `tickets` VALUES
(1,'TKT-2026-0001',1,4,3,1,1,3,2,'No puedo acceder al sistema académico','No puedo acceder al sistema académico. Al ingresar mi usuario y contraseña aparece un mensaje indicando que las credenciales son incorrectas.','Se verificó en el log de autenticación que la cuenta docente superó el límite de intentos tras el cambio de semestre.',NULL,'2026-12-22 02:17:43','2026-12-21 21:17:43',NULL),
(2,'TKT-2026-0002',2,4,3,2,2,3,3,'El usuario no puede acceder al correo institucional','El usuario no puede acceder al correo institucional desde esta mañana. Solicito restablecimiento o revisión de bloqueo de cuenta.','Cuenta bloqueada preventivamente por sincronización con contraseña antigua en dispositivo móvil.',NULL,'2026-12-22 02:17:43','2026-12-21 21:17:43',NULL),
(3,'TKT-2026-0003',1,NULL,NULL,6,6,2,1,'Impresora de red de escuela no imprime actas','Al enviar documentos PDF a la impresora multifuncional de la oficina, los trabajos se quedan en cola y el equipo muestra error de conexión.',NULL,NULL,'2026-12-22 02:17:43',NULL,NULL);
/*!40000 ALTER TABLE `tickets` ENABLE KEYS */;
UNLOCK TABLES;
DROP TABLE IF EXISTS `usuarios`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `usuarios` (
  `id_usuario` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `id_rol` int(10) unsigned NOT NULL,
  `codigo_institucional` varchar(20) NOT NULL,
  `nombre_completo` varchar(120) NOT NULL,
  `email` varchar(120) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `dependencia_oficina` varchar(100) NOT NULL,
  `especialidad_ti` varchar(100) DEFAULT NULL,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `creado_en` timestamp NOT NULL DEFAULT current_timestamp(),
  `remember_token` varchar(100) DEFAULT NULL,
  PRIMARY KEY (`id_usuario`),
  UNIQUE KEY `usuarios_codigo_institucional_unique` (`codigo_institucional`),
  UNIQUE KEY `usuarios_email_unique` (`email`),
  KEY `fk_usuarios_rol` (`id_rol`),
  CONSTRAINT `fk_usuarios_rol` FOREIGN KEY (`id_rol`) REFERENCES `roles` (`id_rol`) ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

LOCK TABLES `usuarios` WRITE;
/*!40000 ALTER TABLE `usuarios` DISABLE KEYS */;
INSERT INTO `usuarios` VALUES
(1,1,'DOC-2026-01','Docente Demo (dato sintético)','docente.demo@demo.test','$2y$12$H1KfiiTwTPt56aq4RGrVTuAMkhCzdJjDAdFzJTnBAIh2pTmvuYmh.','Facultad de Ingeniería',NULL,1,'2026-12-22 02:17:40',NULL),
(2,1,'ADM-2026-02','Registro Demo (dato sintético)','registro.demo@demo.test','$2y$12$ixrPOwGLOx5w/n1UwXHLMOYU2KjlDe54TIybeQACtO6Y4dTKYP6mq','Dirección de Evaluación y Registro',NULL,1,'2026-12-22 02:17:41',NULL),
(3,2,'SUP-2026-01','Supervisor Demo (dato sintético)','supervisor.demo@demo.test','$2y$12$VbHXPjEjBRFsaxUkAx5uouWj6w4xHQLhavqPCJjG5Ivq4llFxzB4i','Oficina de Tecnologías de Información','Gestión de Servicios TI - ITIL',1,'2026-12-22 02:17:41',NULL),
(4,3,'TEC-2026-01','Técnico Demo Uno (dato sintético)','tecnico1.demo@demo.test','$2y$12$z3Sz8bfRmon3hex2h4vTKOJZrHnKm/xoDWrw/I1wzUctXGc3555im','Soporte de Sistemas y Cuentas','Sistemas Institucionales y Correo',1,'2026-12-22 02:17:42',NULL),
(5,3,'TEC-2026-02','Técnico Demo Dos (dato sintético)','tecnico2.demo@demo.test','$2y$12$3rZQh9OYFp5/5CwNX9HAKOiH4pgorTS4ZhHFlgNRJSUq5kpAS0ip2','Unidad de Redes y Hardware','Redes, Conectividad e Impresoras',1,'2026-12-22 02:17:43',NULL),
(6,4,'ADM-2026-99','Administrador Demo (dato sintético)','admin.demo@demo.test','$2y$12$tM5CYV.60mr3VOWknbxOfex1hgTW5.xAdXXcD4qrRQP4hZvjSo7la','Oficina Central de TI','Administración de Plataforma',1,'2026-12-22 02:17:43',NULL);
/*!40000 ALTER TABLE `usuarios` ENABLE KEYS */;
UNLOCK TABLES;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

