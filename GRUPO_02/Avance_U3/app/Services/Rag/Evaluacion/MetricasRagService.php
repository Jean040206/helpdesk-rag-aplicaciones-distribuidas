<?php

namespace App\Services\Rag\Evaluacion;

use App\Services\Rag\KnowledgeRetriever;
use InvalidArgumentException;

/**
 * Calcula las métricas agregadas del experimento a partir de resultados.json.
 */
class MetricasRagService
{
    private const K_RECUPERACION = KnowledgeRetriever::MAX_FUENTES;

    /**
     * @param  array<string, mixed>  $manifest
     * @return array<string, mixed>
     */
    public function calcular(array $manifest, string $archivoFuente = ''): array
    {
        $resultados = $manifest['resultados'] ?? null;

        if (! is_array($resultados)) {
            throw new InvalidArgumentException('El manifiesto no contiene la lista «resultados».');
        }

        $porMetodo = [];

        foreach ($resultados as $fila) {
            if (! is_array($fila) || ! is_string($fila['metodo'] ?? null)) {
                throw new InvalidArgumentException('Cada resultado debe incluir el campo «metodo».');
            }

            $porMetodo[$fila['metodo']][] = $fila;
        }

        $resumenMetodos = [];

        foreach ($porMetodo as $metodo => $filas) {
            $resumenMetodos[$metodo] = $this->metricasDeMetodo($filas);
        }

        return [
            'generado_en' => now()->toIso8601String(),
            'archivo_fuente' => $archivoFuente,
            'run_id' => $manifest['run_id'] ?? null,
            'dataset' => $manifest['dataset'] ?? [],
            'configuracion' => $manifest['configuracion'] ?? [],
            'definiciones' => [
                'k_recuperacion' => self::K_RECUPERACION,
                'accuracy' => 'Proporción de predicciones correctas sobre el total de filas del método; los errores y valores nulos cuentan como incorrectos.',
                'macro_f1' => 'Media aritmética del F1 por clase calculado sobre las clases presentes en la verdad de referencia.',
                'precision_at_k' => 'Intersección entre los primeros k artículos recuperados y los relevantes, dividida entre k.',
                'recall_at_k' => 'Intersección entre los primeros k artículos recuperados y los relevantes, dividida entre el número de relevantes.',
                'mrr' => 'Media de 1/posición del primer artículo relevante recuperado (0 si no aparece).',
                'normalizacion' => 'Las etiquetas se comparan sin distinguir mayúsculas ni espacios repetidos.',
                'errores' => 'Las filas con estado distinto de «exitosa» cuentan como error y como predicción incorrecta.',
            ],
            'resumen' => [
                'total_ejecuciones' => count($resultados),
                'metodos' => array_keys($resumenMetodos),
                'por_metodo' => $resumenMetodos,
            ],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $filas
     * @return array<string, mixed>
     */
    private function metricasDeMetodo(array $filas): array
    {
        $total = count($filas);
        $exitosas = count(array_filter($filas, fn (array $f): bool => ($f['estado'] ?? null) === 'exitosa'));
        $errores = $total - $exitosas;

        $clasificacion = $this->metricasClasificacion($filas);
        $recuperacion = $this->metricasRecuperacion($filas);
        $latencia = $this->metricasLatencia($filas);
        $tokens = $this->metricasTokens($filas);

        $confianzas = array_values(array_filter(
            array_map(fn (array $f): mixed => $f['confianza'] ?? null, $filas),
            fn (mixed $v): bool => is_numeric($v)
        ));

        $modelos = array_values(array_unique(array_filter(
            array_map(fn (array $f): mixed => $f['modelo_utilizado'] ?? null, $filas),
            fn (mixed $v): bool => is_string($v) && $v !== ''
        )));

        return [
            'total' => $total,
            'exitosas' => $exitosas,
            'errores' => $errores,
            'tasa_exito' => $this->redondear($total > 0 ? $exitosas / $total : 0),
            'tasa_error' => $this->redondear($total > 0 ? $errores / $total : 0),
            'clasificacion' => $clasificacion,
            'recuperacion' => $recuperacion,
            'latencia_ms' => $latencia,
            'tokens' => $tokens,
            'confianza_promedio' => $confianzas !== []
                ? $this->redondear(array_sum($confianzas) / count($confianzas), 2)
                : null,
            'modelos' => $modelos,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $filas
     * @return array<string, mixed>
     */
    private function metricasClasificacion(array $filas): array
    {
        $servicioCorrecto = 0;
        $categoriaCorrecta = 0;
        $prioridadCorrecta = 0;

        $etiquetas = [];

        foreach ($filas as $fila) {
            $etiquetas[(string) ($fila['categoria_esperada'] ?? '')] = true;
        }

        $clases = [];

        foreach (array_keys($etiquetas) as $clase) {
            $clases[(string) $clase] = ['tp' => 0, 'fp' => 0, 'fn' => 0];
        }

        $porDificultad = [];

        foreach ($filas as $fila) {
            $esperadoServicio = $this->nombreServicio((string) ($fila['servicio_esperado'] ?? ''));
            $esperadoCategoria = (string) ($fila['categoria_esperada'] ?? '');
            $esperadoPrioridad = (string) ($fila['prioridad_esperada'] ?? '');

            $esperadoServicioNorm = $this->normalizar($esperadoServicio);
            $esperadoCategoriaNorm = $this->normalizar($esperadoCategoria);
            $esperadoPrioridadNorm = $this->normalizar($esperadoPrioridad);

            $predServicio = $this->normalizar($fila['servicio_sugerido'] ?? null);
            $predCategoria = $this->normalizar($fila['categoria_sugerida'] ?? null);
            $predPrioridad = $this->normalizar($fila['prioridad_sugerida'] ?? null);

            $okServicio = $predServicio !== null && $predServicio === $esperadoServicioNorm;
            $okCategoria = $predCategoria !== null && $predCategoria === $esperadoCategoriaNorm;
            $okPrioridad = $predPrioridad !== null && $predPrioridad === $esperadoPrioridadNorm;

            $servicioCorrecto += $okServicio ? 1 : 0;
            $categoriaCorrecta += $okCategoria ? 1 : 0;
            $prioridadCorrecta += $okPrioridad ? 1 : 0;

            $clases[$esperadoCategoria] ??= ['tp' => 0, 'fp' => 0, 'fn' => 0];

            foreach (array_keys($clases) as $clase) {
                $predEsClase = $predCategoria === $this->normalizar($clase);
                $esperadoEsClase = $esperadoCategoriaNorm === $this->normalizar($clase);

                if ($esperadoEsClase && $predEsClase) {
                    $clases[$clase]['tp']++;
                } elseif (! $esperadoEsClase && $predEsClase) {
                    $clases[$clase]['fp']++;
                } elseif ($esperadoEsClase && ! $predEsClase) {
                    $clases[$clase]['fn']++;
                }
            }

            $dificultad = (string) ($fila['dificultad'] ?? 'sin_clasificar');
            $porDificultad[$dificultad] ??= ['total' => 0, 'categoria_correcta' => 0];
            $porDificultad[$dificultad]['total']++;
            $porDificultad[$dificultad]['categoria_correcta'] += $okCategoria ? 1 : 0;
        }

        $f1PorCategoria = [];
        $precisions = [];
        $recalls = [];
        $f1s = [];

        foreach ($clases as $clase => $conteo) {
            $precision = ($conteo['tp'] + $conteo['fp']) > 0
                ? $conteo['tp'] / ($conteo['tp'] + $conteo['fp'])
                : 0.0;
            $recall = ($conteo['tp'] + $conteo['fn']) > 0
                ? $conteo['tp'] / ($conteo['tp'] + $conteo['fn'])
                : 0.0;
            $f1 = ($precision + $recall) > 0
                ? 2 * $precision * $recall / ($precision + $recall)
                : 0.0;

            $precisions[] = $precision;
            $recalls[] = $recall;
            $f1s[] = $f1;

            $f1PorCategoria[$clase] = [
                'tp' => $conteo['tp'],
                'fp' => $conteo['fp'],
                'fn' => $conteo['fn'],
                'precision' => $this->redondear($precision),
                'recall' => $this->redondear($recall),
                'f1' => $this->redondear($f1),
            ];
        }

        $nClases = count($clases);
        $accuracyPorDificultad = [];

        foreach ($porDificultad as $dificultad => $conteo) {
            $accuracyPorDificultad[$dificultad] = [
                'total' => $conteo['total'],
                'accuracy_categoria' => $this->redondear($conteo['categoria_correcta'] / $conteo['total']),
            ];
        }

        return [
            'accuracy_servicio' => $this->redondear($this->proporcion($servicioCorrecto, count($filas))),
            'accuracy_categoria' => $this->redondear($this->proporcion($categoriaCorrecta, count($filas))),
            'accuracy_prioridad' => $this->redondear($this->proporcion($prioridadCorrecta, count($filas))),
            'macro_precision_categoria' => $this->redondear($nClases > 0 ? array_sum($precisions) / $nClases : 0),
            'macro_recall_categoria' => $this->redondear($nClases > 0 ? array_sum($recalls) / $nClases : 0),
            'macro_f1_categoria' => $this->redondear($nClases > 0 ? array_sum($f1s) / $nClases : 0),
            'f1_por_categoria' => $f1PorCategoria,
            'accuracy_por_dificultad' => $accuracyPorDificultad,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $filas
     * @return array<string, mixed>
     */
    private function metricasRecuperacion(array $filas): array
    {
        $metodo = $filas[0]['metodo'] ?? '';
        $aplica = in_array($metodo, ['Asistente_RAG', 'Recuperacion_KB'], true);

        if (! $aplica) {
            return [
                'aplica' => false,
                'k' => self::K_RECUPERACION,
                'precision_at_5' => null,
                'recall_at_5' => null,
                'mrr' => null,
                'hit_at_1' => null,
                'hit_at_5' => null,
            ];
        }

        $precision = 0.0;
        $recall = 0.0;
        $mrr = 0.0;
        $hit1 = 0;
        $hit5 = 0;
        $n = count($filas);

        foreach ($filas as $fila) {
            $fuentes = array_values(array_filter((array) ($fila['fuentes'] ?? []), 'is_string'));
            $relevantes = array_values(array_filter((array) ($fila['articulos_relevantes'] ?? []), 'is_string'));
            $top = array_slice($fuentes, 0, self::K_RECUPERACION);
            $aciertos = array_values(array_intersect($top, $relevantes));

            $precision += count($aciertos) / self::K_RECUPERACION;
            $recall += count($relevantes) > 0 ? count($aciertos) / count($relevantes) : 0.0;

            $rango = null;

            foreach ($top as $indice => $codigo) {
                if (in_array($codigo, $relevantes, true)) {
                    $rango = $indice + 1;

                    break;
                }
            }

            if ($rango !== null) {
                $mrr += 1 / $rango;
                $hit5++;
                $hit1 += $rango === 1 ? 1 : 0;
            }
        }

        return [
            'aplica' => true,
            'k' => self::K_RECUPERACION,
            'precision_at_5' => $this->redondear($this->proporcion($precision, $n)),
            'recall_at_5' => $this->redondear($this->proporcion($recall, $n)),
            'mrr' => $this->redondear($this->proporcion($mrr, $n)),
            'hit_at_1' => $this->redondear($this->proporcion($hit1, $n)),
            'hit_at_5' => $this->redondear($this->proporcion($hit5, $n)),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $filas
     * @return array{media: float, mediana: float, p95: float, min: float, max: float}
     */
    private function metricasLatencia(array $filas): array
    {
        $valores = array_map(fn (array $f): float => (float) ($f['tiempo_procesamiento_ms'] ?? 0), $filas);
        sort($valores, SORT_NUMERIC);

        $n = count($valores);

        if ($n === 0) {
            return ['media' => 0.0, 'mediana' => 0.0, 'p95' => 0.0, 'min' => 0.0, 'max' => 0.0];
        }

        $mitad = intdiv($n, 2);
        $mediana = $n % 2 === 1
            ? $valores[$mitad]
            : ($valores[$mitad - 1] + $valores[$mitad]) / 2;
        $indiceP95 = max(0, (int) ceil(0.95 * $n) - 1);

        return [
            'media' => $this->redondear(array_sum($valores) / $n, 2),
            'mediana' => $this->redondear($mediana, 2),
            'p95' => $this->redondear($valores[$indiceP95], 2),
            'min' => $this->redondear($valores[0], 2),
            'max' => $this->redondear($valores[$n - 1], 2),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $filas
     * @return array{entrada_total: int, salida_total: int, entrada_promedio: ?float, salida_promedio: ?float, filas_con_tokens: int}
     */
    private function metricasTokens(array $filas): array
    {
        $entradas = [];
        $salidas = [];

        foreach ($filas as $fila) {
            if (is_numeric($fila['tokens_entrada'] ?? null)) {
                $entradas[] = (int) $fila['tokens_entrada'];
            }

            if (is_numeric($fila['tokens_salida'] ?? null)) {
                $salidas[] = (int) $fila['tokens_salida'];
            }
        }

        return [
            'entrada_total' => array_sum($entradas),
            'salida_total' => array_sum($salidas),
            'entrada_promedio' => $entradas !== [] ? $this->redondear(array_sum($entradas) / count($entradas), 2) : null,
            'salida_promedio' => $salidas !== [] ? $this->redondear(array_sum($salidas) / count($salidas), 2) : null,
            'filas_con_tokens' => count($entradas),
        ];
    }

    private function nombreServicio(string $codigo): string
    {
        return DatasetEvaluacionRag::SERVICIOS[$codigo] ?? $codigo;
    }

    private function normalizar(mixed $valor): ?string
    {
        if (! is_string($valor)) {
            return null;
        }

        $texto = preg_replace('/\s+/u', ' ', trim($valor)) ?? trim($valor);

        return $texto === '' ? null : mb_strtolower($texto);
    }

    private function proporcion(float|int $numerador, int $denominador): float
    {
        return $denominador > 0 ? $numerador / $denominador : 0.0;
    }

    private function redondear(float|int $valor, int $decimales = 4): float
    {
        return round((float) $valor, $decimales);
    }
}
