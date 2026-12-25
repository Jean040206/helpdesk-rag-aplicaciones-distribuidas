<?php

namespace App\Console\Commands;

use App\Models\EvaluacionRag;
use App\Services\Rag\Evaluacion\DatasetEvaluacionRag;
use App\Services\Rag\Evaluacion\EvaluacionHumanaRagService;
use App\Services\Rag\Evaluacion\MetricasRagService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use JsonException;
use RuntimeException;
use Throwable;

class EmpaquetarReproduccionRag extends Command
{
    protected $signature = 'rag:reproducibilidad
        {--resultados= : Ruta a resultados.json (por defecto, la ejecución más reciente)}
        {--salida= : Directorio del paquete (por defecto storage/app/private/reproducibilidad/rag/{run_id})}';

    protected $description = 'Empaqueta dataset, configuración saneada, prompts, respuestas crudas, resultados y métricas para reproducir el experimento RAG';

    public function handle(
        DatasetEvaluacionRag $dataset,
        MetricasRagService $metricas,
        EvaluacionHumanaRagService $evaluacionHumana,
    ): int {
        try {
            $archivo = $this->resolverResultados();
            $manifest = json_decode(File::get($archivo), true, 512, JSON_THROW_ON_ERROR);

            if (! is_array($manifest)) {
                throw new RuntimeException('El archivo de resultados no contiene un objeto JSON válido.');
            }

            $resultados = $manifest['resultados'] ?? null;

            if (! is_array($resultados)) {
                throw new RuntimeException('El manifiesto no contiene la lista «resultados».');
            }

            $runId = (string) ($manifest['run_id'] ?? 'sin-run');
            $segmento = preg_replace('/[^A-Za-z0-9._-]/', '_', $runId) ?: 'sin-run';
            $salida = trim((string) $this->option('salida'));
            $salida = $salida !== '' ? $salida : storage_path('app/private/reproducibilidad/rag/'.$segmento);

            if (File::isDirectory($salida) && count(File::files($salida)) > 0) {
                throw new RuntimeException("El directorio de salida ya existe y no está vacío: {$salida}");
            }

            File::ensureDirectoryExists($salida);
            File::ensureDirectoryExists($salida.'/dataset');
            File::ensureDirectoryExists($salida.'/prompts');
            File::ensureDirectoryExists($salida.'/raw');
            File::ensureDirectoryExists($salida.'/resultados');

            // Dataset versionado con hashes.
            $rutasDataset = [
                'casos_v1.json' => $dataset->rutaCasos(),
                'corpus_v1.json' => $dataset->rutaCorpus(),
            ];

            $hashesDataset = [];

            foreach ($rutasDataset as $nombre => $ruta) {
                if (! is_file($ruta)) {
                    throw new RuntimeException("No existe el archivo del dataset: {$ruta}");
                }

                File::copy($ruta, $salida.'/dataset/'.$nombre);
                $hashesDataset[$nombre] = hash_file('sha256', $ruta);
            }

            // Configuración saneada: nunca incluye la clave de API.
            $configuracion = is_array($manifest['configuracion'] ?? null) ? $manifest['configuracion'] : [];
            $snapshot = [
                'run_id' => $runId,
                'generado_en' => now()->toIso8601String(),
                'dataset' => $manifest['dataset'] ?? [],
                'configuracion_experimento' => $configuracion,
                'configuracion_entorno' => [
                    'app_env' => config('app.env'),
                    'timezone' => config('app.timezone'),
                    'gemini_model' => config('services.gemini.model'),
                    'gemini_fallback_model' => config('services.gemini.fallback_model'),
                    'gemini_temperature' => (float) config('services.gemini.temperature'),
                    'gemini_max_output_tokens' => (int) config('services.gemini.max_output_tokens'),
                    'gemini_timeout' => (int) config('services.gemini.timeout'),
                    'gemini_base_url' => config('services.gemini.base_url'),
                    'gemini_api_key_presente' => trim((string) config('services.gemini.key')) !== '',
                    'php_version' => PHP_VERSION,
                    'laravel_version' => app()->version(),
                    'database_connection' => config('database.default'),
                    'database_name' => (string) config('database.connections.'.config('database.default').'.database'),
                ],
                'hashes_dataset' => $hashesDataset,
                'nota' => 'La API key de Gemini no se incluye en este paquete; se configura en .env del entorno de ejecución.',
            ];

            File::put(
                $salida.'/config_snapshot.json',
                json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)
            );

            // Evaluaciones crudas desde la base de datos (prompts y respuestas).
            $ids = array_values(array_filter(array_map(
                fn (array $fila): int => (int) ($fila['id_evaluacion_rag'] ?? 0),
                array_filter($resultados, 'is_array')
            ), fn (int $id): bool => $id > 0));

            $evaluaciones = $ids === []
                ? collect()
                : EvaluacionRag::with('fuentes.articulo')
                    ->whereIn('id_evaluacion_rag', $ids)
                    ->orderBy('id_evaluacion_rag')
                    ->get();

            $lineasPrompts = [];
            $lineasRespuestas = [];

            foreach ($evaluaciones as $evaluacion) {
                $experimento = $evaluacion->parametros['experimento'] ?? [];

                $lineasPrompts[] = json_encode([
                    'id_evaluacion_rag' => $evaluacion->id_evaluacion_rag,
                    'caso_id' => $experimento['caso_id'] ?? null,
                    'metodo' => $evaluacion->metodo_ia,
                    'repeticion' => $experimento['repeticion'] ?? null,
                    'intento' => $experimento['intento'] ?? null,
                    'modelo_utilizado' => $evaluacion->modelo_utilizado,
                    'prompt_enviado' => $evaluacion->prompt_enviado,
                    'fuentes' => $evaluacion->fuentes->map(fn ($fuente): array => [
                        'codigo_articulo' => $fuente->articulo?->codigo_articulo,
                        'posicion' => $fuente->posicion,
                        'score' => $fuente->score,
                    ])->all(),
                    'parametros' => $evaluacion->parametros,
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

                $lineasRespuestas[] = json_encode([
                    'id_evaluacion_rag' => $evaluacion->id_evaluacion_rag,
                    'caso_id' => $experimento['caso_id'] ?? null,
                    'metodo' => $evaluacion->metodo_ia,
                    'repeticion' => $experimento['repeticion'] ?? null,
                    'intento' => $experimento['intento'] ?? null,
                    'estado' => $evaluacion->estado,
                    'error_mensaje' => $evaluacion->error_mensaje,
                    'modelo_utilizado' => $evaluacion->modelo_utilizado,
                    'tokens_entrada' => $evaluacion->tokens_entrada,
                    'tokens_salida' => $evaluacion->tokens_salida,
                    'tiempo_procesamiento_ms' => $evaluacion->tiempo_procesamiento_ms,
                    'respuesta_estructurada' => $evaluacion->respuesta_estructurada,
                    'respuesta_cruda' => $evaluacion->respuesta_cruda,
                    'parametros' => $evaluacion->parametros,
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }

            File::put($salida.'/prompts/prompts.jsonl', $lineasPrompts === [] ? '' : implode("\n", $lineasPrompts)."\n");
            File::put($salida.'/raw/evaluaciones.jsonl', $lineasRespuestas === [] ? '' : implode("\n", $lineasRespuestas)."\n");

            // Resultados originales y métricas recalculadas.
            File::copy($archivo, $salida.'/raw/resultados.json');
            $csvOrigen = dirname($archivo).DIRECTORY_SEPARATOR.'resultados.csv';

            if (is_file($csvOrigen)) {
                File::copy($csvOrigen, $salida.'/raw/resultados.csv');
            }

            $metricasCalculadas = $metricas->calcular($manifest, 'raw/resultados.json');
            File::put(
                $salida.'/resultados/metricas.json',
                json_encode($metricasCalculadas, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)
            );

            // Cuadernillo ciego de evaluación humana (si hay resultados exitosos).
            $cuadernillo = null;

            try {
                $evaluacionHumana->exportar($manifest, $salida.'/evaluacion_humana', $runId);
                $cuadernillo = 'evaluacion_humana/cuadernillo_evaluacion.csv';
            } catch (Throwable) {
                $cuadernillo = null;
            }

            $advertencias = [];

            if ($ids !== [] && $evaluaciones->count() !== count(array_unique($ids))) {
                $advertencias[] = 'No se encontraron en la base de datos todas las evaluaciones referenciadas por resultados.json ('
                    .$evaluaciones->count().' de '.count(array_unique($ids)).'). Ejecute el comando con la misma BD del experimento.';
            }

            $metadata = [
                'run_id' => $runId,
                'generado_en' => now()->toIso8601String(),
                'total_ejecuciones' => count($resultados),
                'evaluaciones_en_resultados' => count($ids),
                'evaluaciones_en_bd' => $evaluaciones->count(),
                'prompts_exportados' => count($lineasPrompts),
                'respuestas_exportadas' => count($lineasRespuestas),
                'cuadernillo_humano' => $cuadernillo,
                'advertencias' => $advertencias,
            ];

            File::put(
                $salida.'/metadata.json',
                json_encode($metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)
            );

            File::put($salida.'/README.md', $this->generarReadme($runId, $metadata, $metricasCalculadas, $hashesDataset));

            // Manifiesto de integridad de todos los archivos del paquete.
            $lineasManifiesto = [];
            $iterador = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($salida, \FilesystemIterator::SKIP_DOTS)
            );
            $rutas = [];

            foreach ($iterador as $archivoItem) {
                if (! $archivoItem->isFile()) {
                    continue;
                }

                $rutaAbsoluta = $archivoItem->getPathname();
                $relativa = str_replace('\\', '/', substr($rutaAbsoluta, strlen($salida) + 1));

                if ($relativa === 'MANIFEST_SHA256.txt') {
                    continue;
                }

                $rutas[$relativa] = $rutaAbsoluta;
            }

            ksort($rutas);

            foreach ($rutas as $relativa => $rutaAbsoluta) {
                $lineasManifiesto[] = hash_file('sha256', $rutaAbsoluta).'  '.$relativa;
            }

            File::put($salida.'/MANIFEST_SHA256.txt', implode("\n", $lineasManifiesto)."\n");

            $this->info('Paquete de reproducibilidad generado.');
            $this->table(['Indicador', 'Valor'], [
                ['Run ID', $runId],
                ['Ejecuciones', (string) count($resultados)],
                ['Prompts exportados (BD)', (string) count($lineasPrompts)],
                ['Respuestas exportadas (BD)', (string) count($lineasRespuestas)],
                ['Directorio', $salida],
                ['Archivos en manifiesto', (string) count($lineasManifiesto)],
            ]);

            foreach ($advertencias as $advertencia) {
                $this->warn('Advertencia: '.$advertencia);
            }

            return self::SUCCESS;
        } catch (JsonException $exception) {
            $this->error('JSON inválido: '.$exception->getMessage());

            return self::FAILURE;
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @param  array<string, mixed>  $metricas
     * @param  array<string, string>  $hashesDataset
     */
    private function generarReadme(string $runId, array $metadata, array $metricas, array $hashesDataset): string
    {
        $casosHash = $hashesDataset['casos_v1.json'] ?? 'n/d';
        $corpusHash = $hashesDataset['corpus_v1.json'] ?? 'n/d';
        $ejecuciones = (int) $metadata['total_ejecuciones'];
        $tabla = [];

        foreach (($metricas['resumen']['por_metodo'] ?? []) as $metodo => $valores) {
            $tabla[] = sprintf(
                '| %s | %d | %s | %s | %s |',
                $metodo,
                $valores['total'],
                number_format($valores['clasificacion']['accuracy_categoria'] * 100, 1).'%',
                number_format($valores['clasificacion']['macro_f1_categoria'] * 100, 1).'%',
                $valores['recuperacion']['precision_at_5'] === null
                    ? 'no aplica'
                    : number_format($valores['recuperacion']['precision_at_5'], 3)
            );
        }

        $filas = implode("\n", $tabla ?: ['| — | — | — | — | — |']);
        $advertencias = $metadata['advertencias'] === []
            ? 'Ninguna.'
            : '- '.implode("\n- ", $metadata['advertencias']);

        return <<<MD
# Paquete de reproducibilidad — Experimento RAG HelpDesk RAG U3

**Run ID:** `{$runId}`  
**Generado:** {$metadata['generado_en']}  
**Ejecuciones incluidas:** {$ejecuciones}

Este paquete contiene todo lo necesario para auditar y repetir el experimento comparativo entre
`Asistente_RAG`, `LLM_Sin_Contexto` y `Recuperacion_KB`. No contiene claves de API ni credenciales.

## Contenido

| Ruta | Descripción |
|---|---|
| `dataset/casos_v1.json` | 30 casos sintéticos etiquetados (SHA-256 `{$casosHash}`). |
| `dataset/corpus_v1.json` | 18 artículos de evaluación `KB-EVAL-001..018` (SHA-256 `{$corpusHash}`). |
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
{$filas}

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
   php artisan rag:experiment --metodo=Asistente_RAG,LLM_Sin_Contexto,Recuperacion_KB --intentos=4 --espera-ms=2500 --pausa-ms=1200 --run-id={$runId}-replica
   php artisan rag:metrics storage/app/private/experimentos/rag/{$runId}-replica/resultados.json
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
- Advertencias del empaquetado: {$advertencias}
MD;
    }

    private function resolverResultados(): string
    {
        $opcion = trim((string) $this->option('resultados'));

        if ($opcion !== '') {
            $ruta = is_dir($opcion) ? rtrim($opcion, '/\\').DIRECTORY_SEPARATOR.'resultados.json' : $opcion;

            if (! is_file($ruta)) {
                throw new RuntimeException("No existe el archivo de resultados: {$ruta}");
            }

            return $ruta;
        }

        $base = storage_path('app/private/experimentos/rag');
        $candidatos = glob($base.DIRECTORY_SEPARATOR.'*'.DIRECTORY_SEPARATOR.'resultados.json') ?: [];

        if ($candidatos === []) {
            throw new RuntimeException(
                "No hay ejecuciones en {$base}. Indique --resultados=<ruta a resultados.json> o ejecute rag:experiment primero."
            );
        }

        usort($candidatos, fn (string $a, string $b): int => filemtime($b) <=> filemtime($a));

        return $candidatos[0];
    }
}
