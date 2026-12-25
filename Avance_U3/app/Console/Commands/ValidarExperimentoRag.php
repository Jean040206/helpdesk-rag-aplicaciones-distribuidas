<?php

namespace App\Console\Commands;

use App\Services\Rag\Evaluacion\ValidadorExperimentoRagService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Throwable;

class ValidarExperimentoRag extends Command
{
    protected $signature = 'rag:validar
        {archivo? : Ruta a resultados.json o al directorio que lo contiene (por defecto, la ejecución más reciente)}
        {--guardar : Guarda el reporte de validación como validacion.json junto a resultados.json}
        {--estricto : Exige que metricas.json exista y coincida con el recálculo}';

    protected $description = 'Valida conteos, denominadores, integridad, CSV y métricas de un experimento RAG';

    public function handle(ValidadorExperimentoRagService $validador): int
    {
        try {
            $archivo = $this->resolverArchivo();
            $resultado = $validador->validar($archivo, (bool) $this->option('estricto'));
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info('Validación del experimento RAG — run: '.($resultado['run_id'] ?? 'n/d'));
        $this->line(sprintf(
            'Esperadas: %d | Observadas: %d | Exitosas: %d | Con error: %d',
            $resultado['conteos']['esperadas'],
            $resultado['conteos']['observadas'],
            $resultado['conteos']['exitosas'],
            $resultado['conteos']['con_error'],
        ));

        $this->newLine();
        $this->line('Verificaciones');
        $this->table(
            ['Verificación', 'Estado', 'Detalle'],
            array_map(fn (array $verificacion): array => [
                $verificacion['nombre'],
                strtoupper($verificacion['estado']),
                $verificacion['detalle'],
            ], $resultado['verificaciones'])
        );

        if ($resultado['metricas'] !== []) {
            $this->newLine();
            $this->line('Métricas recalculadas (denominador = total de filas por método)');
            $filas = [];

            foreach ($resultado['metricas'] as $metodo => $m) {
                $filas[] = [
                    $metodo,
                    $m['total'],
                    $m['exitosas'],
                    $m['errores'],
                    $this->pct($m['tasa_exito']),
                    $this->pct($m['accuracy_servicio']),
                    $this->pct($m['accuracy_categoria']),
                    $this->pct($m['accuracy_prioridad']),
                    $this->pct($m['macro_f1_categoria']),
                    $this->decimal($m['precision_at_5']),
                    $this->decimal($m['recall_at_5']),
                    $this->decimal($m['mrr']),
                ];
            }

            $this->table(
                ['Método', 'Total', 'Exitosas', 'Errores', 'Éxito', 'Acc. servicio', 'Acc. categoría', 'Acc. prioridad', 'Macro F1', 'P@5', 'R@5', 'MRR'],
                $filas
            );
        }

        if ($this->option('guardar')) {
            $rutaReporte = dirname($archivo).DIRECTORY_SEPARATOR.'validacion.json';

            try {
                File::put(
                    $rutaReporte,
                    json_encode($resultado, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)
                );
                $this->line('Reporte de validación: '.$rutaReporte);
            } catch (Throwable $exception) {
                $this->error('No se pudo guardar validacion.json: '.$exception->getMessage());

                return self::FAILURE;
            }
        }

        foreach ($resultado['advertencias'] as $advertencia) {
            $this->warn('Advertencia: '.$advertencia);
        }

        if ($resultado['errores'] !== []) {
            $this->newLine();
            $this->error('Se encontraron '.count($resultado['errores']).' error(es) de validación:');

            foreach ($resultado['errores'] as $error) {
                $this->line(' - '.$error);
            }

            return self::FAILURE;
        }

        $this->newLine();
        $this->info('Validación superada: conteos, integridad, CSV y métricas son coherentes.');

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

    private function pct(?float $valor): string
    {
        return $valor === null ? '—' : number_format($valor * 100, 1).'%';
    }

    private function decimal(?float $valor): string
    {
        return $valor === null ? '—' : number_format($valor, 3);
    }
}
