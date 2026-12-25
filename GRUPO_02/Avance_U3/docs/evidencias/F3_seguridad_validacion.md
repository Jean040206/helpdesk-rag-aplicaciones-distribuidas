# Evidencias F3 — Seguridad, E2E y validación del experimento

**Fecha:** 2026-12-21 (actualizado el 25/12/2026: corrección CSP y E2E re-ejecutado en 90 613 ms)  
**Árbol de trabajo:** `Avance_U3` (rama local `u3`, sin remoto ni push).  
**Alcance:** F3.3 (matriz de seguridad/CSRF/IDOR), F3.4 (E2E), F3.5 (validación del experimento) y F3.6 (`docs/pruebas.md`).

## 1. F3.3 — Matriz de roles, permisos, CSRF e IDOR

Suite nueva: `tests/Feature/SeguridadMatrizTest.php` (**9 pruebas**). Complementa las suites específicas de autenticación, administración y RAG con cruces de rol y accesos a recursos ajenos.

| Caso verificado | Resultado esperado |
|---|---|
| Solicitante sobre ticket de otro solicitante (`TKT-2026-0002`) | 403 en ver/editar/actualizar/eliminar/asignar/cambiar estado/comentar/generar RAG/decidir/aplicar RAG y ver evaluación RAG ajena; sin cambios ni rastros de auditoría. |
| Solicitante sobre su propio ticket abierto (`TKT-2026-0003`) | Puede ver/editar/comentar; no puede asignar, cambiar estado ni eliminar. |
| Técnico no asignado (`tecnico2`) sobre `TKT-2026-0001` | 403 en todas las operaciones del ticket y acceso RAG; el técnico asignado sí consulta ticket y evaluación. |
| Técnico asignado | Puede comentar y avanzar estado; no puede editar campos, asignar ni eliminar. |
| Supervisor, técnico y solicitante frente a administración | 403 en panel admin, usuarios, servicios y auditoría; el alta/edición/toggle no altera estado. |
| Invitados | Redirección a login en dashboard, tickets, RAG, KB, importación y administración. |
| Base de conocimiento por rol | Solicitante sin acceso; Técnico consulta/descarga activos pero no crea/edita/elimina/importa; artículos inactivos ocultos para Técnico y visibles para Supervisor/Admin. |
| CSRF real en entorno local | `POST /tickets/{id}/seguimiento` sin token o con token inválido y `Sec-Fetch-Site: cross-site` → **HTTP 419** y sin persistencia; con token de sesión válido → redirección y persistencia. |
| Formularios críticos | Login, creación de ticket, detalle (meta CSRF), alta de usuario y alta de servicio incluyen `_token`/meta. |

La prueba CSRF cambia temporalmente `app['env']` a `local` en `try/finally` porque Laravel 13 omite la verificación en entorno `testing`. El navegador real también se cubrió en el E2E (sección 2).

## 2. F3.4 — E2E con Playwright Core

- **Runner:** `e2e/run.mjs` (script `npm run e2e`), Playwright Core `^1.66.1` usando Chrome/Edge instalado en el sistema; no descarga navegadores.
- **Aislamiento:** base `helpdesk_rag_db_e2e` recreada por `e2e/preparar_db.php` y `php artisan migrate:fresh --seed`; servidor `php artisan serve` en puerto libre; Gemini sustituido por un **stub HTTP local** (`GEMINI_BASE_URL`), sin consumir API real.
- **Cobertura (17 pasos):** login Solicitante → creación de ticket `TKT-2026-0004` → verificación de CSRF (419) y acceso admin denegado (403) → Supervisor asigna técnico/prioridad y genera RAG con el stub → aplica sugerencias y registra decisión Aceptada → Técnico avanza a En Proceso y Resuelto → Solicitante cierra → Admin consulta KB (búsqueda y detalle), crea servicio `SRV-E2E`, revisa auditoría filtrada por `APLICAR_SUGERENCIAS_RAG`, revisa historial `/rag/evaluaciones` → revisión móvil 390×844 sin desbordamiento horizontal → accesibilidad básica del login → verificación de 0 errores JavaScript.
- **Evidencia:** `docs/evidencias/e2e/resultados_e2e.json` y 10 capturas PNG (`01_dashboard_solicitante.png` … `10_dashboard_movil.png`).
- **Resultado (25/12/2026, re-ejecutado tras corregir la CSP):** `resultado: ok`, duración **90 613 ms**, `stub_gemini_llamadas: 1`, `errores_javascript: []`, `post_sin_csrf_http: 419`, `acceso_admin_solicitante_http: 403`.

## 3. F3.5 — Validación del experimento

- **Comando:** `php artisan rag:validar [archivo] [--estricto] [--guardar]`.
- **Servicio:** `App\Services\Rag\Evaluacion\ValidadorExperimentoRagService`.
- **Qué valida:** dataset versionado y hash del corpus; combinaciones caso × método × repetición esperadas/observadas, faltantes y duplicadas; campos obligatorios e integridad de cada fila contra el dataset; fuentes dentro de `KB-EVAL-*`; intentos e historial; coherencia del resumen del manifiesto; `resultados.csv` contra `resultados.json`; recálculo de métricas con `MetricasRagService` y contraste con `metricas.json`. Los errores de ejecución cuentan en el denominador (`accuracy`/recuperación = 0, tasa de error incluida).
- **Pruebas:** `tests/Feature/ValidacionExperimentoRagTest.php` (**7 pruebas / 65 aserciones**): ejecución completa válida con reporte `validacion.json`; detección de filas faltantes/duplicadas; CSV alterado; `metricas.json` ausente (advertencia o error en `--estricto`); métricas alteradas; etiquetas alteradas y fuentes fuera del corpus; filas con error contadas en el denominador.

### 3.1 Resultados reales de las corridas

#### Corrida principal — `u3-formal-reducido-flashlite-2026-12-21`

- **Diseño:** 9 casos (`EVAL-001, 003, 007, 009, 012, 015, 017, 025, 030`) × 3 métodos × 1 repetición = **27 filas**; `--intentos=1`, `--espera-ms=0`, `--pausa-ms=2500`; BD `helpdesk_rag_eval_db` limpia con 18 artículos `KB-EVAL-*`; `GEMINI_MODEL=gemini-3.5-flash-lite`, `GEMINI_MODEL_FALLBACK=gemini-3.5-flash`, `GEMINI_TIMEOUT=120` por variables de entorno del proceso; `GEMINI_API_KEY` solo desde `.env`.
- **Resultado del runner:** 24 exitosas / 3 errores. `Asistente_RAG` 9/9, `LLM_Sin_Contexto` 6/9, `Recuperacion_KB` 9/9. Errores: EVAL-001 y EVAL-015 en `LLM_Sin_Contexto` (HTTP 503 en modelo principal y respaldo) y EVAL-017 en `LLM_Sin_Contexto` (cURL 28, timeout de 120 s).
- **Métricas (`rag:metrics`):**

| Método | n | Éxito | Acc. servicio | Acc. categoría | Acc. prioridad | Macro F1 | P@5 | R@5 | MRR | Latencia media (ms) |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| `Asistente_RAG` | 9 | 100,0 % | 100,0 % | 100,0 % | 22,2 % | 100,0 % | 0,267 | 1,000 | 1,000 | 6 614,56 |
| `LLM_Sin_Contexto` | 9 | 66,7 % | 66,7 % | 66,7 % | 0,0 % | 72,2 % | — | — | — | 23 991,33 |
| `Recuperacion_KB` | 9 | 100,0 % | 100,0 % | 100,0 % | 0,0 % | 100,0 % | 0,267 | 1,000 | 1,000 | 55,44 |

- **Validación (`rag:validar --estricto --guardar`):** `dataset_versionado_y_manifiesto`, `combinaciones_esperadas` (27/27), `integridad_de_filas`, `resumen_manifiesto`, `csv_coherente` y `metricas_coherentes` → **6/6 OK**. Reporte en `validacion.json`.
- **Intervalos de confianza (95 %):** éxito `Asistente_RAG` 70,1–100,0 %; `LLM_Sin_Contexto` 35,4–87,9 %; `Recuperacion_KB` 70,1–100,0 %. Diferencia pareada de acierto de categoría `Asistente_RAG − LLM_Sin_Contexto`: +0,333 (IC bootstrap 0,111 a 0,667); `LLM_Sin_Contexto − Recuperacion_KB`: −0,333 (−0,667 a −0,111). Salidas: `intervalos.json`, `tabla_intervalos.md` (cálculo con `06_Investigacion/resultados/calcular_intervalos.php`).
- **Evaluación humana:** `rag:evaluacion-humana exportar` → 24 ítems ciegos (3 no exitosos omitidos) en `storage/app/private/evaluacion_humana/u3-formal-reducido-flashlite-2026-12-21/`. Sin notas reales; no se simulan (GAP-03).
- **Reproducibilidad:** `rag:reproducibilidad --resultados=...` → 27 ejecuciones, 27 prompts y 27 respuestas desde la BD del experimento, 13 archivos en el manifiesto, sin advertencias.

#### Corrida de incidencia — `u3-formal-reducido-2026-12-21`

- **Diseño:** 10 casos (los 9 anteriores + `EVAL-028`) × 3 métodos × 1 repetición = **30 filas**; `GEMINI_MODEL=gemini-helium`, `GEMINI_MODEL_FALLBACK=gemini-helium`, `GEMINI_TIMEOUT=45`, `--pausa-ms=3000`.
- **Resultado:** 16 exitosas / 14 errores (`Asistente_RAG` 1/10, `LLM_Sin_Contexto` 5/10, `Recuperacion_KB` 10/10). Errores: 7 HTTP 503 por alta demanda, 6 timeouts cURL 28 a los 45 s y 1 HTTP 429 de cuota en EVAL-028 (`Asistente_RAG`). Confirma que el sistema registra los fallos sin inventar respuestas.
- **Métricas:** accuracy de servicio/categoría 10,0 % (`Asistente_RAG`), 50,0 % (`LLM_Sin_Contexto`) y 100,0 % (`Recuperacion_KB`); P@5 0,260 y R@5 1,000 para los métodos con recuperación. La recuperación previa se registra aunque falle la generación posterior.
- **Validación:** 6/6 OK (30/30 filas, CSV y métricas coherentes). `rag:metrics` y `rag:validar --estricto --guardar` ejecutados.
- **Evaluación humana:** cuadernillo ciego de 16 ítems (14 no exitosos omitidos).
- **Reproducibilidad:** no se conserva el paquete de esta corrida porque la BD se reinició para la corrida principal y se eliminó el empaquetado incompleto para no atribuirle datos ajenos.

#### Corridas sin producto

`u3-formal-2026-12-20` (30 casos, 90 filas previstas) se interrumpió por HTTP 429 de cuota y 503 de `gemini-4-hydrogen`; `u3-formal-reducido-flash-2026-12-21` (con `gemini-3.8-flash`) se detuvo a las 6 filas por latencias altas y errores 503/timeout. Ninguna generó `resultados.json`; no se usan como resultados.

#### Limitaciones

- n = 9 en la corrida principal; intervalos de confianza amplios; no se afirma superioridad estadística generalizable.
- Un solo modelo efectivo por corrida y cuota gratuita de 20 solicitudes/día por modelo.
- `Recuperacion_KB` no tiene prioridad sugerida (nula por diseño) y los errores cuentan en el denominador como fallo.
- P@5 = 0,267 con R@5 = 1,000 porque el recuperador devuelve hasta 5 fuentes por caso y se divide entre 5.
- Sin notas humanas reales ni evaluación de calidad textual por jueces.

## 4. F3.6 — Documentación de pruebas

`docs/pruebas.md` se actualiza con la línea base U2 preservada, las suites U3 (219 pruebas), la matriz de seguridad, el E2E, la validación del experimento, los resultados reales y los defectos/brechas conocidos con su estado.

## 5. Estado de la suite

```text
Tests:    219 passed (1769 assertions)
Duration: 129.53s
```

- Comando: `php artisan test` sobre `helpdesk_rag_db_test`.
- Pint aplicado a los archivos nuevos/modificados de F3.
- No se modificó `AUDITORIA_K6` ni `helpers/report.js`; k6 queda fuera de alcance. No se tocó `HelpDesRAG/htdocs` ni `HelpDesRAG.zip`.
