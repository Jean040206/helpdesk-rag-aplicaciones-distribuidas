# Intervalos de confianza — u3-formal-reducido-flashlite-2026-12-21

Fuente: `resultados.json`. Proporciones: Wilson 95 %. Medias: bootstrap percentil 95 % (10000 remuestras, semilla 20261221).

## 1. Resumen por método

| Método | n | Éxito | Accuracy servicio | Accuracy categoría | Accuracy prioridad | P@5 | R@5 | MRR | Hit@1 | Hit@5 |
|---|---:|---|---|---|---|---|---|---|---|---|
| Asistente_RAG | 9 | 100.0 % (IC95 70.1–100.0 %) | 100.0 % (IC95 70.1–100.0 %) | 100.0 % (IC95 70.1–100.0 %) | 22.2 % (IC95 6.3–54.7 %) | 0.267 (IC95 0.222–0.333) | 1.000 (IC95 1.000–1.000) | 1.000 (IC95 1.000–1.000) | 100.0 % (IC95 70.1–100.0 %) | 100.0 % (IC95 70.1–100.0 %) |
| LLM_Sin_Contexto | 9 | 66.7 % (IC95 35.4–87.9 %) | 66.7 % (IC95 35.4–87.9 %) | 66.7 % (IC95 35.4–87.9 %) | 0.0 % (IC95 0.0–29.9 %) | — | — | — | — | — |
| Recuperacion_KB | 9 | 100.0 % (IC95 70.1–100.0 %) | 100.0 % (IC95 70.1–100.0 %) | 100.0 % (IC95 70.1–100.0 %) | 0.0 % (IC95 0.0–29.9 %) | 0.267 (IC95 0.222–0.333) | 1.000 (IC95 1.000–1.000) | 1.000 (IC95 1.000–1.000) | 100.0 % (IC95 70.1–100.0 %) | 100.0 % (IC95 70.1–100.0 %) |

## 2. Comparaciones pareadas por caso (diferencia A − B)

| Comparación | Métrica | Pares | Diferencia | IC95 bootstrap |
|---|---|---:|---|---|
| Asistente_RAG − LLM_Sin_Contexto | acierto_categoria | 9 | 0.333 | 0.111 a 0.667 |
| Asistente_RAG − LLM_Sin_Contexto | acierto_servicio | 9 | 0.333 | 0.111 a 0.667 |
| Asistente_RAG − LLM_Sin_Contexto | acierto_prioridad | 9 | 0.222 | 0.000 a 0.556 |
| Asistente_RAG − Recuperacion_KB | acierto_categoria | 9 | 0.000 | 0.000 a 0.000 |
| Asistente_RAG − Recuperacion_KB | acierto_servicio | 9 | 0.000 | 0.000 a 0.000 |
| Asistente_RAG − Recuperacion_KB | acierto_prioridad | 9 | 0.222 | 0.000 a 0.556 |
| Asistente_RAG − Recuperacion_KB | precision_at_5 | 9 | 0.000 | 0.000 a 0.000 |
| Asistente_RAG − Recuperacion_KB | recall_at_5 | 9 | 0.000 | 0.000 a 0.000 |
| Asistente_RAG − Recuperacion_KB | mrr | 9 | 0.000 | 0.000 a 0.000 |
| LLM_Sin_Contexto − Recuperacion_KB | acierto_categoria | 9 | -0.333 | -0.667 a -0.111 |
| LLM_Sin_Contexto − Recuperacion_KB | acierto_servicio | 9 | -0.333 | -0.667 a -0.111 |
| LLM_Sin_Contexto − Recuperacion_KB | acierto_prioridad | 9 | 0.000 | 0.000 a 0.000 |

## 3. Latencias observadas (ms)

| Método | n | Media | Mediana | Mín | Máx |
|---|---:|---:|---:|---:|---:|
| Asistente_RAG | 9 | 6614.56 | 7278.00 | 1958.00 | 10632.00 |
| LLM_Sin_Contexto | 9 | 23991.33 | 8278.00 | 2060.00 | 126988.00 |
| Recuperacion_KB | 9 | 55.44 | 52.00 | 41.00 | 86.00 |

Nota: en `Recuperacion_KB` la prioridad sugerida es nula por diseño (no hay LLM que la estime); se contabiliza como acierto 0 en `accuracy_prioridad`, según la definición de `rag:metrics`.
