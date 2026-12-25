# Paquete de reproducibilidad — Experimento RAG HelpDesk RAG U3

**Run ID:** `u3-formal-reducido-flashlite-2026-12-21`  
**Generado:** 2026-12-21T21:26:35-05:00  
**Ejecuciones incluidas:** 27

Este paquete contiene todo lo necesario para auditar y repetir el experimento comparativo entre
`Asistente_RAG`, `LLM_Sin_Contexto` y `Recuperacion_KB`. No contiene claves de API ni credenciales.

## Contenido

| Ruta | Descripción |
|---|---|
| `dataset/casos_v1.json` | 30 casos sintéticos etiquetados (SHA-256 `e948e8a68f0011c22fd443c17ec899cd9aee087fc7d81f0b7d85b1e3d348ef63`). |
| `dataset/corpus_v1.json` | 18 artículos de evaluación `KB-EVAL-001..018` (SHA-256 `c6ad7e514d045540c558482afb8355736f6969ba361f43f25ee8ecec355d4586`). |
| `config_snapshot.json` | Configuración saneada del experimento y del entorno (sin API key). |
| `prompts/prompts.jsonl` | Prompts exactos enviados por evaluación (desde la tabla de evaluaciones). |
| `raw/evaluaciones.jsonl` | Respuestas crudas, estructuradas, tokens, latencia y parámetros por evaluación. |
| `raw/resultados.json` / `raw/resultados.csv` | Salida original del ejecutor `rag:experiment`. |
| `resultados/metricas.json` | Métricas recalculadas con `rag:metrics`. |
| `evaluacion_humana/cuadernillo_evaluacion.csv` | Cuadernillo ciego para la rúbrica humana (si hubo resultados exitosos). |
| `metadata.json` | Conteos y advertencias del empaquetado. |
| `MANIFEST_SHA256.txt` | SHA-256 de cada archivo del paquete. |

## Resumen de métricas

| Método | n | Accuracy categoría | Macro F1 | P@5 |
|---|---:|---:|---:|---:|
| Asistente_RAG | 9 | 100.0% | 100.0% | 0.267 |
| LLM_Sin_Contexto | 9 | 66.7% | 72.2% | no aplica |
| Recuperacion_KB | 9 | 100.0% | 100.0% | 0.267 |

## Cómo reproducir

1. Crear una base de datos dedicada (por ejemplo `helpdesk_rag_eval_db`) y apuntar `DB_DATABASE` a ella en `.env`.
2. Instalar dependencias y preparar la aplicación:
   ```bash
   composer install
   php artisan key:generate
   php artisan migrate:fresh --seed
   php artisan db:seed --class=EvaluacionRagSeeder
   ```
3. Eliminar los artículos de demostración ajenos al corpus de evaluación (o usar una BD donde solo exista `KB-EVAL-*`):
   ```sql
   DELETE FROM base_conocimiento WHERE codigo_articulo NOT LIKE 'KB-EVAL-%';
   ```
4. Configurar `GEMINI_API_KEY` en `.env` y verificar el modelo:
   ```bash
   php artisan ia:verificar-modelo
   ```
5. Ejecutar el experimento con semilla fija de casos y parámetros equivalentes:
   ```bash
   php artisan rag:experiment --metodo=Asistente_RAG,LLM_Sin_Contexto,Recuperacion_KB --intentos=4 --espera-ms=2500 --pausa-ms=1200 --run-id=u3-formal-reducido-flashlite-2026-12-21-replica
   php artisan rag:metrics storage/app/private/experimentos/rag/u3-formal-reducido-flashlite-2026-12-21-replica/resultados.json
   ```
6. Evaluación humana opcional:
   ```bash
   php artisan rag:evaluacion-humana exportar --resultados=<ruta>/resultados.json
   php artisan rag:evaluacion-humana consolidar --hoja=<cuadernillo calificado>.csv
   ```

## Notas

- El prompt experimental es ciego: omite servicio, categoría y prioridad actuales del ticket; la recuperación sí usa los metadatos del ticket.
- El modelo efectivo puede ser el de respaldo (`gemini-helium`) si el principal devuelve 503/404; `modelo_utilizado` se registra por ejecución.
- La latencia depende de la red, la cuota de la API y la máquina; los resultados son exploratorios (n = 30 casos sintéticos).
- Advertencias del empaquetado: Ninguna.