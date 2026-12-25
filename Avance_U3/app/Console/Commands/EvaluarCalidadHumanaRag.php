<?php

namespace App\Console\Commands;

use App\Services\Rag\Evaluacion\EvaluacionHumanaRagService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use JsonException;
use RuntimeException;
use Throwable;

class EvaluarCalidadHumanaRag extends Command
{
    protected $signature = 'rag:evaluacion-humana
        {accion : exportar (genera el cuadernillo ciego) o consolidar (calcula resultados de la hoja calificada)}
        {--resultados= : Ruta a resultados.json (para exportar; por defecto, la ejecución más reciente)}
        {--directorio= : Directorio de salida del cuadernillo (por defecto storage/app/private/evaluacion_humana/{run_id})}
        {--hoja= : Ruta del cuadernillo_evaluacion.csv calificado (para consolidar)}
        {--mapa= : Ruta de mapa_metodos.csv (por defecto, junto a la hoja)}
        {--salida= : Ruta del JSON consolidado (por defecto, junto a la hoja)}';

    protected $description = 'Genera el cuadernillo ciego y consolida la evaluación humana de calidad (relevancia, fidelidad y utilidad)';

    public function handle(EvaluacionHumanaRagService $servicio): int
    {
        $accion = mb_strtolower(trim((string) $this->argument('accion')));

        try {
            return match ($accion) {
                'exportar' => $this->exportar($servicio),
                'consolidar' => $this->consolidar($servicio),
                default => $this->accionInvalida($accion),
            };
        } catch (JsonException $exception) {
            $this->error('JSON inválido: '.$exception->getMessage());

            return self::FAILURE;
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }

    private function exportar(EvaluacionHumanaRagService $servicio): int
    {
        $archivo = $this->resolverResultados();
        $manifest = json_decode(File::get($archivo), true, 512, JSON_THROW_ON_ERROR);

        if (! is_array($manifest)) {
            throw new RuntimeException('El archivo de resultados no contiene un objeto JSON válido.');
        }

        $runId = (string) ($manifest['run_id'] ?? 'sin-run');
        $directorio = $this->option('directorio');

        if (! is_string($directorio) || trim($directorio) === '') {
            $segmento = preg_replace('/[^A-Za-z0-9._-]/', '_', $runId) ?: 'sin-run';
            $directorio = storage_path('app/private/evaluacion_humana/'.$segmento);
        } else {
            $directorio = trim($directorio);
        }

        $resultado = $servicio->exportar($manifest, $directorio, $runId);

        $this->info('Cuadernillo ciego generado para la ejecución '.$resultado['run_id'].'.');
        $this->table(['Indicador', 'Valor'], [
            ['Ítems exportados', $resultado['items']],
            ['Resultados no exitosos omitidos', $resultado['omitidas']],
            ['Cuadernillo', $resultado['cuadernillo']],
            ['Mapa de métodos (confidencial)', $resultado['mapa']],
        ]);
        $this->line('No comparta «mapa_metodos.csv» con los evaluadores. Rúbrica: docs/evaluacion/rubrica_evaluacion_humana.md');

        return self::SUCCESS;
    }

    private function consolidar(EvaluacionHumanaRagService $servicio): int
    {
        $hoja = trim((string) $this->option('hoja'));

        if ($hoja === '') {
            throw new RuntimeException('Indique la hoja calificada con --hoja=<ruta del cuadernillo_evaluacion.csv>.');
        }

        $mapa = trim((string) $this->option('mapa'));

        if ($mapa === '') {
            $mapa = dirname($hoja).DIRECTORY_SEPARATOR.'mapa_metodos.csv';
        }

        $resultado = $servicio->consolidar($hoja, $mapa);
        $salida = trim((string) $this->option('salida'));

        if ($salida === '') {
            $salida = dirname($hoja).DIRECTORY_SEPARATOR.'evaluacion_humana.json';
        }

        File::ensureDirectoryExists(dirname($salida));
        File::put(
            $salida,
            json_encode($resultado, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)
        );

        $this->info('Evaluación humana consolidada — run: '.($resultado['run_id'] ?? 'n/d'));
        $this->line('Evaluadores: '.implode(', ', $resultado['evaluadores'])
            .' | ítems: '.$resultado['total_items']
            .' | evaluaciones: '.$resultado['total_evaluaciones']);

        $filas = [];

        foreach ($resultado['por_metodo'] as $metodo => $valores) {
            $filas[] = [
                $metodo,
                $valores['items_evaluados'],
                $valores['evaluaciones'],
                number_format($valores['promedio_relevancia'], 2),
                number_format($valores['promedio_fidelidad'], 2),
                number_format($valores['promedio_utilidad'], 2),
                number_format($valores['indice_calidad_promedio'], 2),
            ];
        }

        $this->newLine();
        $this->table(
            ['Método', 'Ítems', 'Evaluaciones', 'Relevancia', 'Fidelidad', 'Utilidad', 'Índice calidad'],
            $filas
        );
        $this->line('Escala 1–5. Acuerdo entre evaluadores: '
            .$resultado['acuerdo_entre_evaluadores']['pares_comparados'].' pares comparados.');
        $this->info('Resultado guardado en: '.$salida);

        return self::SUCCESS;
    }

    private function accionInvalida(string $accion): int
    {
        $this->error("Acción no válida: «{$accion}». Use «exportar» o «consolidar».");

        return self::FAILURE;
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
