<?php

namespace App\Services\Rag\Evaluacion;

use App\Enums\MetodoIa;
use App\Services\Rag\KnowledgeRetriever;
use InvalidArgumentException;
use JsonException;
use Throwable;

/**
 * Valida la consistencia e integridad de una ejecución experimental (F3.5):
 * conteos esperados, combinaciones caso/método/repetición, integridad contra
 * el dataset versionado, coherencia JSON/CSV y recálculo de métricas.
 */
class ValidadorExperimentoRagService
{
    /** @var list<string> */
    private const METODOS_LLM = [
        MetodoIa::AsistenteRag->value,
        MetodoIa::LlmSinContexto->value,
    ];

    public function __construct(
        private readonly DatasetEvaluacionRag $dataset,
        private readonly MetricasRagService $metricas,
    ) {}

    /**
     * @return array<string, mixed>
     *
     * @throws InvalidArgumentException cuando el archivo no existe o no contiene JSON válido
     */
    public function validar(string $rutaResultados, bool $estricto = false): array
    {
        $ruta = realpath($rutaResultados) ?: $rutaResultados;

        if (! is_file($ruta)) {
            throw new InvalidArgumentException("No existe el archivo de resultados: {$ruta}");
        }

        $contenido = file_get_contents($ruta);

        if ($contenido === false) {
            throw new InvalidArgumentException("No se pudo leer el archivo de resultados: {$ruta}");
        }

        try {
            $manifest = json_decode($contenido, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('JSON inválido: '.$exception->getMessage(), 0, $exception);
        }

        if (! is_array($manifest)) {
            throw new InvalidArgumentException('El archivo de resultados no contiene un objeto JSON válido.');
        }

        $errores = [];
        $advertencias = [];
        $verificaciones = [];

        // 1. Dataset versionado y metadatos del manifiesto.
        $erroresAntes = count($errores);
        $casosPorId = [];
        $codigosCorpus = [];
        $resumenDataset = null;

        try {
            $resumenDataset = $this->dataset->validar();
            $casosPorId = collect($this->dataset->casos())->keyBy('id')->all();
            $corpus = $this->dataset->cargarCorpus();
            $codigosCorpus = array_values(array_filter(array_map(
                fn (mixed $articulo): string => is_array($articulo) ? (string) ($articulo['codigo_articulo'] ?? '') : '',
                (array) ($corpus['articulos'] ?? [])
            )));
        } catch (Throwable $exception) {
            $errores[] = 'No se pudo validar el dataset versionado: '.$exception->getMessage();
        }

        $runId = is_string($manifest['run_id'] ?? null) && trim($manifest['run_id']) !== ''
            ? $manifest['run_id']
            : null;

        if ($runId === null) {
            $errores[] = 'El manifiesto no incluye un run_id válido.';
        }

        $datasetManifest = is_array($manifest['dataset'] ?? null) ? $manifest['dataset'] : [];
        $casosIds = [];

        if (! is_array($manifest['dataset'] ?? null)) {
            $errores[] = 'El manifiesto no incluye el bloque «dataset».';
        } else {
            if ($resumenDataset !== null) {
                foreach (['version', 'corpus_version', 'corpus_sha256'] as $campo) {
                    if (($datasetManifest[$campo] ?? null) !== $resumenDataset[$campo]) {
                        $errores[] = "dataset.{$campo} no coincide con el dataset versionado.";
                    }
                }

                if ((int) ($datasetManifest['articulos_corpus'] ?? -1) !== (int) $resumenDataset['articulos']) {
                    $errores[] = 'dataset.articulos_corpus no coincide con el corpus versionado.';
                }
            }

            $casosIds = is_array($datasetManifest['casos_ids'] ?? null)
                ? array_values($datasetManifest['casos_ids'])
                : [];

            if ($casosIds === [] || count(array_unique($casosIds)) !== count($casosIds)) {
                $errores[] = 'dataset.casos_ids debe ser una lista no vacía sin duplicados.';
            }

            foreach ($casosIds as $casoId) {
                if (! is_string($casoId) || ! isset($casosPorId[$casoId])) {
                    $errores[] = 'dataset.casos_ids referencia un caso inexistente en el dataset: '.var_export($casoId, true).'.';
                }
            }

            if ((int) ($datasetManifest['casos_ejecutados'] ?? -1) !== count($casosIds)) {
                $errores[] = 'dataset.casos_ejecutados no coincide con la cantidad de casos_ids.';
            }
        }

        $verificaciones[] = [
            'nombre' => 'dataset_versionado_y_manifiesto',
            'estado' => count($errores) === $erroresAntes ? 'ok' : 'error',
            'detalle' => 'Versiones, hash SHA-256 del corpus, artículos y casos del manifiesto contrastados contra el dataset versionado.',
        ];

        // 2. Configuración esperada y combinaciones caso/método/repetición.
        $erroresAntes = count($errores);
        $configuracion = is_array($manifest['configuracion'] ?? null) ? $manifest['configuracion'] : [];
        $metodos = is_array($configuracion['metodos'] ?? null) ? array_values($configuracion['metodos']) : [];
        $repeticiones = is_int($configuracion['repeticiones'] ?? null) ? $configuracion['repeticiones'] : 0;
        $intentosMaximos = is_int($configuracion['intentos_maximos'] ?? null) ? $configuracion['intentos_maximos'] : 0;
        $maxFuentes = is_int($configuracion['max_fuentes'] ?? null) ? $configuracion['max_fuentes'] : 0;

        if (! is_array($manifest['configuracion'] ?? null)) {
            $errores[] = 'El manifiesto no incluye el bloque «configuracion».';
        } else {
            if ($metodos === [] || count(array_unique($metodos)) !== count($metodos)) {
                $errores[] = 'configuracion.metodos debe ser una lista no vacía sin métodos duplicados.';
            }

            foreach ($metodos as $metodo) {
                if (! is_string($metodo) || MetodoIa::tryFrom($metodo) === null) {
                    $errores[] = 'configuracion.metodos contiene un método no válido: '.var_export($metodo, true).'.';
                }
            }

            if ($repeticiones < 1 || $repeticiones > 10) {
                $errores[] = 'configuracion.repeticiones debe estar entre 1 y 10.';
            }

            if ($intentosMaximos < 1 || $intentosMaximos > 10) {
                $errores[] = 'configuracion.intentos_maximos debe estar entre 1 y 10.';
            }

            if ($configuracion['prompt_ciego'] ?? null) {
                // Correcto: el experimento debe ejecutarse con prompt ciego.
            } else {
                $errores[] = 'configuracion.prompt_ciego debe ser verdadero.';
            }

            if ($maxFuentes !== KnowledgeRetriever::MAX_FUENTES) {
                $errores[] = 'configuracion.max_fuentes debe ser igual a '.KnowledgeRetriever::MAX_FUENTES.'.';
            }

            if (! is_string($configuracion['base_datos'] ?? null) || trim($configuracion['base_datos']) === '') {
                $errores[] = 'configuracion.base_datos es obligatorio.';
            }
        }

        $metodosValidos = array_values(array_filter(
            $metodos,
            fn (mixed $metodo): bool => is_string($metodo) && MetodoIa::tryFrom($metodo) !== null
        ));

        $esperadas = [];

        if ($metodosValidos !== [] && $repeticiones >= 1 && $casosIds !== []) {
            foreach ($casosIds as $casoId) {
                if (! is_string($casoId)) {
                    continue;
                }

                foreach ($metodosValidos as $metodo) {
                    for ($repeticion = 1; $repeticion <= $repeticiones; $repeticion++) {
                        $esperadas["{$casoId}|{$metodo}|{$repeticion}"] = true;
                    }
                }
            }
        }

        if (! is_array($manifest['resultados'] ?? null) || ! array_is_list($manifest['resultados'])) {
            $errores[] = 'El manifiesto no incluye la lista «resultados».';
        }

        $resultados = is_array($manifest['resultados'] ?? null) && array_is_list($manifest['resultados'])
            ? $manifest['resultados']
            : [];

        $observadas = [];
        $duplicadas = [];

        foreach ($resultados as $indice => $fila) {
            if (! is_array($fila)) {
                $errores[] = "Resultado {$indice} no es un objeto JSON.";

                continue;
            }

            $clave = sprintf(
                '%s|%s|%s',
                (string) ($fila['caso_id'] ?? ''),
                (string) ($fila['metodo'] ?? ''),
                var_export($fila['repeticion'] ?? null, true)
            );

            if (isset($observadas[$clave])) {
                $duplicadas[$clave] = true;
            }

            $observadas[$clave] = true;
        }

        $faltantes = array_values(array_diff(array_keys($esperadas), array_keys($observadas)));
        $inesperadas = array_values(array_diff(array_keys($observadas), array_keys($esperadas)));

        if ($faltantes !== []) {
            $errores[] = 'Faltan '.count($faltantes).' combinaciones caso/método/repetición: '.implode(', ', array_slice($faltantes, 0, 12)).'.';
        }

        if ($duplicadas !== []) {
            $errores[] = 'Hay '.count($duplicadas).' combinaciones caso/método/repetición duplicadas: '.implode(', ', array_slice(array_keys($duplicadas), 0, 12)).'.';
        }

        if ($inesperadas !== []) {
            $errores[] = 'Hay '.count($inesperadas).' combinaciones no configuradas o con repetición fuera de rango: '.implode(', ', array_slice($inesperadas, 0, 12)).'.';
        }

        $verificaciones[] = [
            'nombre' => 'combinaciones_esperadas',
            'estado' => count($errores) === $erroresAntes ? 'ok' : 'error',
            'detalle' => sprintf(
                'Esperadas %d (casos %d × métodos %d × repeticiones %d); observadas %d.',
                count($esperadas),
                count($casosIds),
                count($metodosValidos),
                max(0, $repeticiones),
                count($resultados)
            ),
        ];

        // 3. Integridad de cada fila: campos, verdad del dataset, fuentes e intentos.
        $erroresAntes = count($errores);
        $idsEvaluacion = [];
        $exitosas = 0;
        $porMetodoCalculado = [];

        foreach ($resultados as $indice => $fila) {
            if (! is_array($fila)) {
                continue;
            }

            $prefijo = 'Resultado '.($indice + 1);
            $casoId = is_string($fila['caso_id'] ?? null) ? $fila['caso_id'] : '';
            $metodo = is_string($fila['metodo'] ?? null) ? $fila['metodo'] : '';
            $prefijo .= " [{$casoId} / {$metodo}]";

            foreach (array_merge(ExperimentoRagService::COLUMNAS_CSV, ['intentos_historial', 'articulos_relevantes_corpus', 'articulos_fuera_corpus', 'ultimo_intento']) as $campo) {
                if (! array_key_exists($campo, $fila)) {
                    $errores[] = "{$prefijo}: falta el campo obligatorio «{$campo}».";
                }
            }

            if (($fila['run_id'] ?? null) !== $runId) {
                $errores[] = "{$prefijo}: run_id no coincide con el manifiesto.";
            }

            if (! is_string($fila['estado'] ?? null) || ! in_array($fila['estado'], ['exitosa', 'error'], true)) {
                $errores[] = "{$prefijo}: estado debe ser «exitosa» o «error».";
            }

            if (! is_int($fila['tiempo_procesamiento_ms'] ?? null) || $fila['tiempo_procesamiento_ms'] < 0) {
                $errores[] = "{$prefijo}: tiempo_procesamiento_ms debe ser un entero no negativo.";
            }

            $caso = $casosPorId[$casoId] ?? null;

            if ($caso === null) {
                $errores[] = "{$prefijo}: el caso no existe en el dataset versionado.";
            } else {
                $esperados = [
                    'servicio_esperado' => $caso['servicio_codigo'] ?? null,
                    'categoria_esperada' => $caso['categoria_esperada'] ?? null,
                    'prioridad_esperada' => $caso['prioridad_esperada'] ?? null,
                    'dificultad' => $caso['dificultad'] ?? null,
                ];

                foreach ($esperados as $campo => $valor) {
                    if (($fila[$campo] ?? null) !== $valor) {
                        $errores[] = "{$prefijo}: {$campo} no coincide con el dataset versionado.";
                    }
                }

                if (($fila['articulos_relevantes'] ?? null) !== array_values((array) ($caso['articulos_relevantes'] ?? []))) {
                    $errores[] = "{$prefijo}: articulos_relevantes no coincide con el dataset versionado.";
                }

                if (($fila['puntos_clave'] ?? null) !== array_values((array) ($caso['puntos_clave'] ?? []))) {
                    $errores[] = "{$prefijo}: puntos_clave no coincide con el dataset versionado.";
                }
            }

            $fuentes = is_array($fila['fuentes'] ?? null) ? array_values($fila['fuentes']) : [];
            $fuentesDetalle = is_array($fila['fuentes_detalle'] ?? null) ? array_values($fila['fuentes_detalle']) : [];
            $relevantes = is_array($fila['articulos_relevantes'] ?? null) ? array_values($fila['articulos_relevantes']) : [];

            if (count($fuentes) !== count(array_filter($fuentes, 'is_string'))) {
                $errores[] = "{$prefijo}: fuentes debe contener solo códigos de artículo.";
            }

            if (count(array_unique($fuentes)) !== count($fuentes)) {
                $errores[] = "{$prefijo}: fuentes contiene artículos duplicados.";
            }

            if (count($fuentes) > ($maxFuentes > 0 ? $maxFuentes : KnowledgeRetriever::MAX_FUENTES)) {
                $errores[] = "{$prefijo}: fuentes supera max_fuentes.";
            }

            if (array_diff($fuentes, $codigosCorpus) !== []) {
                $errores[] = "{$prefijo}: fuentes contiene artículos fuera del corpus de evaluación.";
            }

            if (($fila['articulos_fuera_corpus'] ?? null) !== array_values(array_diff($fuentes, $codigosCorpus))) {
                $errores[] = "{$prefijo}: articulos_fuera_corpus no es coherente con fuentes.";
            }

            if (($fila['articulos_relevantes_corpus'] ?? null) !== array_values(array_intersect($fuentes, $relevantes))) {
                $errores[] = "{$prefijo}: articulos_relevantes_corpus no es coherente con fuentes y artículos relevantes.";
            }

            if (count($fuentesDetalle) !== count($fuentes)) {
                $errores[] = "{$prefijo}: fuentes_detalle no tiene la misma cantidad de elementos que fuentes.";
            } else {
                foreach ($fuentesDetalle as $posicion => $detalle) {
                    if (! is_array($detalle)
                        || ($detalle['codigo_articulo'] ?? null) !== ($fuentes[$posicion] ?? null)
                        || (int) ($detalle['posicion'] ?? 0) !== $posicion + 1) {
                        $errores[] = "{$prefijo}: fuentes_detalle no respeta el orden y los códigos de fuentes.";
                        break;
                    }
                }
            }

            $historial = is_array($fila['intentos_historial'] ?? null) ? array_values($fila['intentos_historial']) : [];
            $intentosRealizados = $fila['intentos_realizados'] ?? null;
            $intentoFinal = $fila['intento'] ?? null;
            $idEvaluacion = $fila['id_evaluacion_rag'] ?? null;

            if (! is_int($intentosRealizados) || $intentosRealizados < 1 || count($historial) !== $intentosRealizados) {
                $errores[] = "{$prefijo}: intentos_realizados no coincide con intentos_historial.";
            }

            if (! is_int($intentoFinal) || $intentoFinal !== $intentosRealizados) {
                $errores[] = "{$prefijo}: el campo intento debe coincidir con intentos_realizados.";
            }

            if (! is_int($idEvaluacion) || $idEvaluacion <= 0) {
                $errores[] = "{$prefijo}: id_evaluacion_rag debe ser un entero positivo.";
            }

            $intentosPermitidos = in_array($metodo, self::METODOS_LLM, true) ? max(1, $intentosMaximos) : 1;

            if (is_int($intentosRealizados) && $intentosRealizados > $intentosPermitidos) {
                $errores[] = "{$prefijo}: intentos_realizados supera los intentos permitidos ({$intentosPermitidos}).";
            }

            if (($fila['estado'] ?? null) === 'error' && is_int($intentosRealizados) && $intentosRealizados !== $intentosPermitidos) {
                $errores[] = "{$prefijo}: una fila con error debe agotar los intentos permitidos ({$intentosPermitidos}).";
            }

            if ($historial !== []) {
                $ultimo = end($historial);

                if (! is_array($ultimo)
                    || ($ultimo['intento'] ?? null) !== $intentoFinal
                    || ($ultimo['id_evaluacion_rag'] ?? null) !== $idEvaluacion
                    || ($ultimo['estado'] ?? null) !== ($fila['estado'] ?? null)) {
                    $errores[] = "{$prefijo}: el último intento del historial no coincide con la fila.";
                }

                if (($fila['ultimo_intento'] ?? null) != $ultimo) {
                    $errores[] = "{$prefijo}: ultimo_intento no coincide con el historial.";
                }

                foreach ($historial as $posicion => $intentoHistorial) {
                    $idHistorial = is_array($intentoHistorial) ? ($intentoHistorial['id_evaluacion_rag'] ?? null) : null;

                    if (! is_int($idHistorial) || $idHistorial <= 0) {
                        $errores[] = "{$prefijo}: intentos_historial contiene un id_evaluacion_rag inválido.";
                    } elseif (isset($idsEvaluacion[$idHistorial])) {
                        $errores[] = "{$prefijo}: id_evaluacion_rag {$idHistorial} está repetido entre intentos.";
                    } else {
                        $idsEvaluacion[$idHistorial] = true;
                    }

                    if (! is_array($intentoHistorial)
                        || ($intentoHistorial['intento'] ?? null) !== $posicion + 1
                        || ! in_array($intentoHistorial['estado'] ?? null, ['exitosa', 'error'], true)) {
                        $errores[] = "{$prefijo}: intentos_historial tiene una secuencia o estado inválido.";
                    }
                }

                if (($fila['estado'] ?? null) === 'exitosa' && ($ultimo['estado'] ?? null) !== 'exitosa') {
                    $errores[] = "{$prefijo}: una fila exitosa debe terminar con un intento exitoso.";
                }
            }

            $estado = $fila['estado'] ?? null;

            if ($estado === 'exitosa') {
                $exitosas++;

                if (($fila['error_mensaje'] ?? null) !== null) {
                    $errores[] = "{$prefijo}: una fila exitosa no debe incluir error_mensaje.";
                }

                if (in_array($metodo, self::METODOS_LLM, true)) {
                    foreach (['modelo_utilizado', 'proveedor', 'solucion_recomendada'] as $campo) {
                        if (! is_string($fila[$campo] ?? null) || trim($fila[$campo]) === '') {
                            $errores[] = "{$prefijo}: una fila LLM exitosa debe incluir {$campo}.";
                        }
                    }

                    foreach (['tokens_entrada', 'tokens_salida'] as $campo) {
                        if (! is_int($fila[$campo] ?? null) || $fila[$campo] < 0) {
                            $errores[] = "{$prefijo}: {$campo} debe ser un entero no negativo en una fila LLM exitosa.";
                        }
                    }

                    if (($fila['confianza'] ?? null) !== null
                        && (! is_numeric($fila['confianza']) || (float) $fila['confianza'] < 0 || (float) $fila['confianza'] > 100)) {
                        $errores[] = "{$prefijo}: confianza debe estar entre 0 y 100.";
                    }
                }

                if ($metodo === MetodoIa::AsistenteRag->value && $fuentes === []) {
                    $errores[] = "{$prefijo}: una fila Asistente_RAG exitosa debe incluir fuentes recuperadas.";
                }

                if ($metodo === MetodoIa::LlmSinContexto->value && $fuentes !== []) {
                    $errores[] = "{$prefijo}: LLM_Sin_Contexto no debe recuperar fuentes.";
                }

                if ($metodo === MetodoIa::RecuperacionKb->value) {
                    foreach (['modelo_utilizado', 'proveedor', 'tokens_entrada', 'tokens_salida', 'confianza'] as $campo) {
                        if (($fila[$campo] ?? null) !== null) {
                            $errores[] = "{$prefijo}: Recuperacion_KB no debe registrar {$campo}.";
                        }
                    }

                    if ($fuentes === []) {
                        $errores[] = "{$prefijo}: una fila Recuperacion_KB exitosa debe incluir fuentes recuperadas.";
                    }
                }
            } elseif ($estado === 'error') {
                if (! is_string($fila['error_mensaje'] ?? null) || trim($fila['error_mensaje']) === '') {
                    $errores[] = "{$prefijo}: una fila con error debe incluir error_mensaje.";
                }

                if ($metodo === MetodoIa::LlmSinContexto->value && $fuentes !== []) {
                    $errores[] = "{$prefijo}: LLM_Sin_Contexto no debe recuperar fuentes.";
                }
            }

            if (isset(MetodoIa::tryFrom($metodo)?->value)) {
                $porMetodoCalculado[$metodo] ??= [
                    'metodo' => $metodo,
                    'total' => 0,
                    'exitosas' => 0,
                    'errores' => 0,
                    'con_fuentes' => 0,
                    'tiempo_total_ms' => 0,
                    'tokens_entrada_total' => 0,
                    'tokens_salida_total' => 0,
                    'modelos' => [],
                ];

                $porMetodoCalculado[$metodo]['total']++;
                $porMetodoCalculado[$metodo]['exitosas'] += $estado === 'exitosa' ? 1 : 0;
                $porMetodoCalculado[$metodo]['errores'] += $estado === 'exitosa' ? 0 : 1;
                $porMetodoCalculado[$metodo]['con_fuentes'] += $fuentes !== [] ? 1 : 0;
                $porMetodoCalculado[$metodo]['tiempo_total_ms'] += is_int($fila['tiempo_procesamiento_ms'] ?? null)
                    ? $fila['tiempo_procesamiento_ms']
                    : 0;
                $porMetodoCalculado[$metodo]['tokens_entrada_total'] += is_int($fila['tokens_entrada'] ?? null)
                    ? $fila['tokens_entrada']
                    : 0;
                $porMetodoCalculado[$metodo]['tokens_salida_total'] += is_int($fila['tokens_salida'] ?? null)
                    ? $fila['tokens_salida']
                    : 0;

                if (is_string($fila['modelo_utilizado'] ?? null) && $fila['modelo_utilizado'] !== '') {
                    $porMetodoCalculado[$metodo]['modelos'][$fila['modelo_utilizado']] = true;
                }
            }
        }

        $verificaciones[] = [
            'nombre' => 'integridad_de_filas',
            'estado' => count($errores) === $erroresAntes ? 'ok' : 'error',
            'detalle' => 'Campos obligatorios, etiquetas contra el dataset, fuentes dentro del corpus, intentos e historial revisados en '.count($resultados).' filas.',
        ];

        // 4. Resumen interno del manifiesto vs filas observadas.
        $erroresAntes = count($errores);
        $resumen = is_array($manifest['resumen'] ?? null) ? $manifest['resumen'] : [];
        $totalEsperado = count($esperadas);

        if (count($resultados) !== $totalEsperado) {
            $errores[] = 'El total de resultados ('.count($resultados).") no coincide con las ejecuciones esperadas ({$totalEsperado}).";
        }

        if (($resumen['total_ejecuciones'] ?? null) !== count($resultados)) {
            $errores[] = 'resumen.total_ejecuciones no coincide con la cantidad de resultados.';
        }

        $resumenPorMetodo = is_array($resumen['por_metodo'] ?? null) ? $resumen['por_metodo'] : [];
        $resumenIndexado = [];

        foreach ($resumenPorMetodo as $entrada) {
            if (is_array($entrada) && is_string($entrada['metodo'] ?? null)) {
                if (isset($resumenIndexado[$entrada['metodo']])) {
                    $errores[] = "resumen.por_metodo repite el método {$entrada['metodo']}.";
                }

                $resumenIndexado[$entrada['metodo']] = $entrada;
            } else {
                $errores[] = 'resumen.por_metodo contiene una entrada sin método válido.';
            }
        }

        if (count($resumenIndexado) !== count($metodosValidos)) {
            $errores[] = 'resumen.por_metodo no contiene exactamente los métodos configurados.';
        }

        foreach ($metodosValidos as $metodo) {
            $entrada = $resumenIndexado[$metodo] ?? null;
            $calculado = $porMetodoCalculado[$metodo] ?? [
                'metodo' => $metodo,
                'total' => 0,
                'exitosas' => 0,
                'errores' => 0,
                'con_fuentes' => 0,
                'tiempo_total_ms' => 0,
                'tokens_entrada_total' => 0,
                'tokens_salida_total' => 0,
                'modelos' => [],
            ];

            if ($entrada === null) {
                $errores[] = "resumen.por_metodo no incluye el método {$metodo}.";

                continue;
            }

            $calculado['modelos'] = array_keys($calculado['modelos']);
            $calculado['tiempo_promedio_ms'] = $calculado['total'] > 0
                ? (int) round($calculado['tiempo_total_ms'] / $calculado['total'])
                : 0;

            $totalMetodoEsperado = count($casosIds) * max(1, $repeticiones);
            if (($entrada['total'] ?? null) !== $totalMetodoEsperado) {
                $errores[] = "resumen.por_metodo[{$metodo}].total no coincide con casos × repeticiones ({$totalMetodoEsperado}).";
            }

            foreach ($calculado as $campo => $valor) {
                if ($campo === 'metodo') {
                    continue;
                }

                if (($entrada[$campo] ?? null) !== $valor) {
                    $errores[] = "resumen.por_metodo[{$metodo}].{$campo} no coincide con las filas.";
                }
            }
        }

        $verificaciones[] = [
            'nombre' => 'resumen_manifiesto',
            'estado' => count($errores) === $erroresAntes ? 'ok' : 'error',
            'detalle' => 'Total general, totales por método, exitosas, errores, fuentes, tiempos, tokens y modelos recalculados desde las filas.',
        ];

        // 5. Coherencia con resultados.csv.
        $erroresAntes = count($errores);
        $rutaCsv = dirname($ruta).DIRECTORY_SEPARATOR.'resultados.csv';

        if (! is_file($rutaCsv)) {
            $errores[] = 'No existe resultados.csv junto al archivo de resultados JSON.';
        } else {
            $handle = fopen($rutaCsv, 'rb');

            if ($handle === false) {
                $errores[] = 'No se pudo abrir resultados.csv para validación.';
            } else {
                try {
                    $encabezado = fgetcsv($handle, 0, ',', '"', '\\');

                    if ($encabezado !== ExperimentoRagService::COLUMNAS_CSV) {
                        $errores[] = 'El encabezado de resultados.csv no coincide con las columnas esperadas.';
                    }

                    $indiceCsv = 0;

                    while (($registro = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {
                        if ($registro === [null]) {
                            continue;
                        }

                        $fila = $resultados[$indiceCsv] ?? null;

                        if (! is_array($fila)) {
                            $errores[] = 'resultados.csv contiene más filas que resultados.json.';
                            break;
                        }

                        if (count($registro) !== count(ExperimentoRagService::COLUMNAS_CSV)) {
                            $errores[] = 'resultados.csv fila '.($indiceCsv + 2).' tiene una cantidad de columnas distinta a la esperada.';
                            $indiceCsv++;

                            continue;
                        }

                        foreach (ExperimentoRagService::COLUMNAS_CSV as $posicion => $columna) {
                            $esperado = $this->valorCsv($fila[$columna] ?? null, $columna);
                            $actual = (string) ($registro[$posicion] ?? '');

                            if ($esperado !== $actual) {
                                $errores[] = sprintf(
                                    'resultados.csv difiere en la fila %d, columna «%s» (caso %s / %s).',
                                    $indiceCsv + 2,
                                    $columna,
                                    (string) ($fila['caso_id'] ?? ''),
                                    (string) ($fila['metodo'] ?? '')
                                );
                                break;
                            }
                        }

                        $indiceCsv++;
                    }

                    if ($indiceCsv !== count($resultados)) {
                        $errores[] = "resultados.csv tiene {$indiceCsv} filas de datos y resultados.json tiene ".count($resultados).'.';
                    }
                } finally {
                    fclose($handle);
                }
            }
        }

        $verificaciones[] = [
            'nombre' => 'csv_coherente',
            'estado' => count($errores) === $erroresAntes ? 'ok' : 'error',
            'detalle' => 'Encabezado, cantidad de filas y valores de resultados.csv contrastados contra resultados.json.',
        ];

        // 6. Métricas recalculadas y, si existe, metricas.json.
        $erroresAntes = count($errores);
        $advertenciasAntes = count($advertencias);
        $metricasRecalculadas = $this->metricas->calcular($manifest, $ruta);
        $rutaMetricas = dirname($ruta).DIRECTORY_SEPARATOR.'metricas.json';

        if (! is_file($rutaMetricas)) {
            $mensaje = 'No existe metricas.json junto a resultados.json; ejecute php artisan rag:metrics antes de validar.';

            if ($estricto) {
                $errores[] = $mensaje;
            } else {
                $advertencias[] = $mensaje;
            }
        } else {
            $contenidoMetricas = file_get_contents($rutaMetricas);

            try {
                $metricasGuardadas = $contenidoMetricas === false
                    ? null
                    : json_decode($contenidoMetricas, true, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException $exception) {
                $metricasGuardadas = null;
                $errores[] = 'metricas.json contiene JSON inválido: '.$exception->getMessage();
            }

            if (! is_array($metricasGuardadas)) {
                if ($contenidoMetricas !== false) {
                    $errores[] = 'metricas.json no contiene un objeto JSON válido.';
                }
            } else {
                foreach (['run_id', 'dataset', 'configuracion', 'definiciones', 'resumen'] as $campo) {
                    $esperado = json_encode($metricasRecalculadas[$campo] ?? null, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    $actual = json_encode($metricasGuardadas[$campo] ?? null, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

                    if ($esperado !== $actual) {
                        $errores[] = "metricas.json no coincide con el recálculo en «{$campo}».";
                    }
                }
            }
        }

        $verificaciones[] = [
            'nombre' => 'metricas_coherentes',
            'estado' => count($errores) > $erroresAntes ? 'error' : (count($advertencias) > $advertenciasAntes ? 'advertencia' : 'ok'),
            'detalle' => 'Métricas recalculadas con MetricasRagService (denominador = total de filas por método, incluidos errores) y contrastadas con metricas.json.',
        ];

        $conteosPorMetodo = [];

        foreach ($porMetodoCalculado as $metodo => $calculado) {
            $conteosPorMetodo[$metodo] = [
                'total' => $calculado['total'],
                'exitosas' => $calculado['exitosas'],
                'errores' => $calculado['errores'],
            ];
        }

        $resumenMetricas = [];

        foreach ($metricasRecalculadas['resumen']['por_metodo'] ?? [] as $metodo => $valores) {
            $resumenMetricas[$metodo] = [
                'total' => $valores['total'],
                'exitosas' => $valores['exitosas'],
                'errores' => $valores['errores'],
                'tasa_exito' => $valores['tasa_exito'],
                'accuracy_servicio' => $valores['clasificacion']['accuracy_servicio'],
                'accuracy_categoria' => $valores['clasificacion']['accuracy_categoria'],
                'accuracy_prioridad' => $valores['clasificacion']['accuracy_prioridad'],
                'macro_f1_categoria' => $valores['clasificacion']['macro_f1_categoria'],
                'precision_at_5' => $valores['recuperacion']['precision_at_5'],
                'recall_at_5' => $valores['recuperacion']['recall_at_5'],
                'mrr' => $valores['recuperacion']['mrr'],
            ];
        }

        return [
            'generado_en' => now()->toIso8601String(),
            'valido' => $errores === [],
            'estricto' => $estricto,
            'archivo_resultados' => $ruta,
            'run_id' => $runId,
            'conteos' => [
                'esperadas' => $totalEsperado,
                'observadas' => count($resultados),
                'exitosas' => $exitosas,
                'con_error' => count($resultados) - $exitosas,
                'por_metodo' => $conteosPorMetodo,
            ],
            'verificaciones' => $verificaciones,
            'metricas' => $resumenMetricas,
            'errores' => $errores,
            'advertencias' => $advertencias,
        ];
    }

    private function valorCsv(mixed $valor, string $columna): string
    {
        return match (true) {
            is_array($valor) => $columna === 'fuentes_detalle'
                ? (string) json_encode($valor, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                : implode('|', array_map('strval', $valor)),
            is_bool($valor) => $valor ? '1' : '0',
            $valor === null => '',
            default => (string) $valor,
        };
    }
}
