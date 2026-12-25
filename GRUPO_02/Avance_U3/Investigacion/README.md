# Investigación — HelpDesk RAG (Avance U3)

Esta carpeta reúne el artículo científico, el dataset sintético y los artefactos públicos del experimento comparativo entre `Asistente_RAG`, `LLM_Sin_Contexto` y `Recuperacion_KB`.

## Contenido

| Ruta | Descripción |
|---|---|
| `articulo.md`, `articulo.docx`, `articulo.pdf` | Artículo: «Evaluación comparativa de un asistente RAG frente a un LLM sin contexto en la gestión de tickets de soporte TI: un estudio exploratorio con datos sintéticos». |
| `dataset/corpus_v1.json` | Corpus sintético de evaluación: 18 artículos `KB-EVAL-001..018` (3 por servicio), licencia CC0-1.0. |
| `dataset/casos_v1.json` | 30 casos sintéticos `EVAL-001..030` (5 por servicio), con categoría, prioridad, dificultad, artículos relevantes y puntos clave. Licencia CC0-1.0. |
| `evaluacion/rubrica_evaluacion_humana.md` | Rúbrica 1–5 de relevancia, fidelidad y utilidad; procedimiento ciego y consolidación. |
| `figuras/` | Cuatro figuras PNG del artículo y script `generar_figuras.py`. |
| `resultados/` | Corridas reales (principal `gemini-3.5-flash-lite` e incidencia `gemini-helium`), métricas, validación, intervalos, cuadernillos ciegos, verificaciones de modelo y reproducibilidad sin el mapa confidencial. |

## Resultado principal (corrida `u3-formal-reducido-flashlite-2026-12-21`)

- 9 casos × 3 métodos × 1 repetición = **27 filas**; **24 exitosas y 3 errores** (todos en `LLM_Sin_Contexto`: dos HTTP 503 y un timeout de 120 s).
- `Asistente_RAG` y `Recuperacion_KB`: 9/9 en servicio y categoría, R@5 = 1,000, P@5 = 0,267; latencia mediana 7 278 ms y 52 ms, respectivamente.
- `LLM_Sin_Contexto`: 6/9 exitosas, 66,7 % de acierto en servicio/categoría.
- Prioridad: 22,2 % en `Asistente_RAG`, 0 % en los demás métodos.
- Validación del experimento: **6/6 verificaciones OK**.
- Resultados **exploratorios** (n = 9, un modelo efectivo, cuota gratuita); no se afirma superioridad estadística. Sin notas humanas reales (GAP-03).

## Índice detallado y hashes

Ver [`resultados/README.md`](resultados/README.md): diseño de la corrida, estructura de archivos, hashes SHA-256, comandos de regeneración y notas de exportación (exclusión de `mapa_metodos.csv`).

## Reproducción abreviada

```bash
# En una base dedicada (nunca sobre helpdesk_rag_db de demostración)
php artisan migrate:fresh --seed
php artisan db:seed --class=EvaluacionRagSeeder
php artisan rag:experiment --run-id=mi-corrida --metodo=Asistente_RAG,LLM_Sin_Contexto,Recuperacion_KB
php artisan rag:metrics --run-id=mi-corrida
php artisan rag:validar --run-id=mi-corrida --estricto --guardar
php artisan rag:evaluacion-humana exportar --run-id=mi-corrida
php artisan rag:reproducibilidad --run-id=mi-corrida
```

La receta completa y las variables de entorno del experimento están en el Anexo A del artículo y en [`resultados/README.md`](resultados/README.md).
