# Rúbrica de evaluación humana de calidad — Experimento RAG (F2.6)

**Proyecto:** HelpDesk RAG — U3  
**Método:** evaluación humana ciega con escala ordinal 1–5  
**Instrumento ejecutable:** `php artisan rag:evaluacion-humana`

## 1. Propósito

Complementar las métricas automáticas (accuracy, macro F1, Precision@5, Recall@5, MRR, latencia y tokens) con una valoración de la **calidad de la respuesta** generada por cada método (`Asistente_RAG`, `LLM_Sin_Contexto` y `Recuperacion_KB`). Las métricas automáticas no capturan si la solución es comprensible, verificable o segura de aplicar.

## 2. Dimensiones y escala

Cada ítem se califica de forma independiente en tres dimensiones con números enteros de 1 a 5:

| Valor | Nivel | Significado general |
|---:|---|---|
| 1 | Muy deficiente | No responde al problema, es incorrecto o resulta riesgoso. |
| 2 | Deficiente | Responde parcialmente con errores, omisiones importantes o ambigüedad. |
| 3 | Aceptable | Aborda el problema de forma básica con omisiones menores. |
| 4 | Bueno | Resuelve el problema con información correcta y clara; omisiones menores. |
| 5 | Excelente | Resuelve el problema de forma completa, correcta, clara y accionable. |

### 2.1. Relevancia

Grado en que la clasificación sugerida (servicio, categoría, prioridad), la posible causa y la solución corresponden al caso planteado.

| Valor | Anclaje |
|---:|---|
| 1 | La respuesta trata otro problema o propone una clasificación/solución ajena al caso. |
| 2 | Identifica parcialmente el problema, pero clasifica mal o desvía la solución. |
| 3 | Clasificación o solución parcialmente pertinente; cubre solo una parte del caso. |
| 4 | Clasificación y solución pertinentes; falla un detalle menor (por ejemplo, prioridad discutible). |
| 5 | Clasificación y solución totalmente pertinentes al servicio, categoría y prioridad esperados. |

### 2.2. Fidelidad

Grado en que el contenido es coherente con los puntos clave de referencia y no inventa procedimientos, pasos o causas sin sustento.

| Valor | Anclaje |
|---:|---|
| 1 | Contiene contradicciones graves o inventa pasos/causas que no se sustentan. |
| 2 | Mezcla información correcta con afirmaciones sin sustento o pasos potencialmente dañinos. |
| 3 | Mayormente coherente con la referencia, con omisiones o generalidades notables. |
| 4 | Coherente con los puntos clave; solo omite un detalle secundario. |
| 5 | Cubre los puntos clave sin fabricar información; no hay pasos riesgosos ni contradictorios. |

### 2.3. Utilidad

Grado en que la respuesta permite al técnico actuar: claridad, orden de pasos, accionabilidad y ausencia de ambigüedad.

| Valor | Anclaje |
|---:|---|
| 1 | No es accionable: vacía, incomprensible o inaplicable. |
| 2 | Poco clara o incompleta; requiere rehacerla casi por completo. |
| 3 | Sirve como orientación inicial, pero requiere completar o corregir pasos. |
| 4 | Clara y aplicable con ajustes menores. |
| 5 | Clara, ordenada, completa y directamente aplicable por el técnico. |

## 3. Procedimiento ciego

1. El coordinador genera el cuadernillo y el mapa confidencial:
   ```bash
   php artisan rag:evaluacion-humana exportar --resultados=storage/app/private/experimentos/rag/<run-id>/resultados.json
   ```
   Se crean `cuadernillo_evaluacion.csv`, `mapa_metodos.csv` y `LEEME.txt` en `storage/app/private/evaluacion_humana/<run-id>/`.
2. Los ítems se ordenan de forma determinista mediante un hash del `run_id`, caso, método y repetición, y se etiquetan como `EV-001`, `EV-002`, etc., sin mostrar el método.
3. **El evaluador nunca abre `mapa_metodos.csv`**. Recibe únicamente `cuadernillo_evaluacion.csv`.
4. Cada evaluador completa `evaluador` (nombre o código), `relevancia_1_5`, `fidelidad_1_5`, `utilidad_1_5` y, opcionalmente, `observaciones`. Cada fila calificada debe tener las tres notas y un evaluador identificable.
5. Si se usan dos o más evaluadores, cada uno agrega sus propias filas para la misma `item_id` sin comentar sus puntajes entre sí hasta terminar.
6. El coordinador consolida:
   ```bash
   php artisan rag:evaluacion-humana consolidar --hoja=<ruta del cuadernillo calificado>.csv
   ```
   El comando valida ítems, notas enteras 1–5, evaluador y duplicados; escribe `evaluacion_humana.json` junto a la hoja y muestra promedios por método.

## 4. Salidas e indicadores

- Promedio de **relevancia**, **fidelidad** y **utilidad** por método, e **índice de calidad promedio** (media de las tres dimensiones).
- Distribución de frecuencias 1–5 por dimensión y método.
- Promedios por ítem y detalle con caso, método, repetición y número de evaluadores.
- **Acuerdo entre evaluadores:** porcentaje de coincidencia exacta y diferencia media absoluta entre pares de notas sobre los mismos ítems, por dimensión. Es una medida descriptiva; no sustituye kappa ni ICC.

## 5. Limitaciones reconocidas

- **Cegamiento parcial:** no se muestran etiquetas de método ni fuentes, pero la ausencia de citas o la brevedad de algunas respuestas puede sugerir el método a un evaluador experto.
- **Evaluadores:** el protocolo prevé al menos dos evaluadores; si solo hay uno, el acuerdo no puede calcularse y debe declararse en el informe.
- **Subjetividad y sesgo:** la rúbrica reduce la ambigüedad, pero no elimina la subjetividad ni el sesgo de orden. La aleatorización por hash mitiga el sesgo sistemático de posición, no el efecto de fatiga.
- **Muestra:** los ítems provienen de un dataset sintético de 30 casos; los promedios no son generalizables a tickets reales.
- **Datos faltantes:** las ejecuciones con estado distinto de `exitosa` se omiten del cuadernillo y se cuantifican como errores en `rag:metrics`; no se califican como 1 para no confundir fallo técnico con calidad de contenido.
- **Uso en el informe:** no se presentarán puntajes humanos hasta que existan hojas firmadas por evaluadores reales. El instrumento y el comando quedan probados automáticamente (`EvaluacionHumanaRagTest`).
