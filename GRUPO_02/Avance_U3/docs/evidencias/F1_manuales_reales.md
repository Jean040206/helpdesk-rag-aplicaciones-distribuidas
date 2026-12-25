# Evidencia F1.7 — Importación de manuales reales y recuperación RAG

**Fecha:** 2026-12-20  
**Árbol:** `GRUPO_02/Avance_U3` (rama local `u3`)  
**Base de datos usada:** `helpdesk_rag_db` (entorno local de desarrollo; no se tocó `HelpDesRAG/htdocs` ni la base de producción)  
**Pruebas automatizadas:** `ImportacionDocumentoKbTest` — 5 pruebas / 81 aserciones (aprobadas).

## 1. Manuales públicos utilizados

Los archivos fuente se conservan sin modificar en [`docs/manuales/`](../manuales/README.md), junto con autoría, fuente, licencia y SHA-256.

| Archivo | Tipo | Servicio / categoría | Artículos creados |
|---|---|---|---|
| `MG258-GuiaMath.pdf` | PDF (4 716 250 bytes) | `SRV-SW` — Instalación o Error de Software | 17 fragmentos: `KB-2026-005` a `KB-2026-021` |
| `arch-install-03-internet.md` | Markdown | `SRV-RED` — Caída de Conectividad / Sin Internet | 1 fragmento: `KB-2026-022` |
| `puntovivo-printer-setup.md` | Markdown | `SRV-IMP` — Atasco o Desconfiguración de Impresora | 5 fragmentos: `KB-2026-023` a `KB-2026-027` |

- El PDF se fragmentó por bloques de párrafos (máximo 9000 caracteres por artículo); los 17 fragmentos comparten el mismo archivo, hash, mime y tamaño.
- Los `.md` se fragmentaron por encabezados `##`; `puntovivo-printer-setup.md` generó Introducción + 4 secciones.
- Cada artículo guarda: `archivo_original`, `archivo_ruta` (`documentos_kb/{sha256}.{ext}`), `archivo_hash`, `archivo_mime`, `archivo_tamano` y `documento_grupo` (UUID de la importación).
- Los originales quedaron en `storage/app/private/documentos_kb/` (ignorado por Git) con el mismo SHA-256 del archivo fuente.

## 2. Flujo ejecutado

Se levantó `php artisan serve` en `127.0.0.1:8123` y se ejecutó el flujo real por HTTP con sesión del Supervisor (`supervisor.demo@demo.test`):

1. `GET /login` + `POST /login` (sesión y CSRF reales).
2. `GET /kb/importar` → `POST /kb/importar` (multipart) → vista previa con fragmentos extraídos.
3. `POST /kb/importar/confirmar` → artículos creados, redirección a `/kb/{id}` con mensaje de confirmación.

No se registraron cookies, contraseñas ni tokens en esta evidencia.

## 3. Auditoría registrada

Tres eventos `IMPORTAR_DOCUMENTO_KB` en la tabla `auditoria` (módulo `Base de conocimiento`):

- `Se importó el documento "MG258-GuiaMath.pdf" (17 fragmento(s), hash a36b9b39f026).`
- `Se importó el documento "arch-install-03-internet.md" (1 fragmento(s), hash 99a64ddef65f).`
- `Se importó el documento "puntovivo-printer-setup.md" (5 fragmento(s), hash 77cd26334669).`

## 4. Búsqueda FULLTEXT sobre los artículos importados

Consultas con `BaseConocimiento::activos()->buscar($termino)` (los resultados se muestran en la pantalla `/kb?q=...`):

| Término | Resultado |
|---|---|
| `fórmula` | Guía de Math 25.8 de LibreOffice (partes 1, 2, 3…) |
| `ecuación` | Guía de Math 25.8 de LibreOffice (partes 1, 2, 3…) |
| `operadores` | Guía de Math 25.8 de LibreOffice (partes 1, 2, 3…) |
| `wifi` | Guía de instalación de Arch Linux: conexión a Internet + artículo previo de diagnóstico de red |
| `ethernet` | Guía de instalación de Arch Linux: conexión a Internet |
| `impresora` | Configuración de impresoras de recibos (PuntoVivo): Introducción, USB en Windows, ESC/POS de red |
| `escpos` | Configuración de impresoras de recibos (PuntoVivo): Introducción, USB en Windows, ESC/POS de red |

Comprobación HTTP adicional: `GET /kb?q=impresora` devolvió 200 y listó los artículos de PuntoVivo.

## 5. Recuperación RAG (`KnowledgeRetriever`)

Se evaluó `KnowledgeRetriever::recuperar()` con tickets en memoria (sin guardarlos en la base) para comprobar que las fuentes importadas son recuperables:

| Consulta de prueba | Fuentes recuperadas (orden) |
|---|---|
| Fórmula/ecuaciones en LibreOffice Math (`SRV-SW`) | Guía de Math 25.8 (parte 9), (parte 3), (parte 12), (parte 2), (parte 5) |
| Sin conexión Wi-Fi o `ping` fallido en Linux (`SRV-RED`) | Guía de Arch Linux: conexión a Internet; diagnóstico previo de red; fragmentos de Math |
| Impresora de recibos sin imprimir / cola bloqueada (`SRV-IMP`) | PuntoVivo — Impresoras ESC/POS de red; USB en Windows; Recuperación de la cola; Aceptación física; Introducción |

## 6. Pantalla de detalle y descarga

- `GET /kb/5` (Supervisor) devolvió 200 y mostró la tarjeta **Documento original** con `MG258-GuiaMath.pdf`, tamaño, SHA-256 abreviado y botón de descarga.
- `GET /kb/5/documento` devolvió `200`, `Content-Type: application/pdf` y 4 716 250 bytes (idéntico al original).
- Las pruebas automatizadas cubren además la descarga denegada (403) para Solicitante y la autorización para Técnico.

## 7. Notas

- La importación agregó datos solo en `helpdesk_rag_db` (artículos y auditoría); no se modificaron datos previos ni se ejecutó `migrate:fresh` sobre la base de desarrollo.
- La migración `2026_12_20_000008_add_documento_fields_to_base_conocimiento_table` quedó aplicada en la base de desarrollo.
- Los archivos en `storage/app/private/documentos_kb/` no se versionan; para reproducir la importación basta con los originales de `docs/manuales/`.
