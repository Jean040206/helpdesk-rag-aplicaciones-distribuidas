# Intervalos de confianza — u3-formal-reducido-2026-12-21

Fuente: `resultados.json`. Proporciones: Wilson 95 %. Medias: bootstrap percentil 95 % (10000 remuestras, semilla 20261221).

## 1. Resumen por método

| Método | n | Éxito | Accuracy servicio | Accuracy categoría | Accuracy prioridad | P@5 | R@5 | MRR | Hit@1 | Hit@5 |
|---|---:|---|---|---|---|---|---|---|---|---|
| Asistente_RAG | 10 | 10.0 % (IC95 1.8–40.4 %) | 10.0 % (IC95 1.8–40.4 %) | 10.0 % (IC95 1.8–40.4 %) | 0.0 % (IC95 0.0–27.8 %) | 0.260 (IC95 0.200–0.320) | 1.000 (IC95 1.000–1.000) | 1.000 (IC95 1.000–1.000) | 100.0 % (IC95 72.2–100.0 %) | 100.0 % (IC95 72.2–100.0 %) |
| LLM_Sin_Contexto | 10 | 50.0 % (IC95 23.7–76.3 %) | 50.0 % (IC95 23.7–76.3 %) | 50.0 % (IC95 23.7–76.3 %) | 0.0 % (IC95 0.0–27.8 %) | — | — | — | — | — |
| Recuperacion_KB | 10 | 100.0 % (IC95 72.2–100.0 %) | 100.0 % (IC95 72.2–100.0 %) | 100.0 % (IC95 72.2–100.0 %) | 0.0 % (IC95 0.0–27.8 %) | 0.260 (IC95 0.200–0.320) | 1.000 (IC95 1.000–1.000) | 1.000 (IC95 1.000–1.000) | 100.0 % (IC95 72.2–100.0 %) | 100.0 % (IC95 72.2–100.0 %) |

## 2. Comparaciones pareadas por caso (diferencia A − B)

| Comparación | Métrica | Pares | Diferencia | IC95 bootstrap |
|---|---|---:|---|---|
| Asistente_RAG − LLM_Sin_Contexto | acierto_categoria | 10 | -0.400 | -0.700 a -0.100 |
| Asistente_RAG − LLM_Sin_Contexto | acierto_servicio | 10 | -0.400 | -0.700 a -0.100 |
| Asistente_RAG − LLM_Sin_Contexto | acierto_prioridad | 10 | 0.000 | 0.000 a 0.000 |
| Asistente_RAG − Recuperacion_KB | acierto_categoria | 10 | -0.900 | -1.000 a -0.700 |
| Asistente_RAG − Recuperacion_KB | acierto_servicio | 10 | -0.900 | -1.000 a -0.700 |
| Asistente_RAG − Recuperacion_KB | acierto_prioridad | 10 | 0.000 | 0.000 a 0.000 |
| Asistente_RAG − Recuperacion_KB | precision_at_5 | 10 | 0.000 | 0.000 a 0.000 |
| Asistente_RAG − Recuperacion_KB | recall_at_5 | 10 | 0.000 | 0.000 a 0.000 |
| Asistente_RAG − Recuperacion_KB | mrr | 10 | 0.000 | 0.000 a 0.000 |
| LLM_Sin_Contexto − Recuperacion_KB | acierto_categoria | 10 | -0.500 | -0.800 a -0.200 |
| LLM_Sin_Contexto − Recuperacion_KB | acierto_servicio | 10 | -0.500 | -0.800 a -0.200 |
| LLM_Sin_Contexto − Recuperacion_KB | acierto_prioridad | 10 | 0.000 | 0.000 a 0.000 |

## 3. Latencias observadas (ms)

| Método | n | Media | Mediana | Mín | Máx |
|---|---:|---:|---:|---:|---:|
| Asistente_RAG | 10 | 22797.90 | 17387.50 | 654.00 | 45102.00 |
| LLM_Sin_Contexto | 10 | 23804.10 | 28750.50 | 1158.00 | 45360.00 |
| Recuperacion_KB | 10 | 69.40 | 68.50 | 49.00 | 87.00 |

Nota: en `Recuperacion_KB` la prioridad sugerida es nula por diseño (no hay LLM que la estime); se contabiliza como acierto 0 en `accuracy_prioridad`, según la definición de `rag:metrics`.
