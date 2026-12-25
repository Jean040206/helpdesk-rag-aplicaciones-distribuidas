# Asistente RAG (Avance U3)

**Fecha de actualización:** 25/12/2026

## Alcance

Módulo M5 del Avance U2. Implementa el asistente real de recomendaciones sobre los tickets usando Google Gemini y la base de conocimiento creada en M1/M4:

- recuperación de artículos relevantes mediante el índice FULLTEXT `idx_kb_busqueda_rag`;
- construcción de un prompt con el ticket y las fuentes recuperadas;
- llamada real a la API de Gemini;
- persistencia de cada interacción en `asistente_rag_evaluaciones` y `asistente_rag_fuentes`;
- decisión del técnico sobre la recomendación;
- Bitácora general de evaluaciones para Supervisor y Administrador; el Técnico asignado puede ver el detalle de las evaluaciones de sus tickets.

No se generan recomendaciones simuladas ni se cargan evaluaciones ficticias en los seeders. Si Gemini falla o no está configurado, la interacción se registra con estado `error` y no se inventa una solución.

En U3 se añadieron los métodos comparativos, el prompt ciego, la persistencia de parámetros/experimento y la ingesta de manuales PDF/MD (campos de documento en `base_conocimiento`, migración 8). El detalle del esquema está en [`erd.md`](erd.md).

## Arquitectura

| Componente | Responsabilidad |
|---|---|
| `App\Contracts\LlmClient` | Contrato independiente del proveedor de IA. |
| `App\Services\Llm\GeminiClient` | Cliente HTTP real para Gemini; valida la clave, construye la petición y parsea la respuesta. |
| `App\Services\Rag\KnowledgeRetriever` | Recupera y ordena los artículos de la base de conocimiento. |
| `App\Services\Rag\AsistenteRagService` | Orquesta recuperación, prompt, llamada al LLM, parseo y persistencia según el método. |
| `App\Enums\MetodoIa` | Métodos disponibles: `Asistente_RAG`, `LLM_Sin_Contexto` y `Recuperacion_KB`. |
| `App\Http\Controllers\AsistenteRagController` | Generación, decisión y bitácora con autorización y auditoría. |
| `App\Policies\EvaluacionRagPolicy` | Acceso a la bitácora y al detalle de evaluaciones. |
| `App\Policies\TicketPolicy` | Permisos `viewRag`, `generateRag` y `decideRag` sobre el ticket. |

El proveedor se resuelve por inyección de dependencias:

```php
$this->app->bind(LlmClient::class, GeminiClient::class);
```

Esto permite sustituir Gemini por otro proveedor sin cambiar el servicio RAG ni el controlador.

## Flujo de generación

1. El técnico asignado, un Supervisor o un Administrador solicita la recomendación desde el detalle del ticket.
2. `TicketPolicy::generateRag()` valida el rol, la asignación y que el ticket no esté Cerrado.
3. `KnowledgeRetriever` construye una consulta con asunto, descripción, servicio y categoría del ticket.
4. Se recuperan hasta 5 artículos activos:
   - primero FULLTEXT dentro del mismo servicio;
   - luego FULLTEXT global si faltan fuentes;
   - finalmente respaldo por categoría y servicio para no dejar el prompt sin contexto.
5. Se construye el prompt con los datos del ticket y el contenido de los artículos.
6. `GeminiClient` envía el prompt a `generateContent` con instrucciones de sistema separadas.
7. La respuesta JSON se valida y se extraen categoría, prioridad, servicio, posible causa, solución y confianza.
8. Se guarda la evaluación y una fila por cada fuente recuperada.
9. Se registra el evento `GENERAR_RECOMENDACION_RAG` o `ERROR_RECOMENDACION_RAG` en `auditoria`.
10. El técnico puede aceptar, modificar o descartar la recomendación. La decisión se guarda y se audita.

## Métodos de IA (U3)

El servicio acepta un `App\Enums\MetodoIa` que selecciona el flujo y se persiste en `asistente_rag_evaluaciones.metodo_ia`:

| Método | Recuperación | LLM | Uso |
|---|---|---|---|
| `Asistente_RAG` (predeterminado) | Sí (hasta 5 artículos) | Sí | Asistente del ticket y brazo experimental RAG. |
| `LLM_Sin_Contexto` | No | Sí | Línea base experimental: mismo contrato JSON y catálogo de referencia, sin artículos. |
| `Recuperacion_KB` | Sí | No | Línea base de solo recuperación: usa el artículo principal (servicio, categoría, síntomas y pasos); no sugiere prioridad. |

- Ambos prompts con LLM incluyen un **catálogo de referencia** con los nombres de servicios, categorías y prioridades para que la clasificación use el vocabulario del sistema.
- `AsistenteRagService::generar($ticket, $usuario, $metodo, $esDatoSintetico, $incluirClasificacionActual)` conserva `Asistente_RAG` como valor predeterminado y registra `es_dato_sintetico` cuando lo indica el ejecutor experimental. Con `$incluirClasificacionActual = false` el prompt omite servicio, categoría y prioridad actuales del ticket (modo ciego) para evitar fuga de etiquetas; la recuperación sigue usando esos metadatos.
- La ruta `POST /tickets/{ticket}/rag` acepta opcionalmente `metodo_ia` (validado con el enum); sin el campo se comporta como antes. Los métodos distintos de RAG auditan `GENERAR_RECOMENDACION_IA` o `ERROR_RECOMENDACION_IA`.
- En `Recuperacion_KB` no se invoca al proveedor: `proveedor`, `modelo_utilizado`, `prompt_enviado`, `respuesta_cruda`, tokens y confianza quedan nulos; si no hay artículos se registra estado `error`.
- Las evaluaciones sintéticas no se siembran ni se generan desde la interfaz; las crea el ejecutor experimental.

## Ejecutor experimental (F2.4)

Comando:

```powershell
php artisan rag:experiment
```

- Ejecuta por defecto los tres métodos sobre los 30 casos del dataset (`App\Services\Rag\Evaluacion\DatasetEvaluacionRag`), con `es_dato_sintetico = true` y prompt ciego.
- Prepara (o actualiza) un ticket sintético `EVAL-RAG-###` por caso, asignado al técnico evaluador.
- Exige que el corpus `KB-EVAL-001..018` esté sembrado (`php artisan db:seed --class=EvaluacionRagSeeder`) y que no haya artículos ajenos salvo que se indique `--permitir-corpus-mixto`.
- Ante errores del LLM reintenta hasta `--intentos` (por defecto 3) con espera lineal `--espera-ms` (por defecto 1500 ms). Cada intento queda persistido como una evaluación; el resultado final usa el último intento y conserva el historial en `intentos_historial`.
- Opciones principales: `--metodo=Asistente_RAG,LLM_Sin_Contexto,Recuperacion_KB`, `--casos=EVAL-001,EVAL-002`, `--repeticiones=1`, `--pausa-ms=250`, `--run-id=...`, `--salida=...`, `--permitir-corpus-mixto`.
- Exporta `resultados.json` (manifiesto con dataset, configuración, resumen y filas detalladas) y `resultados.csv` (una fila por caso × método × repetición). Por defecto escribe en `storage/app/private/experimentos/rag/{run-id}/`, fuera de Git.
- Cada evaluación guarda en `parametros.experimento` el `run_id`, `caso_id`, `metodo`, `repeticion`, `intento`, `intentos_maximos`, `prompt_ciego` y `corpus_version`.
- Para el experimento formal se recomienda una base de datos dedicada con solo el catálogo, usuarios y corpus de evaluación; así la recuperación no compite con artículos ajenos al ground truth.

Ver `docs/evidencias/F2_dataset.md` para el dataset y las limitaciones.

## Métricas (F2.5)

```powershell
php artisan rag:metrics storage/app/private/experimentos/rag/<run-id>/resultados.json
# o sobre un directorio / la ejecución más reciente:
php artisan rag:metrics
```

Calcula y muestra por método (`App\Services\Rag\Evaluacion\MetricasRagService`):

- **Clasificación:** accuracy de servicio, categoría y prioridad; macro Precision/Recall/F1 por categoría (6 clases) y F1 por categoría; accuracy de categoría por dificultad. Los errores y valores nulos cuentan como predicción incorrecta. Las etiquetas se comparan sin distinguir mayúsculas ni espacios repetidos.
- **Recuperación (solo `Asistente_RAG` y `Recuperacion_KB`):** Precision@5, Recall@5, MRR, Hit@1 y Hit@5 usando `articulos_relevantes` del dataset como verdad de referencia y las fuentes recuperadas en orden. Para `LLM_Sin_Contexto` se reporta `aplica = false`.
- **Eficiencia y errores:** latencia media, mediana, P95, mínima y máxima; tokens de entrada/salida totales y promedio; confianza promedio; tasa de éxito/error; modelos usados.

El resultado se imprime en tablas y se guarda por defecto en `metricas.json` junto a `resultados.json` (`--salida=` para cambiar la ruta, `--sin-guardar` para omitirlo). En el JSON las métricas son proporciones entre 0 y 1 redondeadas a 4 decimales; en consola las de clasificación se muestran como porcentajes.

## Evaluación humana de calidad (F2.6)

- Comando: `php artisan rag:evaluacion-humana exportar|consolidar` (`App\Services\Rag\Evaluacion\EvaluacionHumanaRagService`).
- `exportar` toma `resultados.json` y genera en `storage/app/private/evaluacion_humana/<run-id>/` un **cuadernillo ciego** `cuadernillo_evaluacion.csv` (ítems `EV-001…`, caso, clasificación sugerida, posible causa, solución, puntos clave de referencia y columnas en blanco para notas), un mapa confidencial `mapa_metodos.csv` y `LEEME.txt`. El orden depende de un hash determinista del `run_id`.
- `consolidar --hoja=<csv calificado>` valida ítems y notas enteras 1–5, detecta duplicados por evaluador, calcula promedios por método/dimensión, índice de calidad, distribución 1–5, promedios por ítem y acuerdo entre evaluadores (coincidencia exacta y diferencia media absoluta) y escribe `evaluacion_humana.json`.
- Rúbrica completa y limitaciones: [`docs/evaluacion/rubrica_evaluacion_humana.md`](evaluacion/rubrica_evaluacion_humana.md).
- Las notas humanas solo se reportan si existen evaluadores reales; no se simulan resultados. La evaluación automática cubre el instrumento (`EvaluacionHumanaRagTest`).

## Reproducibilidad (F2.7)

```powershell
php artisan rag:reproducibilidad --resultados=storage/app/private/experimentos/rag/<run-id>/resultados.json
```

Genera un paquete autocontenido (por defecto `storage/app/private/reproducibilidad/rag/<run-id>/`) con:

- `dataset/casos_v1.json` y `dataset/corpus_v1.json` con sus hashes SHA-256;
- `config_snapshot.json` con configuración del experimento y del entorno **sin la API key** (solo indica si está presente);
- `prompts/prompts.jsonl` y `raw/evaluaciones.jsonl` con prompts, fuentes, respuestas crudas, tokens, latencia y parámetros recuperados de la base de datos para los `id_evaluacion_rag` del manifiesto;
- `raw/resultados.json`, `raw/resultados.csv` y `resultados/metricas.json` recalculado;
- `evaluacion_humana/` con el cuadernillo ciego;
- `README.md` con pasos de reproducción, `metadata.json` con conteos/advertencias y `MANIFEST_SHA256.txt` con el hash de cada archivo.

Si el comando se ejecuta contra una base de datos que no contiene las evaluaciones referenciadas, el paquete se genera igualmente pero registra una advertencia y deja los JSONL vacíos; para el paquete formal debe ejecutarse con la misma BD del experimento.

## Repeticiones y robustez (F2.8)

El ejecutor acepta `--repeticiones=N` (1–10) y exporta una fila por caso × método × repetición; `rag:metrics` agrega todas las filas del método. Para el subconjunto de robustez se recomienda usar la misma BD limpia, un `--run-id` distinto y un subconjunto explícito de casos (`--casos=`), por ejemplo:

```powershell
php artisan rag:experiment --metodo=Asistente_RAG,LLM_Sin_Contexto,Recuperacion_KB --casos=EVAL-001,EVAL-002,EVAL-003,EVAL-004,EVAL-005,EVAL-006,EVAL-007,EVAL-008,EVAL-009,EVAL-010 --repeticiones=2 --intentos=4 --run-id=robustez-10x2
```

Esto permite estimar variabilidad de clasificación y latencia sin multiplicar el costo sobre los 30 casos. Los resultados de robustez se reportan como análisis exploratorio secundario.

## Validación del experimento (F3.5)

```powershell
php artisan rag:validar storage/app/private/experimentos/rag/<run-id>/resultados.json --estricto --guardar
```

`rag:validar` (`App\Services\Rag\Evaluacion\ValidadorExperimentoRagService`) verifica:

- **Conteos esperados:** casos × métodos × repeticiones del manifiesto frente a las filas observadas; combinaciones faltantes, duplicadas o no configuradas.
- **Integridad contra el dataset versionado:** versiones, hash SHA-256 del corpus, etiquetas esperadas, artículos relevantes, puntos clave y fuentes dentro de `KB-EVAL-*`.
- **Integridad de filas:** campos obligatorios, estados `exitosa`/`error`, historial de intentos, límites de intentos, tokens, modelos y coherencia del resumen por método.
- **CSV:** encabezado, número de filas y cada valor de `resultados.csv` contra `resultados.json`.
- **Métricas y denominadores:** recalcula las métricas con `MetricasRagService` (los errores cuentan en el denominador de accuracy, precisión/recall de recuperación y tasa de error) y contrasta `metricas.json` si existe. Sin `--estricto`, la ausencia de `metricas.json` es una advertencia; con `--estricto` es un error. `--guardar` escribe `validacion.json` junto a los resultados.

### Resultados reales del experimento (F3.5)

- **Corrida principal — `u3-formal-reducido-flashlite-2026-12-21`:** 9 casos (`EVAL-001, 003, 007, 009, 012, 015, 017, 025, 030`) × 3 métodos × 1 repetición = 27 filas; `gemini-3.5-flash-lite` con respaldo `gemini-3.5-flash`, timeout 120 s, `--intentos=1`, `--pausa-ms=2500`. Resultado: 24 exitosas / 3 errores (`LLM_Sin_Contexto`: 2 HTTP 503 y 1 timeout). `Asistente_RAG` y `Recuperacion_KB`: 9/9 exitosas, accuracy de servicio y categoría 100,0 %, macro F1 100,0 %, P@5 0,267, R@5 1,000, MRR 1,000; `LLM_Sin_Contexto`: 6/9 exitosas, accuracy 66,7 %, macro F1 72,2 %; en sus 6 respuestas válidas acertó servicio y categoría en 6/6. Accuracy de prioridad: 22,2 % en `Asistente_RAG` y 0 % en los demás. Validación `rag:validar --estricto --guardar`: 6/6 OK. Cuadernillo ciego de 24 ítems y paquete de reproducibilidad completo (27/27 prompts y respuestas). Artefactos en `storage/app/private/experimentos/rag/u3-formal-reducido-flashlite-2026-12-21/` y copias en `06_Investigacion/resultados/` y la entrega U3.
- **Corrida de incidencia — `u3-formal-reducido-2026-12-21`:** 10 casos × 3 métodos = 30 filas; `gemini-helium`, timeout 45 s. Resultado: 16 exitosas / 14 errores (7 HTTP 503, 6 timeouts, 1 HTTP 429); validada 6/6 OK, se conserva como evidencia de inestabilidad del proveedor.
- **Lectura:** la evidencia es exploratoria (n = 9, un modelo efectivo, sin notas humanas reales); no permite afirmar superioridad estadística del RAG frente al LLM sin contexto. Detalle en [`pruebas.md`](pruebas.md) (sección 9.3), [`evidencias/F3_seguridad_validacion.md`](evidencias/F3_seguridad_validacion.md) y el artículo en `06_Investigacion/articulo.md`.

## Configuración

Variables en `Avance_U3/.env`:

```dotenv
GEMINI_API_KEY=
GEMINI_MODEL=gemini-4-hydrogen
GEMINI_MODEL_FALLBACK=gemini-helium
GEMINI_TIMEOUT=45
GEMINI_TEMPERATURE=0.2
GEMINI_MAX_OUTPUT_TOKENS=2048
```

- `GEMINI_API_KEY` es obligatoria para la generación real. No se versiona y nunca se envía al navegador.
- La clave se envía en la cabecera `x-goog-api-key`, no en la URL.
- El modelo predeterminado es `gemini-4-hydrogen` y el respaldo automático es `gemini-helium`; pueden cambiarse sin tocar código. En U2 la validación real se hizo con `gemini-3.8-flash` (tras el rechazo HTTP 404 de `gemini-2.5-flash`). En U3 (F2.1) se verificó con `php artisan ia:verificar-modelo`: la lista de modelos respondió HTTP 200 con 54 modelos compatibles con `generateContent`; `gemini-4-hydrogen` respondió HTTP 503 por alta demanda y `GeminiClient` usó el respaldo `gemini-helium`, que respondió 200 con `modelVersion: gemini-helium`. Ver `docs/evidencias/F2_modelo_gemini.md`.
- `GEMINI_MODEL_FALLBACK` es el modelo de respaldo configurado (por ejemplo `gemini-helium`, o `gemini-3.5-flash` en la corrida principal). El respaldo solo se activa ante modelo no disponible (HTTP 404 o mensaje de modelo inexistente/no soportado) o saturación temporal (HTTP 503); no se usa ante errores de autenticación, cuota (429) o timeouts.
- Después de modificar `.env`, ejecutar:

```bash
php artisan config:clear
```

El tiempo de espera predeterminado es de 45 segundos. La generación tiene un límite de 6 solicitudes por minuto por usuario/IP mediante `throttle:6,1`.

## Recuperación de conocimiento

El índice utilizado es:

```text
idx_kb_busqueda_rag (titulo, sintomas_problema, pasos_solucion, palabras_clave)
```

`KnowledgeRetriever`:

- normaliza la consulta y descarta términos menores de 3 caracteres;
- usa como máximo 15 términos para evitar consultas excesivamente largas;
- consulta únicamente artículos con `activo = 1`;
- calcula la relevancia con:

```sql
MATCH(titulo, sintomas_problema, pasos_solucion, palabras_clave)
AGAINST (? IN BOOLEAN MODE) AS score
```

- ordena por `score`, fecha de publicación e ID;
- elimina duplicados y limita el contexto a 5 artículos.

El `score` se guarda en `asistente_rag_fuentes.score` para trazabilidad. Si una fuente proviene del respaldo por catálogo, el score puede ser nulo porque no hubo coincidencia FULLTEXT.

## Prompt y respuesta esperada

El prompt se divide en dos partes:

- **Instrucciones de sistema:** definen el rol, prohíben inventar datos y ordenan tratar el ticket y los artículos como contenido no confiable. Esto reduce el riesgo de inyección de prompt desde el texto del ticket.
- **Entrada:** contiene los datos del ticket y los artículos recuperados.

Contrato JSON solicitado:

```json
{
  "categoria_sugerida": "texto",
  "prioridad_sugerida": "Baja|Media|Alta|Crítica",
  "servicio_sugerido": "texto",
  "posible_causa": "texto",
  "solucion_recomendada": "pasos numerados",
  "confianza": 0,
  "articulos_relevantes": [1, 2]
}
```

El servicio exige `posible_causa` y `solucion_recomendada` como campos obligatorios. Si el modelo devuelve texto fuera del JSON o no cumple el contrato, la evaluación se registra como error.

## Persistencia

### `asistente_rag_evaluaciones`

Campos utilizados:

| Campo | Contenido |
|---|---|
| `id_ticket` | Ticket evaluado. |
| `id_articulo_recuperado` | Primera fuente recuperada, si existe. |
| `id_tecnico_evaluador` | Usuario que genera la recomendación y, tras la decisión, usuario que la valida. |
| `metodo_ia` | `Asistente_RAG` (predeterminado), `LLM_Sin_Contexto` o `Recuperacion_KB`. |
| `proveedor` | `Google`. |
| `modelo_utilizado` | Modelo configurado o reportado por Gemini. |
| `categoria_sugerida`, `prioridad_sugerida`, `servicio_sugerido` | Sugerencias del modelo. |
| `posible_causa`, `solucion_recomendada` | Diagnóstico y solución propuestos. |
| `decision_tecnico` | `Pendiente`, `Aceptada`, `Modificada` o `Descartada`. |
| `solucion_final_tecnico` | Solución aceptada o modificada por el técnico. |
| `tiempo_procesamiento_ms` | Duración total del flujo RAG. |
| `es_dato_sintetico` | `false` en el flujo web; `true` en las ejecuciones del experimento. |
| `prompt_enviado` | Instrucciones de sistema y entrada completa. |
| `respuesta_cruda` | Cuerpo original devuelto por Gemini en formato JSON legible. |
| `respuesta_estructurada` | JSON parseado y validado. |
| `estado` | `exitosa` o `error`. |
| `error_mensaje` | Detalle del fallo, sin la API key. |
| `tokens_entrada`, `tokens_salida` | Consumo reportado por Gemini. |
| `parametros` | Temperatura, límite de fuentes, consulta de recuperación y cantidad de fuentes. |
| `confianza` | Valor de 0 a 100 declarado por el modelo. |
| `fecha_decision`, `comentario_tecnico` | Datos de la decisión humana. |

### `asistente_rag_fuentes`

Se guarda una fila por artículo recuperado:

- `posicion` (1 a 5);
- `id_articulo`;
- `score` FULLTEXT cuando existe;
- `fragmento` con título y síntomas;
- `fecha_recuperacion`.

La relación permite auditar exactamente qué contexto recibió el modelo, incluso cuando la llamada falló después de la recuperación.

## Roles y permisos

| Acción | Solicitante | Supervisor | Técnico | Administrador |
|---|:---:|:---:|:---:|:---:|
| Ver panel RAG del ticket | No | Sí | Solo tickets asignados | Sí |
| Generar recomendación | No | Sí | Solo tickets asignados | Sí |
| Decidir recomendación | No | Sí | Solo tickets asignados | Sí |
| Aplicar sugerencias al ticket | No | Sí | Solo ticket asignado no cerrado | Sí |
| Ver bitácora general `/rag/evaluaciones` | No | Sí | No | Sí |
| Ver detalle técnico de una evaluación | No | Sí | Solo evaluaciones de tickets asignados | Sí |

Un ticket Cerrado no permite generar, decidir ni aplicar sugerencias. El técnico no asignado recibe HTTP 403 aunque conozca el ID del ticket o de la evaluación.

## Rutas

| Método | Ruta | Nombre | Acceso |
|---|---|---|---|
| POST | `/tickets/{ticket}/rag` | `tickets.rag.generate` | Política `generateRag`; límite 6/min |
| POST | `/tickets/{ticket}/rag/{evaluacion}/decision` | `tickets.rag.decision` | Política `decideRag` |
| POST | `/tickets/{ticket}/rag/{evaluacion}/aplicar` | `tickets.rag.apply` | Política `decideRag`; evaluación del mismo ticket y no Descartada |
| GET | `/rag/evaluaciones` | `rag.index` | Supervisor y Administrador (`viewAny`) |
| GET | `/rag/evaluaciones/{evaluacion}` | `rag.show` | Política `view`: Supervisor, Administrador o Técnico del ticket |

Todas las rutas están dentro del middleware `auth` y usan CSRF.

## Manejo de errores

Se registra una evaluación con estado `error` cuando:

- falta `GEMINI_API_KEY`;
- Gemini no responde o devuelve HTTP 4xx/5xx;
- la conexión expira;
- la respuesta no contiene contenido;
- el contenido no es un JSON válido;
- faltan `posible_causa` o `solucion_recomendada`.

En todos esos casos:

- `solucion_recomendada` queda nula;
- `respuesta_estructurada` queda nula;
- `error_mensaje` conserva el motivo;
- se registra `ERROR_RECOMENDACION_RAG` en auditoría;
- la interfaz muestra el error y permite reintentar.

La API key se reemplaza por `[API_KEY_OCULTA]` si aparece en un mensaje de error.

## Interfaz

- **Detalle del ticket:** tarjeta “Asistente RAG” con estado, modelo, latencia, tokens, confianza, sugerencias, causa, solución y fuentes.
- **Generación:** botón “Generar recomendación” o “Regenerar recomendación”; se deshabilita si no hay clave configurada.
- **Fuentes:** enlaces a los artículos de la base de conocimiento cuando el usuario tiene permiso para verlos.
- **Decisión:** formulario con opciones Aceptar, Modificar y Descartar. Modificar exige solución final; Descartar exige comentario.
- **Copiar solución:** botón que traslada la recomendación al campo `solucion_aplicada` del formulario de estado del ticket.
- **Bitácora:** `/rag/evaluaciones` con filtros por texto, estado y decisión; el detalle muestra prompt, respuesta estructurada, respuesta cruda y fuentes.
- **Navegación:** el enlace “Evaluaciones RAG” solo aparece para Supervisor y Administrador.

## Pruebas ejecutadas

Archivos:

- `tests/Feature/AsistenteRagTest.php`
- `tests/Feature/GeminiClientTest.php`

Cobertura:

- generación exitosa con contexto FULLTEXT y persistencia de evaluación/fuentes;
- validación de la petición enviada a Gemini (modelo, cabecera, instrucciones de sistema y JSON);
- bloqueo para Solicitante, técnico no asignado y ticket cerrado;
- error por clave ausente sin recomendación ficticia;
- error HTTP 429 con ocultamiento de la clave;
- error por JSON inválido;
- decisión Aceptada, Modificada y Descartada;
- validación de solución final y comentario obligatorios;
- inmutabilidad de una decisión ya registrada;
- visibilidad del panel por rol;
- bitácora y detalle para Administrador;
- cliente Gemini: clave obligatoria, error HTTP, respuesta vacía y parseo de tokens.

Resultado verificado: **18 pruebas aprobadas, 114 aserciones**.

Suite completa del proyecto: **75 pruebas aprobadas, 357 aserciones**.

### Verificación HTTP manual

| Caso | Resultado |
|---|---|
| Técnico asignado abre el ticket | Panel RAG visible |
| Técnico asignado abre la bitácora | HTTP 403 |
| Solicitante abre el ticket | Panel RAG oculto |
| Solicitante abre la bitácora | HTTP 403 |
| Supervisor abre ticket y bitácora | HTTP 200 |
| Administrador abre la bitácora | HTTP 200 y menú visible |
| Técnico no asignado abre el ticket | HTTP 403 |
| Sin `GEMINI_API_KEY` | Aviso visible y botón deshabilitado |

## Validación real ejecutada

La generación real con Gemini se ejecutó el **09/11/2026** contra la API de Google con la clave local de `Avance_U2/.env`, usando la sesión de `tecnico1.demo@demo.test` y el ticket `TKT-2026-0001`.

### Incidente inicial y corrección de modelo

El primer intento usó `gemini-2.5-flash` y Gemini respondió **HTTP 404**:

```text
This model models/gemini-2.5-flash is no longer available to new users.
```

La interacción quedó registrada como evaluación `#1` con estado `error`, sin solución inventada y con el evento `ERROR_RECOMENDACION_RAG` en auditoría. Se consultó la lista real de modelos habilitados para la clave y se cambió la configuración a `gemini-3.8-flash`, que soporta `generateContent`.

### Resultado exitoso

| Dato | Valor |
|---|---|
| Evaluación | `#2` |
| Ticket | `TKT-2026-0001` |
| Estado | `exitosa` |
| Proveedor / modelo | `Google` / `gemini-3.8-flash` |
| Latencia | `8014 ms` |
| Tokens | `1009` entrada / `229` salida |
| Confianza declarada | `95 %` |
| Fuentes | 3 artículos |
| Fuente principal | `KB-2026-001` con score `7.7026` |
| Otras fuentes | `KB-2026-002` (score `0.4531`) y `KB-2026-003` (score `0.0906`) |
| Categoría sugerida | Acceso y Credenciales Incorrectas |
| Prioridad sugerida | Alta |
| Decisión humana | `Aceptada` |
| Auditoría | `GENERAR_RECOMENDACION_RAG` y `DECISION_RAG` |

La página del ticket mostró la recomendación real, las fuentes y la confianza; la decisión `Aceptada` copió la solución recomendada a `solucion_final_tecnico` y quedó auditada con el usuario `tecnico1`.

El procedimiento para repetir la validación es:

1. Configurar `GEMINI_API_KEY` en `Avance_U2/.env`.
2. Ejecutar `php artisan config:clear`.
3. Iniciar sesión como `tecnico1.demo@demo.test`.
4. Abrir `TKT-2026-0001` y generar la recomendación.
5. Verificar la evaluación en estado `exitosa`, con fuentes, tokens, latencia y solución.
6. Registrar una decisión y comprobar el evento `DECISION_RAG` en auditoría.

Si la clave no está configurada o Gemini falla, el sistema no simula la respuesta: registra el error y lo muestra en la interfaz.

## Seguridad y privacidad

- La clave permanece en el servidor y se envía en cabecera.
- El prompt separa instrucciones de sistema y datos no confiables para mitigar inyección de prompt.
- El texto del ticket y de los artículos se trunca antes de enviarlo al modelo.
- El prompt y la respuesta se guardan para auditoría; el acceso al detalle está restringido a Supervisor y Administrador.
- La FK de `id_ticket` usa `cascadeOnDelete`: al eliminar un ticket se eliminan sus evaluaciones y fuentes asociadas. La bitácora conserva las evaluaciones de los tickets existentes.
- No se almacenan credenciales ni secretos en la base de datos.

## Archivos principales

- `app/Contracts/LlmClient.php`
- `app/Services/Llm/GeminiClient.php`
- `app/Services/Llm/LlmResponse.php`
- `app/Services/Llm/LlmException.php`
- `app/Services/Rag/KnowledgeRetriever.php`
- `app/Services/Rag/AsistenteRagService.php`
- `app/Services/Rag/RagException.php`
- `app/Http/Controllers/AsistenteRagController.php`
- `app/Http/Requests/RagDecisionRequest.php`
- `app/Policies/EvaluacionRagPolicy.php`
- `app/Policies/TicketPolicy.php`
- `resources/views/tickets/_rag.blade.php`
- `resources/views/rag/index.blade.php`
- `resources/views/rag/show.blade.php`
- `tests/Feature/AsistenteRagTest.php`
- `tests/Feature/GeminiClientTest.php`
