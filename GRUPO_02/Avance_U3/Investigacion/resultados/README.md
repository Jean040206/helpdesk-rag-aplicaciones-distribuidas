# Resultados del experimento RAG — Avance U3

**Fecha de exportación:** 2026-12-22  
**Origen:** `GRUPO_02/Avance_U3/storage/app/private/` (no versionado). Esta carpeta conserva copias de los artefactos generados por las corridas reales para que el informe, el artículo y la entrega sean auditables sin depender de `storage/`.

## 1. Corridas

| Carpeta | Run ID | Modelo efectivo | Diseño | Filas OK / error | Validación |
|---|---|---|---|---|---|
| `corrida_principal_flashlite/` | `u3-formal-reducido-flashlite-2026-12-21` | `gemini-3.5-flash-lite` (respaldo `gemini-3.5-flash`) | 9 casos × 3 métodos × 1 repetición | 24 OK / 3 errores | 6/6 OK |
| `corrida_incidencia_helium/` | `u3-formal-reducido-2026-12-21` | `gemini-helium` | 10 casos × 3 métodos × 1 repetición | 16 OK / 14 errores | 6/6 OK |

Cada carpeta contiene:

- `resultados.json`: salida completa de `php artisan rag:experiment` (una fila por caso × método × repetición, con estado, error, clasificación, fuentes, tokens, latencia y tiempos).
- `resultados.csv`: la misma salida en CSV.
- `metricas.json`: métricas de `php artisan rag:metrics`.
- `validacion.json`: reporte de `php artisan rag:validar --estricto --guardar` (6 verificaciones).
- `intervalos.json` y `tabla_intervalos.md`: intervalos de confianza Wilson al 95 % y bootstrap percentil (10 000 remuestras, semilla 20261221) generados con `calcular_intervalos.php`.

La corrida principal es la utilizada en el informe y en `articulo.md`. La corrida de incidencia se conserva como evidencia de la inestabilidad de Gemini (HTTP 503, timeouts y HTTP 429). Los intentos `u3-formal-2026-12-20` y `u3-formal-reducido-flash-2026-12-21` no generaron resultados y no se presentan como corridas.

## 2. Cuadernillos de evaluación humana (ciegos)

- `cuadernillo_principal_flashlite/cuadernillo_evaluacion.csv`: 24 ítems (se omiten 3 filas con error).
- `cuadernillo_incidencia_helium/cuadernillo_evaluacion.csv`: 16 ítems (se omiten 14 filas con error).

Ambos incluyen `LEEME.txt`. **No contienen `mapa_metodos.csv`**: el mapa que asocia cada ítem con su método real es confidencial y permanece solo en `storage/app/private/evaluacion_humana/` del entorno local; no se copia al repositorio ni a las entregas públicas. No existen calificaciones humanas reales; el cuadernillo es el instrumento listo para aplicar (GAP-03).

## 3. Paquete de reproducibilidad

`reproducibilidad_principal_flashlite/` es la copia pública del paquete generado por `php artisan rag:reproducibilidad` para la corrida principal (27 ejecuciones, 27 prompts, 27 respuestas, 13 archivos en el manifiesto original). Se excluyó únicamente `evaluacion_humana/mapa_metodos.csv`; la explicación y el hash del archivo omitido están en `NOTA_EXPORTACION.md` dentro de esa carpeta. Los demás archivos conservan el hash registrado en `MANIFEST_SHA256.txt`.

## 4. Verificaciones de modelo

`verificaciones_modelo/` contiene las salidas de `php artisan ia:verificar-modelo` del 21/12/2026, sin API key:

| Archivo | Modelo comprobado | Resultado de la llamada |
|---|---|---|
| `verificacion_helium_2026-12-21.txt` | `gemini-helium` | HTTP 200, `modelVersion=gemini-helium`, 141/14 tokens, 15 342 ms |
| `verificacion_flash_2026-12-21.txt` | `gemini-3.8-flash` (respaldo `gemini-3.7-flash`) | HTTP 200 con 36/6 tokens y 11 887 ms; la salida quedó truncada en `{"ok": true, "` |
| `verificacion_flash37_2026-12-21.txt` | `gemini-3.7-flash` (respaldo `gemini-3.8-flash`) | HTTP 503 en el modelo principal y en el respaldo (alta demanda) |
| `verificacion_flash25_2026-12-21.txt` | `gemini-2.5-flash` (respaldo `gemini-helium`) | HTTP 404 en el principal (modelo no disponible para la clave) y HTTP 503 en el respaldo |
| `verificacion_flash35lite_2026-12-21.txt` | `gemini-3.5-flash-lite` | HTTP 200, `modelVersion=gemini-3.5-flash-lite`, 36/21 tokens, 8 901 ms |

La disponibilidad de modelos fue intermitente: `gemini-3.8-flash` respondió una vez y luego devolvió 503; la corrida reducida con ese modelo se detuvo tras 6 filas por latencias altas y errores 503/timeout, sin `resultados.json`.

## 5. Integridad (SHA-256)

| Archivo | SHA-256 |
|---|---|
| `corrida_principal_flashlite/resultados.json` | `2c454a0568e866a0cb3438e72fb61101ae68ce23c2e4303b68fcbaf2419152a6` |
| `corrida_principal_flashlite/resultados.csv` | `c41a88176f7136d4dec9c3f8053fff3ecf0fa417b34e501d626089ded890f81f` |
| `corrida_principal_flashlite/validacion.json` | `28c647ec1822bb81cd3e80a423420dc5a69a6ff953ac66376929d21471cac9ea` |
| `corrida_principal_flashlite/intervalos.json` | `dbd9c458f533595e4a667d04beebe2acfc290b2f95546763d7c12bce7cc576d7` |
| `corrida_incidencia_helium/resultados.json` | `6f021d69c1d5e5c860ef9e8962b634db99476265e9d5953e0e1ff1004d4d2986` |
| `corrida_incidencia_helium/resultados.csv` | `843969df205e4e6138b4973530a2cfba60ed4fbab13ab3f0c102259f2b163781` |
| `corrida_incidencia_helium/validacion.json` | `cef50c3cd899ba4ee9cac2eb73c00fbba195cfc21e839ebc34e1e79a16dbe584` |
| `cuadernillo_principal_flashlite/cuadernillo_evaluacion.csv` | `e8aac227b4613a635c9628d69ff31b875fbcc161141f77dc5b585a49a494f30c` |
| `cuadernillo_incidencia_helium/cuadernillo_evaluacion.csv` | `0852c112501f3070505df035e63521dcb993f8bbff6856c15808a376bd07b06f` |
| `reproducibilidad_principal_flashlite/MANIFEST_SHA256.txt` | `85ac03bd0f1387005ff0991116c09b73d41db70f659cc147848556ac13f72fd9` |
| `calcular_intervalos.php` | `6ecacda3bd844efde2dc39c778865f0532c59b5881d9511d66e32f196e524690` |

Los hashes del paquete de reproducibilidad (excepto el archivo excluido) coinciden con su `MANIFEST_SHA256.txt`.

## 6. Cómo regenerar

```bash
# Desde la raíz de Avance_U3, con DB_DATABASE apuntando a la base de la corrida:
php artisan rag:metrics <ruta>/resultados.json
php artisan rag:validar <ruta>/resultados.json --estricto --guardar
php 06_Investigacion/resultados/calcular_intervalos.php <ruta>/resultados.json
php artisan rag:evaluacion-humana exportar --resultados=<ruta>/resultados.json
php artisan rag:reproducibilidad --resultados=<ruta>/resultados.json
```

Detalle metodológico en `docs/pruebas.md` (secciones 9.2 y 9.3), `docs/asistente_rag.md`, `docs/evidencias/F3_seguridad_validacion.md` y `06_Investigacion/articulo.md`.
