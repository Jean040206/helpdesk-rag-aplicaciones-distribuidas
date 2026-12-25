<?php

namespace App\Services\Rag\Evaluacion;

use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use RuntimeException;

/**
 * Prepara el cuadernillo ciego y consolida la rúbrica humana (F2.6) del
 * experimento RAG: relevancia, fidelidad y utilidad en escala 1–5.
 */
class EvaluacionHumanaRagService
{
    public const DIMENSIONES = ['relevancia', 'fidelidad', 'utilidad'];

    public const COLUMNAS_CUADERNILLO = [
        'item_id',
        'asunto',
        'descripcion',
        'clasificacion_sugerida',
        'posible_causa',
        'solucion_recomendada',
        'referencia_puntos_clave',
        'evaluador',
        'relevancia_1_5',
        'fidelidad_1_5',
        'utilidad_1_5',
        'observaciones',
    ];

    public const COLUMNAS_MAPA = [
        'item_id',
        'run_id',
        'caso_id',
        'metodo',
        'repeticion',
        'id_evaluacion_rag',
        'modelo_utilizado',
    ];

    public function __construct(private readonly DatasetEvaluacionRag $dataset) {}

    /**
     * @param  array<string, mixed>  $manifest
     * @return array{directorio: string, cuadernillo: string, mapa: string, items: int, omitidas: int, run_id: string}
     */
    public function exportar(array $manifest, string $directorio, ?string $runId = null): array
    {
        $resultados = $manifest['resultados'] ?? null;

        if (! is_array($resultados)) {
            throw new InvalidArgumentException('El manifiesto no contiene la lista «resultados».');
        }

        $runId = $runId ?: (string) ($manifest['run_id'] ?? 'sin-run');
        $casos = [];

        foreach ($this->dataset->casos() as $caso) {
            $casos[$caso['id']] = $caso;
        }

        $items = [];
        $omitidas = 0;

        foreach ($resultados as $fila) {
            if (! is_array($fila) || ($fila['estado'] ?? null) !== 'exitosa') {
                $omitidas++;

                continue;
            }

            $casoId = (string) ($fila['caso_id'] ?? '');

            if (! isset($casos[$casoId])) {
                throw new InvalidArgumentException("El resultado referencia un caso desconocido: {$casoId}");
            }

            $caso = $casos[$casoId];
            $metodo = (string) ($fila['metodo'] ?? '');
            $repeticion = (int) ($fila['repeticion'] ?? 1);
            $clasificacion = trim(implode(' | ', array_filter([
                filled($fila['servicio_sugerido'] ?? null) ? 'Servicio: '.$fila['servicio_sugerido'] : null,
                filled($fila['categoria_sugerida'] ?? null) ? 'Categoría: '.$fila['categoria_sugerida'] : null,
                filled($fila['prioridad_sugerida'] ?? null) ? 'Prioridad: '.$fila['prioridad_sugerida'] : null,
            ])));

            $items[] = [
                'orden' => hash('sha256', $runId.'|'.$casoId.'|'.$metodo.'|'.$repeticion),
                'run_id' => $runId,
                'caso_id' => $casoId,
                'metodo' => $metodo,
                'repeticion' => $repeticion,
                'id_evaluacion_rag' => $fila['id_evaluacion_rag'] ?? null,
                'modelo_utilizado' => $fila['modelo_utilizado'] ?? null,
                'asunto' => $caso['asunto'],
                'descripcion' => $caso['descripcion'],
                'clasificacion_sugerida' => $clasificacion,
                'posible_causa' => (string) ($fila['posible_causa'] ?? ''),
                'solucion_recomendada' => (string) ($fila['solucion_recomendada'] ?? ''),
                'referencia_puntos_clave' => implode('; ', $caso['puntos_clave']),
            ];
        }

        if ($items === []) {
            throw new RuntimeException('No hay resultados exitosos para exportar al cuadernillo de evaluación humana.');
        }

        usort($items, fn (array $a, array $b): int => strcmp($a['orden'], $b['orden']));

        File::ensureDirectoryExists($directorio);
        $rutaCuadernillo = rtrim($directorio, '/\\').DIRECTORY_SEPARATOR.'cuadernillo_evaluacion.csv';
        $rutaMapa = rtrim($directorio, '/\\').DIRECTORY_SEPARATOR.'mapa_metodos.csv';
        $rutaLeeme = rtrim($directorio, '/\\').DIRECTORY_SEPARATOR.'LEEME.txt';

        $salida = fopen($rutaCuadernillo, 'wb');
        $mapa = fopen($rutaMapa, 'wb');

        if ($salida === false || $mapa === false) {
            throw new RuntimeException("No se pudieron crear los archivos de evaluación en {$directorio}");
        }

        try {
            fputcsv($salida, self::COLUMNAS_CUADERNILLO, ',', '"', '\\');
            fputcsv($mapa, self::COLUMNAS_MAPA, ',', '"', '\\');

            foreach ($items as $indice => $item) {
                $itemId = 'EV-'.str_pad((string) ($indice + 1), 3, '0', STR_PAD_LEFT);

                fputcsv($salida, [
                    $itemId,
                    $item['asunto'],
                    $item['descripcion'],
                    $item['clasificacion_sugerida'],
                    $item['posible_causa'],
                    $item['solucion_recomendada'],
                    $item['referencia_puntos_clave'],
                    '',
                    '',
                    '',
                    '',
                    '',
                ], ',', '"', '\\');

                fputcsv($mapa, [
                    $itemId,
                    $item['run_id'],
                    $item['caso_id'],
                    $item['metodo'],
                    $item['repeticion'],
                    $item['id_evaluacion_rag'] ?? '',
                    $item['modelo_utilizado'] ?? '',
                ], ',', '"', '\\');
            }
        } finally {
            fclose($salida);
            fclose($mapa);
        }

        File::put($rutaLeeme, implode("\n", [
            'Cuadernillo de evaluación humana — HelpDesk RAG U3',
            '====================================================',
            '',
            '1. El evaluador NO debe abrir «mapa_metodos.csv»: contiene el método real de cada ítem.',
            '2. Abra «cuadernillo_evaluacion.csv» con Excel/LibreOffice (UTF-8) y complete por fila:',
            '   evaluador, relevancia_1_5, fidelidad_1_5, utilidad_1_5 y observaciones.',
            '3. Escala 1–5 (ver docs/evaluacion/rubrica_evaluacion_humana.md):',
            '   1 = muy deficiente, 2 = deficiente, 3 = aceptable, 4 = bueno, 5 = excelente.',
            '4. Cada evaluador agrega una fila por ítem con su nombre o código (misma item_id).',
            '5. Guarde el CSV y ejecute:',
            '   php artisan rag:evaluacion-humana consolidar --hoja=<cuadernillo.csv> --mapa=mapa_metodos.csv',
            '',
            'La consolidación calcula promedios por método, distribución de puntajes y acuerdo entre evaluadores.',
        ])."\n");

        return [
            'directorio' => $directorio,
            'cuadernillo' => $rutaCuadernillo,
            'mapa' => $rutaMapa,
            'items' => count($items),
            'omitidas' => $omitidas,
            'run_id' => $runId,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function consolidar(string $rutaHoja, string $rutaMapa): array
    {
        $mapa = $this->leerMapa($rutaMapa);
        $filas = $this->leerCuadernillo($rutaHoja, $mapa);

        if ($filas === []) {
            throw new RuntimeException('No hay filas calificadas en la hoja de evaluación.');
        }

        $porItem = [];
        $porMetodo = [];
        $evaluadores = [];

        foreach ($filas as $fila) {
            $evaluadores[$fila['evaluador']] = true;
            $meta = $mapa[$fila['item_id']];
            $metodo = $meta['metodo'];

            $porItem[$fila['item_id']]['meta'] = $meta;
            $porItem[$fila['item_id']]['evaluaciones'][] = $fila;

            $porMetodo[$metodo] ??= [
                'items' => [],
                'evaluaciones' => 0,
                'sumas' => array_fill_keys(self::DIMENSIONES, 0.0),
                'distribuciones' => array_fill_keys(self::DIMENSIONES, [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0]),
            ];
            $porMetodo[$metodo]['items'][$fila['item_id']] = true;
            $porMetodo[$metodo]['evaluaciones']++;

            foreach (self::DIMENSIONES as $dimension) {
                $porMetodo[$metodo]['sumas'][$dimension] += $fila[$dimension];
                $porMetodo[$metodo]['distribuciones'][$dimension][$fila[$dimension]]++;
            }
        }

        $resumen = [];
        $detalle = [];

        foreach ($porItem as $itemId => $item) {
            $meta = $item['meta'];
            $evaluaciones = $item['evaluaciones'];
            $promedios = [];

            foreach (self::DIMENSIONES as $dimension) {
                $promedios[$dimension] = $this->redondear(array_sum(array_column($evaluaciones, $dimension)) / count($evaluaciones));
            }

            $detalle[] = [
                'item_id' => $itemId,
                'caso_id' => $meta['caso_id'],
                'metodo' => $meta['metodo'],
                'repeticion' => (int) $meta['repeticion'],
                'evaluadores' => count($evaluaciones),
                'promedios' => $promedios,
                'indice_calidad' => $this->redondear(array_sum($promedios) / count(self::DIMENSIONES)),
            ];
        }

        usort($detalle, fn (array $a, array $b): int => strcmp($a['item_id'], $b['item_id']));

        foreach ($porMetodo as $metodo => $datos) {
            $n = $datos['evaluaciones'];
            $promedios = [];

            foreach (self::DIMENSIONES as $dimension) {
                $promedios[$dimension] = $n > 0 ? $this->redondear($datos['sumas'][$dimension] / $n) : 0.0;
            }

            $resumen[$metodo] = [
                'items_evaluados' => count($datos['items']),
                'evaluaciones' => $n,
                'promedio_relevancia' => $promedios['relevancia'],
                'promedio_fidelidad' => $promedios['fidelidad'],
                'promedio_utilidad' => $promedios['utilidad'],
                'indice_calidad_promedio' => $this->redondear(array_sum($promedios) / count(self::DIMENSIONES)),
                'distribucion' => $datos['distribuciones'],
            ];
        }

        return [
            'generado_en' => now()->toIso8601String(),
            'hoja' => $rutaHoja,
            'mapa' => $rutaMapa,
            'run_id' => reset($mapa)['run_id'] ?? null,
            'evaluadores' => array_keys($evaluadores),
            'total_items' => count($porItem),
            'total_evaluaciones' => count($filas),
            'escala' => ['min' => 1, 'max' => 5],
            'dimensiones' => self::DIMENSIONES,
            'acuerdo_entre_evaluadores' => $this->acuerdo($porItem),
            'por_metodo' => $resumen,
            'items' => $detalle,
        ];
    }

    /**
     * @param  array<string, array{meta: array<string, mixed>, evaluaciones: list<array<string, mixed>>}>  $porItem
     * @return array<string, mixed>
     */
    private function acuerdo(array $porItem): array
    {
        $pares = 0;
        $itemsConAcuerdo = 0;
        $acumulado = [];

        foreach (self::DIMENSIONES as $dimension) {
            $acumulado[$dimension] = ['coincidencias' => 0, 'comparaciones' => 0, 'diferencia_total' => 0];
        }

        foreach ($porItem as $item) {
            $evaluaciones = $item['evaluaciones'];
            $total = count($evaluaciones);

            if ($total < 2) {
                continue;
            }

            $itemsConAcuerdo++;

            for ($i = 0; $i < $total - 1; $i++) {
                for ($j = $i + 1; $j < $total; $j++) {
                    $pares++;

                    foreach (self::DIMENSIONES as $dimension) {
                        $a = $evaluaciones[$i][$dimension];
                        $b = $evaluaciones[$j][$dimension];
                        $acumulado[$dimension]['comparaciones']++;
                        $acumulado[$dimension]['diferencia_total'] += abs($a - $b);
                        $acumulado[$dimension]['coincidencias'] += $a === $b ? 1 : 0;
                    }
                }
            }
        }

        $dimensiones = [];

        foreach ($acumulado as $dimension => $valores) {
            $comparaciones = $valores['comparaciones'];
            $dimensiones[$dimension] = [
                'acuerdo_exacto' => $comparaciones > 0 ? $this->redondear($valores['coincidencias'] / $comparaciones) : null,
                'diferencia_media_absoluta' => $comparaciones > 0 ? $this->redondear($valores['diferencia_total'] / $comparaciones) : null,
            ];
        }

        return [
            'items_con_al_menos_dos_evaluadores' => $itemsConAcuerdo,
            'pares_comparados' => $pares,
            'por_dimension' => $dimensiones,
            'nota' => 'Acuerdo exacto y diferencia media absoluta entre pares de evaluadores sobre los mismos ítems; no es un coeficiente kappa.',
        ];
    }

    /**
     * @return array<string, array<string, string>>
     */
    private function leerMapa(string $rutaMapa): array
    {
        if (! is_file($rutaMapa)) {
            throw new RuntimeException("No existe el mapa de métodos: {$rutaMapa}");
        }

        $handle = fopen($rutaMapa, 'rb');

        if ($handle === false) {
            throw new RuntimeException("No se pudo abrir el mapa de métodos: {$rutaMapa}");
        }

        $mapa = [];

        try {
            $encabezado = $this->limpiarFila(fgetcsv($handle, 0, ',', '"', '\\'));

            foreach (self::COLUMNAS_MAPA as $columna) {
                if (! in_array($columna, $encabezado, true)) {
                    throw new RuntimeException("El mapa de métodos no contiene la columna «{$columna}».");
                }
            }

            while (($fila = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {
                $fila = $this->limpiarFila($fila);

                if (count(array_filter($fila, fn ($v): bool => $v !== '')) === 0) {
                    continue;
                }

                $registro = array_combine($encabezado, array_pad($fila, count($encabezado), ''));
                $mapa[$registro['item_id']] = $registro;
            }
        } finally {
            fclose($handle);
        }

        if ($mapa === []) {
            throw new RuntimeException('El mapa de métodos está vacío.');
        }

        return $mapa;
    }

    /**
     * @param  array<string, array<string, string>>  $mapa
     * @return list<array<string, mixed>>
     */
    private function leerCuadernillo(string $rutaHoja, array $mapa): array
    {
        if (! is_file($rutaHoja)) {
            throw new RuntimeException("No existe la hoja de evaluación: {$rutaHoja}");
        }

        $handle = fopen($rutaHoja, 'rb');

        if ($handle === false) {
            throw new RuntimeException("No se pudo abrir la hoja de evaluación: {$rutaHoja}");
        }

        $filas = [];
        $vistos = [];

        try {
            $encabezado = $this->limpiarFila(fgetcsv($handle, 0, ',', '"', '\\'));

            foreach (self::COLUMNAS_CUADERNILLO as $columna) {
                if (! in_array($columna, $encabezado, true)) {
                    throw new RuntimeException("La hoja de evaluación no contiene la columna «{$columna}».");
                }
            }

            $numero = 1;

            while (($fila = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {
                $numero++;
                $fila = $this->limpiarFila($fila);

                if (count(array_filter($fila, fn ($v): bool => $v !== '')) === 0) {
                    continue;
                }

                $registro = array_combine($encabezado, array_pad($fila, count($encabezado), ''));
                $itemId = trim((string) $registro['item_id']);
                $puntajes = [];

                foreach (self::DIMENSIONES as $dimension) {
                    $puntajes[$dimension] = trim((string) ($registro[$dimension.'_1_5'] ?? ''));
                }

                if ($puntajes === array_filter($puntajes, fn (string $v): bool => $v === '')) {
                    continue;
                }

                if (! isset($mapa[$itemId])) {
                    throw new RuntimeException("La fila {$numero} referencia un ítem inexistente en el mapa: «{$itemId}».");
                }

                $evaluador = trim((string) ($registro['evaluador'] ?? ''));

                if ($evaluador === '') {
                    throw new RuntimeException("La fila {$numero} ({$itemId}) tiene puntajes pero no indica «evaluador».");
                }

                $clave = $itemId.'|'.mb_strtolower($evaluador);

                if (isset($vistos[$clave])) {
                    throw new RuntimeException("El evaluador «{$evaluador}» calificó dos veces el ítem {$itemId}.");
                }

                $vistos[$clave] = true;

                foreach (self::DIMENSIONES as $dimension) {
                    $valor = $puntajes[$dimension];

                    if (! preg_match('/^[1-5]$/', $valor)) {
                        throw new RuntimeException(
                            "La fila {$numero} ({$itemId}) tiene un valor inválido en «{$dimension}_1_5»: «{$valor}». Use enteros de 1 a 5."
                        );
                    }

                    $puntajes[$dimension] = (int) $valor;
                }

                $filas[] = [
                    'item_id' => $itemId,
                    'evaluador' => $evaluador,
                    'relevancia' => $puntajes['relevancia'],
                    'fidelidad' => $puntajes['fidelidad'],
                    'utilidad' => $puntajes['utilidad'],
                    'observaciones' => trim((string) ($registro['observaciones'] ?? '')),
                ];
            }
        } finally {
            fclose($handle);
        }

        return $filas;
    }

    /**
     * @param  list<string|null>  $fila
     * @return list<string>
     */
    private function limpiarFila(array|false $fila): array
    {
        if ($fila === false) {
            return [];
        }

        return array_map(function (?string $valor): string {
            $valor = (string) $valor;
            $valor = preg_replace('/^\xEF\xBB\xBF/', '', $valor) ?? $valor;

            return trim($valor);
        }, $fila);
    }

    private function redondear(float|int $valor): float
    {
        return round((float) $valor, 4);
    }
}
