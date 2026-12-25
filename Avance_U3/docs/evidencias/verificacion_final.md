# Verificación final — HelpDesk RAG (Avance U3)

**Fecha:** 25/12/2026  
**Árbol verificado:** `GRUPO_02/Avance_U3` (rama local `u3`, sin remoto ni CI).  
**Objetivo:** dejar constancia de las comprobaciones ejecutadas antes del cierre y de la entrega limpia. No se modificó `GRUPO_02/HelpDesRAG/htdocs/`, `HelpDesRAG.zip` ni `AUDITORIA_K6`.

## 1. Calidad de código y pruebas

| Comprobación | Comando | Resultado |
|---|---|---|
| Estilo Laravel Pint | `vendor\bin\pint --test` | `passed` (25/12/2026; incluye `06_Investigacion/resultados/calcular_intervalos.php`; el hash vigente está en `06_Investigacion/resultados/README.md`) |
| Suite completa | `php artisan test` | **219 passed / 1769 assertions**, 0 fallos; **189,24 s** (25/12/2026) |
| E2E navegador | `npm run e2e` (Playwright Core + Chrome/Edge + stub Gemini) | `resultado: ok`, 17 pasos, **90 613 ms** (25/12/2026, re-ejecución tras corregir la CSP), 1 llamada al stub, 0 errores JavaScript, `post_sin_csrf_http: 419`, `acceso_admin_solicitante_http: 403` |
| CSP en importación de KB | Revisión de vistas y E2E posterior | Scripts movidos a `public/assets/js/kb-importar.js`; sin `<script>` inline en `kb/importar.blade.php` ni `kb/importar_preview.blade.php`; el filtro de categorías por servicio opera sin errores de CSP |

Evidencia E2E: `docs/evidencias/e2e/resultados_e2e.json` y 10 capturas PNG.  
Detalle de suites, casos y brechas: `docs/pruebas.md` y `docs/trazabilidad.md`.

## 2. Sitio público

| Comprobación | Resultado |
|---|---|
| URL | `https://u3-helpdeskrag.infinityfree.me/login` |
| Fecha y método | 25/12/2026, navegador real (Playwright/Chrome) |
| Alcance verificado | Reto JavaScript de InfinityFree superado; login con cuenta de **Administrador**; dashboard con módulos U3; **0 errores JavaScript** |
| Evidencia | `docs/evidencias/despliegue_publico/01_login_publico.png` y `02_dashboard_admin_publico.png` |
| Cuentas de evaluación | Una por rol (Administrador, Supervisor TI, Técnico 1, Técnico 2, Solicitante docente y Solicitante registro) en `PRODUCTO/IMPORTANTE.txt`, documento privado fuera del repositorio y de la entrega; contraseñas no reproducidas |
| No verificado en producción | Flujos de escritura y el resto de roles; esos flujos están cubiertos en local por la suite y el E2E |

## 3. Experimento y artefactos

| Comprobación | Resultado |
|---|---|
| Corrida principal `u3-formal-reducido-flashlite-2026-12-21` | 27 filas (9 casos × 3 métodos); 24 exitosas / 3 errores; `validacion.json` 6/6 OK; `metricas.json`, `intervalos.json`, `tabla_intervalos.md`. |
| Corrida de incidencia `u3-formal-reducido-2026-12-21` | 30 filas (10 casos × 3 métodos); 16 exitosas / 14 errores; `validacion.json` 6/6 OK. |
| Evaluación humana | Cuadernillos ciegos de 24 y 16 ítems en `06_Investigacion/resultados/`; **sin calificaciones reales** (GAP-03). |
| Reproducibilidad | Paquete de la corrida principal (27 ejecuciones, 27 prompts, 27 respuestas) copiado a `06_Investigacion/resultados/reproducibilidad_principal_flashlite/`; excluido `mapa_metodos.csv` por confidencialidad (ver `NOTA_EXPORTACION.md`). |
| Verificaciones de modelo | 5 registros de `ia:verificar-modelo` en `06_Investigacion/resultados/verificaciones_modelo/`; sin API key. |

## 4. Base de datos portable

- `database/script_sql.sql`: cargado en base temporal → 15 tablas (14 de negocio + `migrations`), 8 filas en `migrations`, índice FULLTEXT `idx_kb_busqueda_rag` de 4 columnas, 4 campos `archivo_*` y 0 artículos.
- `database/dump.sql`: la versión entregada es la **versionada en Git** (esquema + datos semilla sintéticos), restaurada en base temporal vacía → 15 tablas, 8 migraciones, 6 usuarios, 4 artículos, 3 tickets y 4 campos `archivo_*`. Ninguna modificación local posterior del archivo se versionó ni se incluyó en la entrega o en el ZIP.
- Las bases temporales se eliminaron. No se ejecutaron sobre `helpdesk_rag_db`. Detalle en `docs/base_de_datos.md` y `docs/despliegue.md`.

## 5. Protección de rutas y revisión de secretos

| Elemento | Verificación |
|---|---|
| `GRUPO_02/HelpDesRAG.zip` | SHA-256 `999D687E40C7694181073A4DF5962068A6C8D2D75CDF68DF56460041205FB04C` (8 710 512 bytes; fecha 30/11/2026), igual al registrado en `docs/00_inventario.md`. No sobrescrito. |
| `GRUPO_02/HelpDesRAG/htdocs/` | Sin ediciones, movimientos ni copias a la entrega. |
| `.env` | No versionado; ausente de `Entregas/U3/` y del ZIP limpio. `.env.example` mantiene vacíos `APP_KEY`, `GEMINI_API_KEY` y `DB_PASSWORD`. |
| `IMPORTANTE.txt` | Privado, fuera de `GRUPO_02`, de `Entregas/U3/` y del ZIP; contiene las cuentas del sitio público y no se reproducen sus contraseñas en documentos, capturas ni commits. |
| Logs, `storage/app/private`, `vendor/`, `node_modules/` | Excluidos de Git, de `Entregas/U3/` y del ZIP limpio. |
| `mapa_metodos.csv` | Ausente de `06_Investigacion/resultados/`, `Entregas/U3/` y del ZIP limpio; permanece solo en `storage/app/private/evaluacion_humana/` local. |
| Claves o secretos | Búsqueda de patrones (`AIza…`, `key=`, `.env`) en artefactos de resultados y entregables sin coincidencias. |
| k6 | Fuera de alcance; `AUDITORIA_K6` y `helpers/report.js` intactos. |

## 6. Documentos y artefactos generados

- Informe U3: `docs/informe_u3.md`, `docs/Informe_U3_HelpDesk_RAG.docx`, `docs/Informe_U3_HelpDesk_RAG.pdf` (17 páginas, revisado visualmente).
- Artículo: `06_Investigacion/articulo.md`, `articulo.docx`, `articulo.pdf` (13 páginas, revisado visualmente), 4 figuras PNG y dataset versionado.
- Generación de documentos: DOCX con `docs/md_a_docx_u3.py` (`python-docx` + Pillow); PDF finales con `docs/md_a_pdf_u3.py` y `docs/render_pdf_u3.mjs` (Markdown → HTML + portada; render A4 con Chromium/Playwright). La automatización de Word COM no completó la exportación en el entorno local, por lo que se usó este flujo reproducible.
- Capturas actuales: `docs/capturas_u3/` (12 capturas de interfaz + `erd.png`, 25/12/2026).
- Sustentación: `docs/sustentacion/guion_demo.md`, `checklist.md`, `ensayo_demo.md`, `Presentacion_Final.pptx` y `Presentacion_Final.pdf` (12 diapositivas, exportada con PowerPoint COM y revisada visualmente).
- Entrega: `Entregas/U3/01..07` y `Entregas/U3/README.md`; ZIP limpio en `Respaldos/despliegue/HelpDesRAG_ENTREGA_LIMPIA.zip`.

## 7. Declaraciones de cierre

- **API REST:** no aplica; la aplicación es un monolito MVC con rutas web y no expone endpoints REST.
- **Turnitin:** exceptuado por indicación del docente; no se generó ni adjuntó comprobante y el punto de la rúbrica (1/20) se otorga a favor del grupo.
- **Brechas declaradas que se mantienen:** RNF09 parcial (sin prueba de carga formal), RNF11 parcial (sin remoto/CI), GAP-03 (sin notas humanas reales), GAP-04 (dataset de 30 casos), GAP-08 (cuota e inestabilidad de Gemini), GAP-10 (corrida principal n = 9), avisos de dependencias sin actualizar (73 en 12 paquetes, 10 alta / 51 media / 12 baja) y verificación del sitio público limitada a login y dashboard de Administrador. Ninguna se presenta como resuelta.
