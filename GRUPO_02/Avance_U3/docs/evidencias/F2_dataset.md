# F2.3 — Dataset de evaluación HelpDesk RAG (U3)

**Fecha:** 2026-12-20  
**Fase:** F2.3 (construcción del dataset)  
**Estado:** completado y versionado en Git (rama local `u3`).

## 1. Decisión: dataset sintético justificado

Se buscaron datasets públicos de tickets de soporte con licencia trazable (Hugging Face, GitHub y búsquedas abiertas en español). El candidato más cercano fue `tasksource/it-support-tickets` (Hugging Face, licencia **CC-BY-4.0**), pero no encaja con el experimento:

- los tickets están en **inglés** y provienen de una empresa externa con nombres y dominios ajenos al dominio universitario;
- la taxonomía tiene **7 clases genéricas** (por ejemplo, *Fileservice*, *Support general*, *Hardware*) que no se corresponden con los 6 servicios ni con las 6 categorías del catálogo de HelpDesk RAG;
- no incluye **solución esperada** ni **artículos relevantes** para medir recuperación (Precision@5, Recall@5, MRR) ni calidad de respuesta;
- los textos contienen ruido de correo y datos seudonimizados que dificultan una evaluación reproducible.

Por ello se aplicó la decisión aprobada **B**: al no encajar un dataset público, se construyeron **30 casos sintéticos** en español, estratificados y con verdad de referencia explícita.

## 2. Archivos versionados

| Archivo | Contenido |
|---|---|
| `database/data/evaluacion_rag/corpus_v1.json` | 18 artículos de base de conocimiento (`KB-EVAL-001` a `KB-EVAL-018`), 3 por servicio/categoría. |
| `database/data/evaluacion_rag/casos_v1.json` | 30 tickets sintéticos (`EVAL-001` a `EVAL-030`) con etiquetas y puntos clave. |
| `database/seeders/EvaluacionRagSeeder.php` | Siembra el corpus de evaluación en la base de datos del experimento. No forma parte de `DatabaseSeeder`. |
| `app/Services/Rag/Evaluacion/DatasetEvaluacionRag.php` | Carga, valida estructura, estratificación y consistencia casos-corpus. |
| `tests/Feature/EvaluacionRagDatasetTest.php` | Pruebas de validación, estratificación, hash e idempotencia del seeder. |

**Versión:** casos `1.0.0`, corpus `1.0.0`.

**SHA-256 del corpus (`corpus_v1.json`):**
`c6ad7e514d045540c558482afb8355736f6969ba361f43f25ee8ecec355d4586`

**SHA-256 de los casos (`casos_v1.json`):**
`e948e8a68f0011c22fd443c17ec899cd9aee087fc7d81f0b7d85b1e3d348ef63`

El hash del corpus está declarado dentro de `casos_v1.json` y el validador lo verifica; cualquier cambio en el corpus exige actualizar la versión y el hash.

## 3. Diseño del corpus de evaluación

El corpus es independiente de la base de conocimiento operativa y de los manuales públicos importados en F1.7:

- 6 servicios × 3 artículos = **18 artículos**;
- cada artículo incluye título, síntomas, pasos de solución y palabras clave en español, con extensión y formato similares a los artículos reales;
- las categorías coinciden exactamente con las del catálogo (`CatalogoSeeder`);
- los códigos `KB-EVAL-###` no colisionan con `KB-2026-###` ni con los fragmentos importados de manuales;
- el seeder es idempotente (`updateOrCreate`) y no modifica los artículos de demostración.

El corpus se siembra solo de forma explícita:

```powershell
php artisan migrate:fresh --seed
php artisan db:seed --class=EvaluacionRagSeeder
```

Para el experimento se recomienda una base de datos dedicada (por ejemplo `helpdesk_rag_eval_db`) para que la recuperación no compita con artículos ajenos al corpus etiquetado.

## 4. Diseño de los 30 casos

Cada caso contiene:

| Campo | Descripción |
|---|---|
| `id` | Identificador estable (`EVAL-001`…`EVAL-030`). |
| `servicio_codigo` / `categoria_esperada` | Etiqueta de clasificación (servicio y categoría). |
| `prioridad_esperada` | `Baja`, `Media`, `Alta` o `Crítica`. |
| `dificultad` | `facil`, `media` o `dificil`. |
| `asunto`, `descripcion` | Texto del ticket sintético, en español y sin datos personales. |
| `articulos_relevantes` | Códigos del corpus que sustentan la solución (1 o 2). |
| `puntos_clave` | Conceptos mínimos que debería cubrir una respuesta correcta (apoyo para revisión cualitativa). |

### Estratificación

| Servicio | Casos | Artículos del corpus |
|---|---:|---:|
| `SRV-SIS` — Sistemas Institucionales | 5 | 3 |
| `SRV-COR` — Cuentas de Usuario y Correo | 5 | 3 |
| `SRV-RED` — Redes y Conectividad | 5 | 3 |
| `SRV-EQU` — Equipos Informáticos | 5 | 3 |
| `SRV-SW` — Software y Licencias | 5 | 3 |
| `SRV-IMP` — Impresoras y Periféricos | 5 | 3 |
| **Total** | **30** | **18** |

| Prioridad esperada | Casos |
|---|---:|
| Baja | 6 |
| Media | 11 |
| Alta | 8 |
| Crítica | 5 |

| Dificultad | Casos |
|---|---:|
| Fácil | 10 |
| Media | 10 |
| Difícil | 10 |

Los casos fáciles usan vocabulario explícito del artículo; los medios requieren relacionar síntomas y pasos; los difíciles combinan dos problemas o dos artículos relevantes.

## 5. Prevención de fuga de etiquetas

En el asistente de producción el prompt incluye el servicio, la categoría y la prioridad actuales del ticket. Si el ejecutor experimental usara ese prompt tal cual, el modelo podría copiar la categoría/prioridad esperada y las métricas de clasificación no medirían capacidad real. Por eso el ejecutor (F2.4) invocará al servicio con la opción de **omitir la clasificación actual del prompt** (`incluirClasificacionActual = false`), manteniendo la recuperación con el servicio/categoría reales del ticket. Ambos métodos (`Asistente_RAG` y `LLM_Sin_Contexto`) reciben la misma entrada ciega y el mismo catálogo de referencia.

## 6. Licencia y ética

- Los 30 casos y los 18 artículos fueron redactados para este trabajo y se publican bajo **CC0-1.0** (sin restricciones), según se declara en ambos JSON.
- No contienen datos personales reales, credenciales, nombres de personas ni información institucional sensible.
- Los manuales públicos de F1.7 conservan sus propias licencias y no se mezclan con este corpus.

## 7. Limitaciones

- El dataset es **sintético y pequeño (n = 30)**; los resultados no son generalizables sin validación con tickets reales.
- Las etiquetas y los puntos clave fueron definidos por el equipo (un único anotador); no hay acuerdo interanotador.
- La dificultad es una apreciación cualitativa, no una medida validada.
- La evaluación de la calidad de la respuesta se apoya en puntos clave y revisión humana; no sustituye una rúbrica con evaluadores independientes.
- Las etiquetas de prioridad son una expectativa del equipo y pueden ser discutibles en casos límite.

## 8. Verificación

```powershell
php artisan test tests/Feature/EvaluacionRagDatasetTest.php
```

Resultado: **4 pruebas aprobadas (128 aserciones)**. El validador comprueba versión, hash del corpus, 30 casos únicos, 5 casos por servicio, 18 artículos únicos (3 por servicio), coherencia categoría-servicio, prioridades y dificultades válidas, referencias existentes y que cada caso tenga al menos un artículo relevante y puntos clave.
