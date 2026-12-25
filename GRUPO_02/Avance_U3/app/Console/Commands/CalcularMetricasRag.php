<?php

namespace App\Console\Commands;

use App\Services\Rag\Evaluacion\MetricasRagService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use JsonException;
use RuntimeException;
use Throwable;

class CalcularMetricasRag extends Command
{
    protected $signature = 'rag:metrics
        {archivo? : Ruta a resultados.json o al directorio que lo contiene (por defecto, la ejecución más reciente)}
        {--salida= : Ruta del archivo metricas.json (por defecto, junto a resultados.json)}
        {--sin-guardar : Calcula y muestra las métricas sin escribir metricas.json}';

    protected $description = 'Calcula accuracy, macro F1, Precision@5, Recall@5, MRR, latencias, tokens y errores del experimento RAG';

    public function handle(MetricasRagService $servicio): int
    {
        try {
            $archivo = $this->resolverArchivo();
            $contenido = File::get($archivo);
            $manifest = json_decode($contenido, true, 512, JSON_THROW_ON_ERROR);

            if (! is_array($manifest)) {
                $this->error('El archivo de resultados no contiene un objeto JSON válido.');

                return self::FAILURE;
            }

            $metricas = $servicio->calcular($manifest, $archivo);
        } catch (JsonException $exception) {
            $this->error('JSON inválido: '.$exception->getMessage());

            return self::FAILURE;
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->imprimirTablas($metricas);

        $this->newLine();
        $this->line('Fuente: '.$archivo);

        if ($this->option('sin-guardar')) {
            return self::SUCCESS;
        }

        try {
            $rutaSalida = $this->resolverSalida($archivo);
            File::ensureDirectoryExists(dirname($rutaSalida));
            File::put(
                $rutaSalida,
                json_encode($metricas, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)
            );
        } catch (Throwable $exception) {
            $this->error('No se pudieron guardar las métricas: '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->info('Métricas guardadas en: '.$rutaSalida);

        return self::SUCCESS;
    }

    private function resolverArchivo(): string
    {
        $argumento = $this->argument('archivo');

        if (is_string($argumento) && trim($argumento) !== '') {
            $ruta = trim($argumento);

            if (is_dir($ruta)) {
                $ruta = rtrim($ruta, '/\\').DIRECTORY_SEPARATOR.'resultados.json';
            }

            if (! is_file($ruta)) {
                throw new RuntimeException("No existe el archivo de resultados: {$ruta}");
            }

            return $ruta;
        }

        $base = storage_path('app/private/experimentos/rag');
        $candidatos = glob($base.DIRECTORY_SEPARATOR.'*'.DIRECTORY_SEPARATOR.'resultados.json') ?: [];

        if ($candidatos === []) {
            throw new RuntimeException(
                "No hay ejecuciones en {$base}. Indique la ruta a resultados.json o ejecute rag:experiment primero."
            );
        }

        usort($candidatos, fn (string $a, string $b): int => filemtime($b) <=> filemtime($a));

        return $candidatos[0];
    }

    private function resolverSalida(string $archivoFuente): string
    {
        $salida = $this->option('salida');

        if (! is_string($salida) || trim($salida) === '') {
            return dirname($archivoFuente).DIRECTORY_SEPARATOR.'metricas.json';
        }

        $salida = trim($salida);

        if (is_dir($salida) || str_ends_with($salida, '/') || str_ends_with($salida, '\\')) {
            return rtrim($salida, '/\\').DIRECTORY_SEPARATOR.'metricas.json';
        }

        return $salida;
    }

    /**
     * @param  array<string, mixed>  $metricas
     */
    private function imprimirTablas(array $metricas): void
    {
        $metodos = $metricas['resumen']['por_metodo'];

        $this->info('Métricas del experimento RAG — run: '.($metricas['run_id'] ?? 'n/d'));
        $this->line('Ejecuciones: '.$metricas['resumen']['total_ejecuciones']
            .' | Dataset v'.($metricas['dataset']['version'] ?? 'n/d')
            .' | Corpus v'.($metricas['dataset']['corpus_version'] ?? 'n/d')
            .' | K='.$metricas['definiciones']['k_recuperacion']);

        $this->newLine();
        $this->line('Clasificación y recuperación');
        $this->table(
            ['Método', 'Total', 'Exitosas', 'Errores', 'Éxito', 'Acc. servicio', 'Acc. categoría', 'Macro F1', 'Acc. prioridad', 'P@5', 'R@5', 'MRR'],
            array_map(fn (string $metodo, array $m): array => [
                $metodo,
                $m['total'],
                $m['exitosas'],
                $m['errores'],
                $this->pct($m['tasa_exito']),
                $this->pct($m['clasificacion']['accuracy_servicio']),
                $this->pct($m['clasificacion']['accuracy_categoria']),
                $this->pct($m['clasificacion']['macro_f1_categoria']),
                $this->pct($m['clasificacion']['accuracy_prioridad']),
                $this->decimal($m['recuperacion']['precision_at_5']),
                $this->decimal($m['recuperacion']['recall_at_5']),
                $this->decimal($m['recuperacion']['mrr']),
            ], array_keys($metodos), array_values($metodos))
        );

        $this->newLine();
        $this->line('Latencia, tokens y confianza');
        $this->table(
            ['Método', 'Latencia media ms', 'Mediana ms', 'P95 ms', 'Tokens entrada', 'Tokens salida', 'Prom. entrada', 'Prom. salida', 'Confianza prom.', 'Modelos'],
            array_map(fn (string $metodo, array $m): array => [
                $metodo,
                $m['latencia_ms']['media'],
                $m['latencia_ms']['mediana'],
                $m['latencia_ms']['p95'],
                $m['tokens']['entrada_total'],
                $m['tokens']['salida_total'],
                $m['tokens']['entrada_promedio'] ?? '—',
                $m['tokens']['salida_promedio'] ?? '—',
                $m['confianza_promedio'] ?? '—',
                implode(', ', $m['modelos']) ?: '—',
            ], array_keys($metodos), array_values($metodos))
        );

        $this->newLine();
        $this->line('Accuracy de categoría por dificultad');
        $dificultades = [];

        foreach ($metodos as $m) {
            foreach (array_keys($m['clasificacion']['accuracy_por_dificultad']) as $dificultad) {
                $dificultades[$dificultad] = true;
            }
        }

        $dificultades = array_keys($dificultades);
        $filasDificultad = [];

        foreach ($metodos as $metodo => $m) {
            $fila = [$metodo];

            foreach ($dificultades as $dificultad) {
                $fila[] = $this->pct($m['clasificacion']['accuracy_por_dificultad'][$dificultad]['accuracy_categoria'] ?? null, '—');
            }

            $filasDificultad[] = $fila;
        }

        $this->table(array_merge(['Método'], $dificultades), $filasDificultad);

        foreach ($metodos as $metodo => $m) {
            $this->newLine();
            $this->line("F1 por categoría — {$metodo}");
            $filas = [];

            foreach ($m['clasificacion']['f1_por_categoria'] as $categoria => $valores) {
                $filas[] = [
                    $categoria,
                    $valores['tp'],
                    $valores['fp'],
                    $valores['fn'],
                    $this->decimal($valores['precision']),
                    $this->decimal($valores['recall']),
                    $this->decimal($valores['f1']),
                ];
            }

            $this->table(['Categoría', 'TP', 'FP', 'FN', 'Precision', 'Recall', 'F1'], $filas);
        }
    }

    private function pct(?float $valor, string $vacio = '—'): string
    {
        return $valor === null ? $vacio : number_format($valor * 100, 1).'%';
    }

    private function decimal(?float $valor): string
    {
        return $valor === null ? '—' : number_format($valor, 3);
    }
}
