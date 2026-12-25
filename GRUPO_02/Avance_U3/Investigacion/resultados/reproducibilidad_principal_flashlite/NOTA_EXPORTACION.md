# Nota sobre la copia pública del paquete de reproducibilidad

**Carpeta:** `06_Investigacion/resultados/reproducibilidad_principal_flashlite/`  
**Origen:** `storage/app/private/reproducibilidad/rag/u3-formal-reducido-flashlite-2026-12-21/` (no versionado)  
**Fecha de exportación:** 2026-12-22

Esta carpeta es una copia del paquete original de `php artisan rag:reproducibilidad` para la corrida `u3-formal-reducido-flashlite-2026-12-21`, con una única exclusión deliberada:

- **Excluido:** `evaluacion_humana/mapa_metodos.csv` (SHA-256 original `729922cbcb158d2f83363030de9a631811cc2cb22274b02a4a490c490337a979`). Ese archivo asocia cada ítem del cuadernillo ciego con su método real; se mantiene solo en el entorno local privado para preservar el ciego de la evaluación humana y no se distribuye en el repositorio ni en las entregas.

Consecuencias:

- `MANIFEST_SHA256.txt` es el manifiesto original e incluye 13 entradas. Las 12 entradas correspondientes a archivos presentes coinciden exactamente con sus hashes; la entrada de `evaluacion_humana/mapa_metodos.csv` no tiene archivo en esta copia.
- `evaluacion_humana/cuadernillo_evaluacion.csv` y `evaluacion_humana/LEEME.txt` sí están incluidos y coinciden con el manifiesto.
- El resto del paquete (dataset, configuración saneada, prompts, respuestas crudas, resultados y métricas) está íntegro. `config_snapshot.json` no contiene la API key; solo indica `gemini_api_key_presente: true`.

Para obtener el paquete completo con el mapa, ejecutar `php artisan rag:reproducibilidad --resultados=<ruta>/resultados.json` en el entorno local con la base del experimento y la API key configurada en `.env`.
