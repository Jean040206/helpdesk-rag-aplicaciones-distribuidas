# Checklist de entrega y sustentación — HelpDesk RAG (Avance U3)

**Fecha:** 25/12/2026  
**Rama:** `u3` (repositorio local en `GRUPO_02`, sin remoto ni CI por decisión E1).  
**Alcance:** verificación final de producto, documentación, evidencias, experimento, sitio público y entrega limpia.

## 1. Verificación técnica

- [x] `vendor\bin\pint --test` → `passed` (re-ejecutado el 25/12/2026; incluye `06_Investigacion/resultados/calcular_intervalos.php`).
- [x] `php artisan test` → **219 passed / 1769 assertions**, 0 fallos (25/12/2026; base `helpdesk_rag_db_test` de `phpunit.xml`; sin llamadas reales a Gemini).
- [x] E2E Playwright Core (`npm run e2e`) → `resultado: ok`, 17 pasos, **90 613 ms** (re-ejecución del 25/12/2026 tras corregir la CSP), 1 llamada al stub de Gemini, 0 errores JavaScript, `post_sin_csrf_http: 419`, `acceso_admin_solicitante_http: 403`, 10 capturas en `docs/evidencias/e2e/`.
- [x] CSP corregida: los scripts de importación de KB se movieron a `public/assets/js/kb-importar.js` (servido desde `'self'`); vistas `kb/importar.blade.php` e `kb/importar_preview.blade.php` sin `<script>` inline.
- [x] Sitio público **`https://u3-helpdeskrag.infinityfree.me/login`** verificado el 25/12/2026 con navegador real: reto JavaScript del hosting superado, login de Administrador correcto, dashboard con módulos U3 y 0 errores JavaScript; 2 capturas en `docs/evidencias/despliegue_publico/`. Cuentas por rol en `PRODUCTO/IMPORTANTE.txt` (privado, fuera de la entrega). No se probaron flujos de escritura ni otros roles en producción.
- [x] `SeguridadMatrizTest` (9 pruebas): IDOR solicitante/solicitante y técnico/técnico, permisos KB, bloqueo de rutas admin e invitados, CSRF real 419.
- [x] Experimento: `rag:validar --estricto --guardar` → **6/6 OK** en la corrida principal (`u3-formal-reducido-flashlite-2026-12-21`, 27 filas, 24 exitosas) y en la corrida de incidencia (`u3-formal-reducido-2026-12-21`, 30 filas, 16 exitosas).
- [x] `rag:metrics`, `calcular_intervalos.php`, `rag:evaluacion-humana exportar` (cuadernillos ciegos de 24 y 16 ítems) y `rag:reproducibilidad` (paquete de 27 ejecuciones, 27 prompts y 27 respuestas) generados y copiados a `06_Investigacion/resultados/`.
- [x] Base de datos: `database/script_sql.sql` (esquema, 15 tablas, 8 migraciones) y `database/dump.sql` (esquema + datos semilla) validados en bases temporales; bases temporales eliminadas.
- [x] Informe U3: `docs/informe_u3.md`, `docs/Informe_U3_HelpDesk_RAG.docx` y `.pdf`.
- [x] Artículo: `06_Investigacion/articulo.md`, `articulo.docx` y `articulo.pdf`, con 4 figuras PNG y dataset versionado.
- [x] PDF finales generados con `docs/md_a_pdf_u3.py` + `docs/render_pdf_u3.mjs` (Markdown → HTML + portada; render A4 con Chromium/Playwright) y revisados visualmente: informe 17 páginas, artículo 13 páginas (25/12/2026).
- [x] Documentación técnica completa: `arquitectura.md`, `erd.md`, `base_de_datos.md`, `seguridad.md`, `pruebas.md`, `trazabilidad.md`, `asistente_rag.md`, `manual_tecnico.md`, `manual_usuario.md`, `despliegue.md` y documentos `00_*`.

## 2. Requisitos

- [x] **12/12 RF cumplidos** (RF02 con TXT excluido por seguridad; RF08 con gestión para Supervisor/Administrador y consulta para Técnico).
- [x] **10/12 RNF cumplidos**; parciales declarados: **RNF09** (sin prueba de carga formal; k6 fuera de alcance) y **RNF11** (Git local sin remoto/CI, decisión E1).
- [x] Trazabilidad requisito–módulo–prueba en `docs/trazabilidad.md` (219 pruebas / 1769 aserciones).
- [x] Brechas declaradas sin inventar resultados: GAP-01 (carga), GAP-02 (cobertura sin Xdebug/PCOV), GAP-03 (sin notas humanas reales), GAP-04 (dataset 30 casos), GAP-05 (stub en suite/E2E), GAP-06 (FULLTEXT MariaDB), GAP-07 (sin remoto/CI), GAP-08 (cuota/inestabilidad Gemini), GAP-10 (n = 9).
- [x] **API REST:** no aplica; la aplicación es un monolito MVC con rutas web y no expone endpoints REST. Se declara en el informe y en la documentación de arquitectura.
- [x] **Turnitin:** exceptuado por indicación del docente; no se adjunta comprobante ni se simula porcentaje. El punto de la rúbrica (1/20) se otorga a favor del grupo.

## 3. Protección de datos y secretos

- [x] `GRUPO_02/HelpDesRAG/htdocs/` no fue editado, movido ni copiado a entregables.
- [x] `GRUPO_02/HelpDesRAG.zip` conserva su SHA-256 original `999D687E…5FB04C` y no fue sobrescrito.
- [x] `Avance_U1`, `Avance_U2`, `Subir despues`, `Auditoria` y `AUDITORIA_K6` no fueron modificados (los cambios preexistentes en `Avance_U2` del árbol de trabajo no son de U3 y no se versionaron).
- [x] `.env` no está versionado ni en `Entregas/U3/` ni en el ZIP limpio; `.env.example` mantiene vacíos `APP_KEY`, `GEMINI_API_KEY` y `DB_PASSWORD`.
- [x] Sin logs (`*.log`), `storage/app/private`, `vendor/`, `node_modules/` ni sesiones de herramientas en Git, `Entregas/U3/` o el ZIP limpio.
- [x] `mapa_metodos.csv` (mapa ciego de evaluación humana) no está en `06_Investigacion/resultados/`, `Entregas/U3/` ni en el ZIP; solo permanece en `storage/app/private/evaluacion_humana/` local.
- [x] Revisión final de secretos en `Entregas/U3/` y en el ZIP limpio: sin `AIza…`, sin `.env`, sin `*.log`, sin `mapa_metodos.csv`.
- [x] `Entregas/U3/` y `Respaldos/` están fuera del control de versiones.
- [x] La copia entregada de `database/dump.sql` corresponde a la versión versionada en `HEAD` (esquema + datos semilla sintéticos); la modificación local posterior del archivo no se versionó ni se incluyó en la entrega ni en el ZIP.
- [x] `IMPORTANTE.txt` (cuentas del sitio público) es privado y queda fuera de `GRUPO_02`, de `Entregas/U3/` y del ZIP; no se publicaron contraseñas en documentos, capturas ni commits.

## 4. Estructura de la entrega (`PRODUCTO/Entregas/U3/`)

- [x] `01_Informe/`: `Informe_U3_HelpDesk_RAG.pdf`, `.docx`, `informe_u3.md`.
- [x] `02_Codigo_Fuente/`: `Avance_U3/` exportado limpio desde Git (commit final de la rama `u3`) + `LEEME.md`.
- [x] `03_Base_Datos/`: `script_sql.sql`, `dump.sql` (versión versionada sintética), `migrations/` (8), `base_de_datos.md`, `erd.md` y `LEEME.md`.
- [x] `04_Evidencias/`: `e2e/` (10 PNG + `resultados_e2e.json`), `evidencias/` (F1–F3, verificación final y `despliegue_publico/` con 2 PNG del sitio público), `capturas_u3/` (13 PNG actuales del 25/12/2026), `manuales/` (manuales públicos de muestra y su README) y `verificacion_final.md`.
- [x] `05_Documentacion/`: documentación técnica completa (`docs/*.md`), `README.md`, scripts de generación (`md_a_docx_u3.py`, `md_a_pdf_u3.py`, `render_pdf_u3.mjs`), `Informe_U3` (md/docx/pdf), `evaluacion/rubrica_evaluacion_humana.md`, `sustentacion/` (incluye `ensayo_demo.md` y `Presentacion_Final.pptx/.pdf`), `historico_U2/` (material histórico etiquetado, sin rotular como actual) y copias de `capturas_u3/`, `evidencias/` (con `despliegue_publico/`) y `manuales/` para que los enlaces relativos de la documentación resuelvan dentro de la entrega.
- [x] `06_Investigacion/`: artículo (md/docx/pdf), `dataset/`, `evaluacion/`, `figuras/` (4 PNG + script), `resultados/` (corridas + intervalos + cuadernillos ciegos + verificaciones de modelo + reproducibilidad sin mapa) y `README.md`.
- [x] `07_Sustentacion/`: `guion_demo.md`, `checklist.md`, `ensayo_demo.md`, `Presentacion_Final.pptx`, `Presentacion_Final.pdf` y `LEEME.md`.
- [x] `Entregas/U3/README.md`: inventario y trazabilidad de la entrega.
- [x] `Respaldos/despliegue/HelpDesRAG_ENTREGA_LIMPIA.zip`: copia limpia del código fuente (mismo contenido que `02_Codigo_Fuente/Avance_U3`, sin `.env`, logs, `vendor`, `node_modules`, `storage/app/private` ni `mapa_metodos.csv`); SHA-256 actualizado en `README.md` y `LEEME.md`.

## 5. Verificación rápida antes de entregar (comandos)

```powershell
cd GRUPO_02\Avance_U3
vendor\bin\pint --test
php artisan test

# Revisión de archivos prohibidos en la entrega (debe devolver vacío)
# Nota: storage/app/private/.gitignore es el marcador de directorio de Laravel; no es dato privado.
Get-ChildItem ..\..\Entregas\U3 -Recurse -File -Force |
  Where-Object {
    $_.Name -in '.env','mapa_metodos.csv' -or
    ($_.Name -like '.env.*' -and $_.Name -ne '.env.example') -or
    $_.Extension -eq '.log' -or
    $_.FullName -match '\\vendor\\|\\node_modules\\' -or
    ($_.FullName -match '\\storage\\app\\private\\' -and $_.Name -ne '.gitignore')
  }

# Hash del ZIP original protegido (debe coincidir con el de 00_inventario.md)
Get-FileHash ..\HelpDesRAG.zip -Algorithm SHA256
```

## 6. Limitaciones declaradas (no ocultar en la sustentación)

- Resultados exploratorios: n = 9, un modelo efectivo por corrida, intervalos amplios; no se afirma superioridad estadística del RAG.
- Prioridad: 22,2 % en `Asistente_RAG` y 0 % en los demás métodos.
- Sin notas de evaluadores humanos reales (cuadernillo y consolidación listos; no se simulan).
- Cuota gratuita de Gemini (20 solicitudes/día/modelo) e inestabilidad 503/429/timeout; corrida principal reducida a 9 casos.
- RNF09 parcial (sin prueba de carga formal; k6 fuera de alcance y `AUDITORIA_K6` intacto).
- RNF11 parcial (Git local sin remoto/CI; el grupo publicará al finalizar).
- `composer audit --locked` reporta 73 avisos en 12 paquetes; dependencias no actualizadas en U3.
- Sin OCR para PDF escaneados.
- El sitio público se verificó solo en login y dashboard de Administrador (25/12/2026); los flujos de escritura y el resto de roles no se probaron en producción. No se tocó `HelpDesRAG/htdocs/` ni `HelpDesRAG.zip`.
- Turnitin no se presenta porque el docente lo exceptuó; el punto de rúbrica se otorga a favor. No se simula porcentaje de similitud.
