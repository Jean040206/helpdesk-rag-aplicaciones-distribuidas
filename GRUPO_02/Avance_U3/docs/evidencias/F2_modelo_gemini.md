# Evidencia F2.1 — Verificación del modelo Gemini

**Fecha:** 2026-12-20  
**Árbol:** `GRUPO_02/Avance_U3` (rama local `u3`)  
**Comando:** `php artisan ia:verificar-modelo`  
**Configuración:** `GEMINI_MODEL=gemini-4-hydrogen`, `GEMINI_MODEL_FALLBACK=gemini-helium` (la clave vive solo en `.env` y no se imprime).

## 1. Lista de modelos habilitados

La consulta `GET {GEMINI_BASE_URL}/models` con la clave local respondió **HTTP 200** y devolvió **54 modelos** con `supportedGenerationMethods` incluyendo `generateContent`.

Entre ellos figuran los modelos previstos en la decisión C:

- `models/gemini-4-hydrogen`
- `models/gemini-helium`
- `models/gemini-4-helium`
- `models/gemini-4-argon`, `models/gemini-4-carbon`, `models/gemini-4-neon`
- `models/gemini-3.8-flash` (modelo histórico de U2)

## 2. Llamada controlada

Prompt: `Devuelve únicamente este objeto JSON: {"ok": true, "proposito": "verificacion"}` con `temperature = 0`, `response_json = true` y presupuesto de salida de 256 tokens.

| Paso | Resultado |
|---|---|
| Intento con `gemini-4-hydrogen` (modelo configurado) | **HTTP 503** — «This model is currently experiencing high demand. Spikes in demand are usually temporary. Please try again later.» |
| Reintento manual con `gemini-4-hydrogen` | **HTTP 503** (mismo mensaje) |
| Respaldo automático `gemini-helium` | **HTTP 200**, `modelVersion: gemini-helium`, 141 tokens de entrada, 14 tokens de salida, 27 329 ms de latencia total (incluye el intento fallido) |
| Contenido recibido | `{"ok": true, "proposito": "verificacion"}` |

No se expuso la API key en la salida del comando ni en esta evidencia; el comando reemplaza cualquier aparición de la clave por `[API_KEY_OCULTA]`.

## 3. Ajustes derivados de la verificación

1. **Modelo de respaldo configurable.** `GeminiClient` intenta primero `services.gemini.model` y, si el proveedor responde HTTP 404 (modelo no disponible), HTTP 400 con mensaje de modelo inexistente/no soportado, o HTTP 503 (saturación temporal), reintenta una vez con `services.gemini.fallback_model` (`gemini-helium`). No usa el respaldo ante errores de autenticación (400/401 por clave inválida). Si ambos fallan, el mensaje incluye ambos códigos y detalles sin la clave.
2. **Presupuesto de salida.** La primera llamada al respaldo con 64 tokens devolvió solo una parte de razonamiento (`thought`) y ningún texto visible. Se amplió el presupuesto de la verificación a 256 tokens y `GeminiClient` ahora toma la primera parte de texto visible, ignorando partes con `thought: true`.
3. **Configuración unificada.** `gemini-4-hydrogen` es el modelo por defecto en `config/services.php`, `.env.example`, `AsistenteRagService` (respaldo del nombre persistido si no hay respuesta) y pruebas; `gemini-helium` es el respaldo. El `.env` local ya usaba `gemini-4-hydrogen` y no se versionó.
4. **Trazabilidad.** Cada evaluación RAG guarda `modelo_utilizado` con el `modelVersion` reportado por Gemini y, en `parametros`, `modelo_configurado` y `modelo_respaldo`.

## 4. Modelo efectivo

Mientras `gemini-4-hydrogen` mantenga la respuesta 503, el modelo que responde y queda registrado en `modelo_utilizado` es `gemini-helium`. Si el principal se recupera, se usará automáticamente `gemini-4-hydrogen`; para fijar una elección concreta en la ejecución experimental se recomienda dejar constancia del `modelVersion` reportado en cada registro.

## 5. Reproducción

```bash
php artisan ia:verificar-modelo --solo-listar   # solo consulta la lista de modelos
php artisan ia:verificar-modelo                # lista + una llamada controlada
```

Pruebas automatizadas: `tests/Feature/GeminiClientTest.php` (cliente, respaldo 404/503, extracción de texto, comando de verificación).

## 6. Verificaciones adicionales de modelos (21/12/2026)

Ante la indisponibilidad de `gemini-4-hydrogen` y la inestabilidad de `gemini-helium` durante el experimento F3.5, se ejecutaron verificaciones adicionales con `php artisan ia:verificar-modelo` usando variables de entorno del proceso (sin cambiar código ni `.env`). Las salidas completas, sin API key, están en `06_Investigacion/resultados/verificaciones_modelo/`:

| Registro | Modelo principal / respaldo | Resultado |
|---|---|---|
| `verificacion_helium_2026-12-21.txt` | `gemini-helium` / `gemini-helium` | HTTP 200, `modelVersion=gemini-helium`, 141/14 tokens, 15 342 ms. |
| `verificacion_flash_2026-12-21.txt` | `gemini-3.8-flash` / `gemini-3.7-flash` | HTTP 200 con 36/6 tokens y 11 887 ms; la salida quedó truncada en `{"ok": true, "`. |
| `verificacion_flash37_2026-12-21.txt` | `gemini-3.7-flash` / `gemini-3.8-flash` | HTTP 503 en principal y respaldo (alta demanda). |
| `verificacion_flash25_2026-12-21.txt` | `gemini-2.5-flash` / `gemini-helium` | HTTP 404 en principal (`models/gemini-2.5-flash is no longer available to new users`) y HTTP 503 en respaldo. |
| `verificacion_flash35lite_2026-12-21.txt` | `gemini-3.5-flash-lite` / `gemini-3.5-flash` | **HTTP 200**, `modelVersion=gemini-3.5-flash-lite`, 36/21 tokens, 8 901 ms; contenido `{"ok": true, "proposito": "verificacion"}`. |

Con ese resultado se ejecutó la corrida principal del experimento (`u3-formal-reducido-flashlite-2026-12-21`, 27 filas, 24 exitosas y 3 errores), documentada en [`F3_seguridad_validacion.md`](F3_seguridad_validacion.md) y `docs/pruebas.md`. La disponibilidad de los modelos fue intermitente: `gemini-3.8-flash` respondió en la verificación y luego devolvió 503; la corrida reducida con ese modelo se detuvo tras 6 filas por latencias altas y errores, sin generar `resultados.json`.
