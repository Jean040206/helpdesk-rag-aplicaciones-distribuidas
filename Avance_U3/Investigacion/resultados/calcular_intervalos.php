<?php

/**
 * Calcula intervalos de confianza al 95 % y comparaciones pareadas por caso
 * a partir de resultados.json de una corrida del experimento RAG.
 *
 * Uso:
 *   php 06_Investigacion/resultados/calcular_intervalos.php <resultados.json> [<metricas.json>]
 *
 * Genera en el mismo directorio: intervalos.json y tabla_intervalos.md.
 */

declare(strict_types=1);

$autoload = dirname(__DIR__, 2).'/vendor/autoload.php';

if (! is_file($autoload)) {
    fwrite(STDERR, "No se encontró vendor/autoload.php\n");
    exit(1);
}

require $autoload;

use App\Services\Rag\Evaluacion\DatasetEvaluacionRag;

$rutaResultados = $argv[1] ?? null;

if ($rutaResultados === null || ! is_file($rutaResultados)) {
    fwrite(STDERR, "Debe indicar la ruta de resultados.json (archivo existente).\n");
    exit(1);
}

$directorio = dirname($rutaResultados);
$rutaMetricas = $argv[2] ?? $directorio.'/metricas.json';
$manifest = json_decode((string) file_get_contents($rutaResultados), true, 512, JSON_THROW_ON_ERROR);
$metricas = is_file($rutaMetricas)
    ? json_decode((string) file_get_contents($rutaMetricas), true, 512, JSON_THROW_ON_ERROR)
    : null;

$filas = $manifest['resultados'] ?? [];

if (! is_array($filas) || $filas === []) {
    fwrite(STDERR, "resultados.json no contiene filas.\n");
    exit(1);
}

const Z95 = 1.959963984540054;
const BOOTSTRAP_REPETICIONES = 10000;
const BOOTSTRAP_SEMILLA = 20261221;

function normalizar(mixed $valor): ?string
{
    if (! is_string($valor)) {
        return null;
    }

    $texto = preg_replace('/\s+/u', ' ', trim($valor)) ?? trim($valor);

    return $texto === '' ? null : mb_strtolower($texto);
}

function wilson(int $aciertos, int $total): array
{
    if ($total <= 0) {
        return ['estimacion' => 0.0, 'ic95_inferior' => 0.0, 'ic95_superior' => 0.0];
    }

    $p = $aciertos / $total;
    $z2 = Z95 * Z95;
    $denominador = 1 + $z2 / $total;
    $centro = ($p + $z2 / (2 * $total)) / $denominador;
    $margen = Z95 * sqrt(($p * (1 - $p) + $z2 / (4 * $total)) / $total) / $denominador;

    return [
        'estimacion' => round($p, 4),
        'ic95_inferior' => round(max(0.0, $centro - $margen), 4),
        'ic95_superior' => round(min(1.0, $centro + $margen), 4),
    ];
}

/**
 * @param  list<float>  $valores
 */
function media(array $valores): float
{
    return $valores === [] ? 0.0 : array_sum($valores) / count($valores);
}

/**
 * Bootstrap percentil para la media (o diferencia de medias pareadas).
 *
 * @param  list<float>  $valoresA
 * @param  list<float>|null  $valoresB  si se indica, se muestrea la diferencia A - B
 * @return array{estimacion: float, ic95_inferior: float, ic95_superior: float}
 */
function bootstrapMedia(array $valoresA, ?array $valoresB = null): array
{
    $n = count($valoresA);

    if ($n === 0 || ($valoresB !== null && count($valoresB) !== $n)) {
        return ['estimacion' => 0.0, 'ic95_inferior' => 0.0, 'ic95_superior' => 0.0];
    }

    $estimacion = $valoresB === null
        ? media($valoresA)
        : media($valoresA) - media($valoresB);

    mt_srand(BOOTSTRAP_SEMILLA);
    $muestras = [];

    for ($r = 0; $r < BOOTSTRAP_REPETICIONES; $r++) {
        $sumaA = 0.0;
        $sumaB = 0.0;

        for ($i = 0; $i < $n; $i++) {
            $indice = mt_rand(0, $n - 1);
            $sumaA += $valoresA[$indice];

            if ($valoresB !== null) {
                $sumaB += $valoresB[$indice];
            }
        }

        $muestras[] = $valoresB === null
            ? $sumaA / $n
            : ($sumaA - $sumaB) / $n;
    }

    sort($muestras, SORT_NUMERIC);
    $inferior = $muestras[(int) floor(0.025 * (BOOTSTRAP_REPETICIONES - 1))];
    $superior = $muestras[(int) ceil(0.975 * (BOOTSTRAP_REPETICIONES - 1))];

    return [
        'estimacion' => round($estimacion, 4),
        'ic95_inferior' => round($inferior, 4),
        'ic95_superior' => round($superior, 4),
    ];
}

/**
 * Calcula los indicadores por fila/caso para un método.
 *
 * @return array<string, array<string, float|int|bool|null>>
 */
function indicadoresPorCaso(array $filas): array
{
    $porCaso = [];

    foreach ($filas as $fila) {
        $caso = (string) ($fila['caso_id'] ?? '');
        $exitosa = ($fila['estado'] ?? null) === 'exitosa';
        $metodo = (string) ($fila['metodo'] ?? '');

        $servicioEsperado = (string) ($fila['servicio_esperado'] ?? '');
        $nombreServicio = DatasetEvaluacionRag::SERVICIOS[$servicioEsperado] ?? $servicioEsperado;
        $categoriaEsperada = (string) ($fila['categoria_esperada'] ?? '');
        $prioridadEsperada = (string) ($fila['prioridad_esperada'] ?? '');

        $okServicio = $exitosa && normalizar($fila['servicio_sugerido'] ?? null) === normalizar($nombreServicio);
        $okCategoria = $exitosa && normalizar($fila['categoria_sugerida'] ?? null) === normalizar($categoriaEsperada);
        $okPrioridad = $exitosa && normalizar($fila['prioridad_sugerida'] ?? null) === normalizar($prioridadEsperada);

        $aplicaRecuperacion = in_array($metodo, ['Asistente_RAG', 'Recuperacion_KB'], true);
        $fuentes = array_values(array_filter((array) ($fila['fuentes'] ?? []), 'is_string'));
        $relevantes = array_values(array_filter((array) ($fila['articulos_relevantes'] ?? []), 'is_string'));
        $top = array_slice($fuentes, 0, 5);
        $aciertos = array_values(array_intersect($top, $relevantes));

        $p5 = null;
        $r5 = null;
        $mrr = null;
        $hit1 = null;
        $hit5 = null;

        if ($aplicaRecuperacion) {
            $p5 = count($aciertos) / 5;
            $r5 = count($relevantes) > 0 ? count($aciertos) / count($relevantes) : 0.0;
            $mrr = 0.0;
            $hit1 = 0.0;
            $hit5 = 0.0;

            foreach ($top as $indice => $codigo) {
                if (in_array($codigo, $relevantes, true)) {
                    $rango = $indice + 1;
                    $mrr = 1 / $rango;
                    $hit5 = 1.0;
                    $hit1 = $rango === 1 ? 1.0 : 0.0;

                    break;
                }
            }
        }

        $porCaso[$caso] = [
            'metodo' => $metodo,
            'exitosa' => $exitosa ? 1 : 0,
            'acierto_servicio' => $okServicio ? 1 : 0,
            'acierto_categoria' => $okCategoria ? 1 : 0,
            'acierto_prioridad' => $okPrioridad ? 1 : 0,
            'aplica_recuperacion' => $aplicaRecuperacion,
            'precision_at_5' => $p5,
            'recall_at_5' => $r5,
            'mrr' => $mrr,
            'hit_at_1' => $hit1,
            'hit_at_5' => $hit5,
            'latencia_ms' => (float) ($fila['tiempo_procesamiento_ms'] ?? 0),
        ];
    }

    return $porCaso;
}

$porMetodoFilas = [];

foreach ($filas as $fila) {
    if (! is_array($fila) || ! is_string($fila['metodo'] ?? null)) {
        fwrite(STDERR, "Cada fila debe incluir metodo.\n");
        exit(1);
    }

    $porMetodoFilas[$fila['metodo']][] = $fila;
}

$resumen = [];

foreach ($porMetodoFilas as $metodo => $filasMetodo) {
    $casos = indicadoresPorCaso($filasMetodo);
    $total = count($casos);

    $conteos = [
        'exitosa' => 0,
        'acierto_servicio' => 0,
        'acierto_categoria' => 0,
        'acierto_prioridad' => 0,
        'hit_at_1' => 0,
        'hit_at_5' => 0,
    ];

    $medias = [
        'precision_at_5' => [],
        'recall_at_5' => [],
        'mrr' => [],
        'latencia_ms' => [],
    ];

    $aplicaRecuperacion = false;

    foreach ($casos as $caso) {
        foreach ($conteos as $clave => $valor) {
            $conteos[$clave] += (int) $caso[$clave];
        }

        foreach ($medias as $clave => $valores) {
            if ($caso[$clave] !== null) {
                $medias[$clave][] = (float) $caso[$clave];
            }
        }

        if ($caso['aplica_recuperacion']) {
            $aplicaRecuperacion = true;
        }
    }

    $metricasMetodo = [
        'n' => $total,
        'tasa_exito' => wilson($conteos['exitosa'], $total),
        'accuracy_servicio' => wilson($conteos['acierto_servicio'], $total),
        'accuracy_categoria' => wilson($conteos['acierto_categoria'], $total),
        'accuracy_prioridad' => wilson($conteos['acierto_prioridad'], $total),
    ];

    if ($aplicaRecuperacion) {
        $metricasMetodo['precision_at_5_media_bootstrap'] = bootstrapMedia($medias['precision_at_5']);
        $metricasMetodo['recall_at_5_media_bootstrap'] = bootstrapMedia($medias['recall_at_5']);
        $metricasMetodo['mrr_media_bootstrap'] = bootstrapMedia($medias['mrr']);
        $metricasMetodo['hit_at_1'] = wilson($conteos['hit_at_1'], $total);
        $metricasMetodo['hit_at_5'] = wilson($conteos['hit_at_5'], $total);
    }

    $latencia = $medias['latencia_ms'];
    sort($latencia, SORT_NUMERIC);
    $nLat = count($latencia);

    $metricasMetodo['latencia_ms'] = [
        'n' => $nLat,
        'media' => round(media($latencia), 2),
        'mediana' => $nLat > 0
            ? round($nLat % 2 === 1
                ? $latencia[intdiv($nLat, 2)]
                : ($latencia[intdiv($nLat, 2) - 1] + $latencia[intdiv($nLat, 2)]) / 2, 2)
            : 0.0,
        'min' => $nLat > 0 ? $latencia[0] : 0.0,
        'max' => $nLat > 0 ? $latencia[$nLat - 1] : 0.0,
    ];

    $resumen[$metodo] = [
        'indicadores_por_caso' => $casos,
        'resumen' => $metricasMetodo,
    ];
}

$comparaciones = [];

$pares = [
    ['Asistente_RAG', 'LLM_Sin_Contexto'],
    ['Asistente_RAG', 'Recuperacion_KB'],
    ['LLM_Sin_Contexto', 'Recuperacion_KB'],
];

foreach ($pares as [$metodoA, $metodoB]) {
    if (! isset($resumen[$metodoA], $resumen[$metodoB])) {
        continue;
    }

    $casosA = $resumen[$metodoA]['indicadores_por_caso'];
    $casosB = $resumen[$metodoB]['indicadores_por_caso'];
    $casosComunes = array_values(array_intersect(array_keys($casosA), array_keys($casosB)));
    sort($casosComunes, SORT_STRING);

    $claves = ['acierto_categoria', 'acierto_servicio', 'acierto_prioridad', 'precision_at_5', 'recall_at_5', 'mrr'];

    foreach ($claves as $clave) {
        $a = [];
        $b = [];

        foreach ($casosComunes as $caso) {
            $valorA = $casosA[$caso][$clave];
            $valorB = $casosB[$caso][$clave];

            if ($valorA === null || $valorB === null) {
                continue 2;
            }

            $a[] = (float) $valorA;
            $b[] = (float) $valorB;
        }

        $comparaciones[] = [
            'metodo_a' => $metodoA,
            'metodo_b' => $metodoB,
            'metrica' => $clave,
            'n_pares' => count($a),
            'diferencia_a_menos_b' => bootstrapMedia($a, $b),
        ];
    }
}

$salida = [
    'run_id' => $manifest['run_id'] ?? null,
    'archivo_fuente' => $rutaResultados,
    'dataset' => $manifest['dataset'] ?? [],
    'configuracion' => $manifest['configuracion'] ?? [],
    'metodo_intervalos' => [
        'proporciones' => 'Intervalo de Wilson al 95 % para proporciones (éxito, accuracy y hit).',
        'medias' => 'Bootstrap percentil al 95 % con '.BOOTSTRAP_REPETICIONES.' remuestras y semilla '.BOOTSTRAP_SEMILLA.' para medias y diferencias pareadas por caso.',
        'metricas_coincidentes' => $metricas !== null ? 'metricas.json presente; los puntos estimados deben coincidir con el resumen de rag:metrics.' : 'metricas.json ausente.',
    ],
    'resumen_por_metodo' => array_map(fn (array $item): array => $item['resumen'], $resumen),
    'comparaciones_pareadas' => $comparaciones,
];

$rutaJson = $directorio.'/intervalos.json';
file_put_contents(
    $rutaJson,
    json_encode($salida, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n"
);

function formatoPorcentaje(array $intervalo): string
{
    return sprintf(
        '%.1f %% (IC95 %.1f–%.1f %%)',
        $intervalo['estimacion'] * 100,
        $intervalo['ic95_inferior'] * 100,
        $intervalo['ic95_superior'] * 100
    );
}

function formatoDecimal(array $intervalo): string
{
    return sprintf(
        '%.3f (IC95 %.3f–%.3f)',
        $intervalo['estimacion'],
        $intervalo['ic95_inferior'],
        $intervalo['ic95_superior']
    );
}

$md = "# Intervalos de confianza — {$salida['run_id']}\n\n";
$md .= 'Fuente: `'.basename($rutaResultados).'`. Proporciones: Wilson 95 %. Medias: bootstrap percentil 95 % ('.BOOTSTRAP_REPETICIONES.' remuestras, semilla '.BOOTSTRAP_SEMILLA.").\n\n";
$md .= "## 1. Resumen por método\n\n";
$md .= "| Método | n | Éxito | Accuracy servicio | Accuracy categoría | Accuracy prioridad | P@5 | R@5 | MRR | Hit@1 | Hit@5 |\n";
$md .= "|---|---:|---|---|---|---|---|---|---|---|---|\n";

foreach ($salida['resumen_por_metodo'] as $metodo => $m) {
    $md .= sprintf(
        "| %s | %d | %s | %s | %s | %s | %s | %s | %s | %s | %s |\n",
        $metodo,
        $m['n'],
        formatoPorcentaje($m['tasa_exito']),
        formatoPorcentaje($m['accuracy_servicio']),
        formatoPorcentaje($m['accuracy_categoria']),
        formatoPorcentaje($m['accuracy_prioridad']),
        isset($m['precision_at_5_media_bootstrap']) ? formatoDecimal($m['precision_at_5_media_bootstrap']) : '—',
        isset($m['recall_at_5_media_bootstrap']) ? formatoDecimal($m['recall_at_5_media_bootstrap']) : '—',
        isset($m['mrr_media_bootstrap']) ? formatoDecimal($m['mrr_media_bootstrap']) : '—',
        isset($m['hit_at_1']) ? formatoPorcentaje($m['hit_at_1']) : '—',
        isset($m['hit_at_5']) ? formatoPorcentaje($m['hit_at_5']) : '—',
    );
}

$md .= "\n## 2. Comparaciones pareadas por caso (diferencia A − B)\n\n";
$md .= "| Comparación | Métrica | Pares | Diferencia | IC95 bootstrap |\n";
$md .= "|---|---|---:|---|---|\n";

foreach ($comparaciones as $c) {
    $d = $c['diferencia_a_menos_b'];
    $md .= sprintf(
        "| %s − %s | %s | %d | %.3f | %.3f a %.3f |\n",
        $c['metodo_a'],
        $c['metodo_b'],
        $c['metrica'],
        $c['n_pares'],
        $d['estimacion'],
        $d['ic95_inferior'],
        $d['ic95_superior']
    );
}

$md .= "\n## 3. Latencias observadas (ms)\n\n";
$md .= "| Método | n | Media | Mediana | Mín | Máx |\n";
$md .= "|---|---:|---:|---:|---:|---:|\n";

foreach ($salida['resumen_por_metodo'] as $metodo => $m) {
    $l = $m['latencia_ms'];
    $md .= sprintf(
        "| %s | %d | %.2f | %.2f | %.2f | %.2f |\n",
        $metodo,
        $l['n'],
        $l['media'],
        $l['mediana'],
        $l['min'],
        $l['max']
    );
}

$md .= "\nNota: en `Recuperacion_KB` la prioridad sugerida es nula por diseño (no hay LLM que la estime); se contabiliza como acierto 0 en `accuracy_prioridad`, según la definición de `rag:metrics`.\n";

$rutaMd = $directorio.'/tabla_intervalos.md';
file_put_contents($rutaMd, $md);

echo "Generado: {$rutaJson}\nGenerado: {$rutaMd}\n";
