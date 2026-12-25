<?php

namespace App\Services\Rag\Evaluacion;

use App\Enums\MetodoIa;
use App\Models\BaseConocimiento;
use App\Models\Categoria;
use App\Models\EvaluacionRag;
use App\Models\Prioridad;
use App\Models\Servicio;
use App\Models\Ticket;
use App\Models\Usuario;
use App\Services\Rag\AsistenteRagService;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Ejecuta el experimento comparativo sobre el dataset sintético:
 * prepara los tickets, invoca el servicio RAG con cada método, aplica
 * reintentos y exporta los resultados en JSON y CSV.
 */
class ExperimentoRagService
{
    public const COLUMNAS_CSV = [
        'run_id',
        'caso_id',
        'metodo',
        'repeticion',
        'intento',
        'intentos_realizados',
        'id_evaluacion_rag',
        'estado',
        'error_mensaje',
        'servicio_esperado',
        'categoria_esperada',
        'prioridad_esperada',
        'dificultad',
        'servicio_sugerido',
        'categoria_sugerida',
        'prioridad_sugerida',
        'confianza',
        'tiempo_procesamiento_ms',
        'tokens_entrada',
        'tokens_salida',
        'proveedor',
        'modelo_utilizado',
        'fuentes',
        'fuentes_detalle',
        'articulos_relevantes',
        'puntos_clave',
        'posible_causa',
        'solucion_recomendada',
    ];

    public function __construct(
        private readonly AsistenteRagService $asistente,
        private readonly DatasetEvaluacionRag $dataset,
    ) {}

    /**
     * @param  list<MetodoIa>  $metodos
     * @param  list<string>|null  $casosFiltro
     * @param  (callable(array<string, mixed>, int, int): void)|null  $progreso
     * @return array{manifest: array<string, mixed>, json: string, csv: string}
     */
    public function ejecutar(
        array $metodos,
        ?array $casosFiltro = null,
        int $intentos = 3,
        int $esperaMs = 1500,
        int $repeticiones = 1,
        int $pausaMs = 250,
        ?string $runId = null,
        ?string $directorioSalida = null,
        bool $permitirCorpusMixto = false,
        ?callable $progreso = null,
    ): array {
        $metodos = array_values(array_unique($metodos, SORT_REGULAR));

        if ($metodos === []) {
            throw new RuntimeException('Debe indicar al menos un método de IA.');
        }

        if ($intentos < 1 || $intentos > 10) {
            throw new RuntimeException('El número de intentos debe estar entre 1 y 10.');
        }

        if ($repeticiones < 1 || $repeticiones > 10) {
            throw new RuntimeException('El número de repeticiones debe estar entre 1 y 10.');
        }

        if ($esperaMs < 0 || $pausaMs < 0) {
            throw new RuntimeException('Las esperas no pueden ser negativas.');
        }

        $resumenDataset = $this->dataset->validar();
        $casos = $this->filtrarCasos($this->dataset->casos(), $casosFiltro);
        $codigosCorpus = $this->verificarCorpus($permitirCorpusMixto);

        if ($this->usaAlgunLlm($metodos) && trim((string) config('services.gemini.key')) === '') {
            throw new RuntimeException('GEMINI_API_KEY no está configurada; no se pueden ejecutar métodos con LLM.');
        }

        $evaluador = $this->resolverEvaluador();
        $tickets = $this->prepararTickets($casos, $evaluador);

        $runId = $this->resolverRunId($runId);
        $directorio = $this->resolverDirectorio($directorioSalida, $runId);
        File::ensureDirectoryExists($directorio);

        $inicio = now();
        $resultados = [];
        $porMetodo = [];
        $total = count($casos) * count($metodos) * $repeticiones;
        $indice = 0;

        foreach ($casos as $caso) {
            $ticket = $tickets[$caso['id']];

            foreach ($metodos as $metodo) {
                for ($repeticion = 1; $repeticion <= $repeticiones; $repeticion++) {
                    $fila = $this->ejecutarCaso(
                        $caso,
                        $ticket,
                        $evaluador,
                        $metodo,
                        $repeticion,
                        $intentos,
                        $esperaMs,
                        $runId,
                        $codigosCorpus
                    );

                    $resultados[] = $fila;
                    $indice++;

                    $clave = $metodo->value;
                    $porMetodo[$clave] ??= [
                        'metodo' => $clave,
                        'total' => 0,
                        'exitosas' => 0,
                        'errores' => 0,
                        'con_fuentes' => 0,
                        'tiempo_total_ms' => 0,
                        'tokens_entrada_total' => 0,
                        'tokens_salida_total' => 0,
                        'modelos' => [],
                    ];

                    $porMetodo[$clave]['total']++;
                    $porMetodo[$clave]['exitosas'] += $fila['estado'] === 'exitosa' ? 1 : 0;
                    $porMetodo[$clave]['errores'] += $fila['estado'] !== 'exitosa' ? 1 : 0;
                    $porMetodo[$clave]['con_fuentes'] += $fila['fuentes'] !== [] ? 1 : 0;
                    $porMetodo[$clave]['tiempo_total_ms'] += (int) $fila['tiempo_procesamiento_ms'];
                    $porMetodo[$clave]['tokens_entrada_total'] += (int) ($fila['tokens_entrada'] ?? 0);
                    $porMetodo[$clave]['tokens_salida_total'] += (int) ($fila['tokens_salida'] ?? 0);

                    if (is_string($fila['modelo_utilizado']) && $fila['modelo_utilizado'] !== '') {
                        $porMetodo[$clave]['modelos'][$fila['modelo_utilizado']] = true;
                    }

                    if ($progreso !== null) {
                        $progreso($fila, $indice, $total);
                    }

                    if ($indice < $total && $pausaMs > 0) {
                        $this->esperar($pausaMs);
                    }
                }
            }
        }

        foreach ($porMetodo as &$resumenMetodo) {
            $resumenMetodo['modelos'] = array_keys($resumenMetodo['modelos']);
            $resumenMetodo['tiempo_promedio_ms'] = $resumenMetodo['total'] > 0
                ? (int) round($resumenMetodo['tiempo_total_ms'] / $resumenMetodo['total'])
                : 0;
        }
        unset($resumenMetodo);

        $manifest = [
            'run_id' => $runId,
            'generado_en' => now()->toIso8601String(),
            'inicio' => $inicio->toIso8601String(),
            'fin' => now()->toIso8601String(),
            'dataset' => [
                'version' => $resumenDataset['version'],
                'corpus_version' => $resumenDataset['corpus_version'],
                'corpus_sha256' => $resumenDataset['corpus_sha256'],
                'articulos_corpus' => count($codigosCorpus),
                'casos_ejecutados' => count($casos),
                'casos_ids' => array_column($casos, 'id'),
            ],
            'configuracion' => [
                'metodos' => array_map(fn (MetodoIa $metodo): string => $metodo->value, $metodos),
                'intentos_maximos' => $intentos,
                'espera_reintento_ms' => $esperaMs,
                'pausa_entre_llamadas_ms' => $pausaMs,
                'repeticiones' => $repeticiones,
                'prompt_ciego' => true,
                'modelo_configurado' => config('services.gemini.model'),
                'modelo_respaldo' => config('services.gemini.fallback_model'),
                'temperatura' => (float) config('services.gemini.temperature', 0.2),
                'max_output_tokens' => (int) config('services.gemini.max_output_tokens', 2048),
                'max_fuentes' => 5,
                'base_datos' => (string) config('database.connections.'.config('database.default').'.database'),
                'php_version' => PHP_VERSION,
                'laravel_version' => app()->version(),
            ],
            'resumen' => [
                'total_ejecuciones' => count($resultados),
                'por_metodo' => array_values($porMetodo),
            ],
            'resultados' => $resultados,
        ];

        $rutaJson = $directorio.DIRECTORY_SEPARATOR.'resultados.json';
        $rutaCsv = $directorio.DIRECTORY_SEPARATOR.'resultados.csv';

        File::put(
            $rutaJson,
            json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)
        );

        $this->escribirCsv($rutaCsv, $resultados);

        return ['manifest' => $manifest, 'json' => $rutaJson, 'csv' => $rutaCsv];
    }

    /**
     * @param  list<array<string, mixed>>  $casos
     * @param  list<string>|null  $filtro
     * @return list<array<string, mixed>>
     */
    private function filtrarCasos(array $casos, ?array $filtro): array
    {
        if ($filtro === null || $filtro === []) {
            return $casos;
        }

        $filtro = array_values(array_unique(array_filter(array_map('trim', $filtro))));
        $disponibles = array_column($casos, 'id');
        $desconocidos = array_diff($filtro, $disponibles);

        if ($desconocidos !== []) {
            throw new RuntimeException('Casos inexistentes en el dataset: '.implode(', ', $desconocidos));
        }

        $seleccionados = array_values(array_filter($casos, fn (array $caso): bool => in_array($caso['id'], $filtro, true)));

        if ($seleccionados === []) {
            throw new RuntimeException('No se seleccionó ningún caso del dataset.');
        }

        return $seleccionados;
    }

    /**
     * @return list<string>
     */
    private function verificarCorpus(bool $permitirCorpusMixto): array
    {
        $codigos = array_column($this->dataset->cargarCorpus()['articulos'], 'codigo_articulo');
        $existentes = BaseConocimiento::query()
            ->whereIn('codigo_articulo', $codigos)
            ->pluck('codigo_articulo')
            ->all();
        $faltantes = array_values(array_diff($codigos, $existentes));

        if ($faltantes !== []) {
            throw new RuntimeException(
                'Faltan artículos del corpus de evaluación ('.implode(', ', $faltantes).'). '
                .'Ejecute: php artisan db:seed --class=EvaluacionRagSeeder'
            );
        }

        $extras = BaseConocimiento::query()->whereNotIn('codigo_articulo', $codigos)->count();

        if ($extras > 0 && ! $permitirCorpusMixto) {
            throw new RuntimeException(
                "La base de datos contiene {$extras} artículos fuera del corpus de evaluación. "
                .'Use una base de datos dedicada o repita con --permitir-corpus-mixto (las métricas de recuperación pueden variar).'
            );
        }

        return $codigos;
    }

    /**
     * @param  list<MetodoIa>  $metodos
     */
    private function usaAlgunLlm(array $metodos): bool
    {
        foreach ($metodos as $metodo) {
            if ($metodo->usaLlm()) {
                return true;
            }
        }

        return false;
    }

    private function resolverEvaluador(): Usuario
    {
        $evaluador = Usuario::where('email', 'tecnico1.demo@demo.test')->first()
            ?? Usuario::whereHas('rol', fn ($query) => $query->where('nombre', 'Tecnico'))->first()
            ?? Usuario::orderBy('id_usuario')->first();

        if ($evaluador === null) {
            throw new RuntimeException('No hay usuarios en la base de datos; ejecute UsuarioSeeder antes del experimento.');
        }

        return $evaluador;
    }

    /**
     * @param  list<array<string, mixed>>  $casos
     * @return array<string, Ticket>
     */
    private function prepararTickets(array $casos, Usuario $evaluador): array
    {
        $servicios = Servicio::pluck('id_servicio', 'codigo_servicio');
        $categorias = Categoria::pluck('id_categoria', 'nombre');
        $prioridades = Prioridad::pluck('id_prioridad', 'nombre');
        $solicitante = Usuario::where('email', 'docente.demo@demo.test')->value('id_usuario')
            ?? $evaluador->id_usuario;
        $supervisor = Usuario::where('email', 'supervisor.demo@demo.test')->value('id_usuario');
        $tickets = [];

        foreach ($casos as $caso) {
            $servicio = $caso['servicio_codigo'];
            $categoria = $caso['categoria_esperada'];
            $prioridad = $caso['prioridad_esperada'];

            if (! isset($servicios[$servicio], $categorias[$categoria], $prioridades[$prioridad])) {
                throw new RuntimeException(
                    "El caso {$caso['id']} referencia catálogo inexistente ({$servicio} / {$categoria} / {$prioridad})."
                );
            }

            $ticket = Ticket::updateOrCreate(
                ['codigo_ticket' => $this->codigoTicket($caso['id'])],
                [
                    'id_solicitante' => $solicitante,
                    'id_tecnico_asignado' => $evaluador->id_usuario,
                    'id_supervisor_asignador' => $supervisor,
                    'id_servicio' => $servicios[$servicio],
                    'id_categoria' => $categorias[$categoria],
                    'id_prioridad' => $prioridades[$prioridad],
                    'id_estado' => Ticket::ESTADO_ASIGNADO,
                    'asunto' => $caso['asunto'],
                    'descripcion' => $caso['descripcion'],
                    'diagnostico_tecnico' => null,
                    'solucion_aplicada' => null,
                    'fecha_asignacion' => now(),
                    'fecha_resolucion' => null,
                ]
            );

            $tickets[$caso['id']] = $ticket->fresh(['servicio', 'categoria', 'prioridad', 'estado']);
        }

        return $tickets;
    }

    private function codigoTicket(string $casoId): string
    {
        return 'EVAL-RAG-'.Str::after($casoId, 'EVAL-');
    }

    private function resolverRunId(?string $runId): string
    {
        $runId = $runId !== null && trim($runId) !== ''
            ? trim($runId)
            : now()->format('Ymd-His').'-'.bin2hex(random_bytes(3));

        if (! preg_match('/^[A-Za-z0-9._-]+$/', $runId)) {
            throw new RuntimeException('El identificador de ejecución solo admite letras, números, punto, guion y guion bajo.');
        }

        return $runId;
    }

    private function resolverDirectorio(?string $directorioSalida, string $runId): string
    {
        $dir = $directorioSalida !== null && trim($directorioSalida) !== ''
            ? trim($directorioSalida)
            : storage_path('app/private/experimentos/rag/'.$runId);

        $esAbsoluto = str_starts_with($dir, '/')
            || str_starts_with($dir, '\\\\')
            || preg_match('/^[A-Za-z]:[\\\\\/]/', $dir) === 1;

        return $esAbsoluto ? $dir : base_path($dir);
    }

    /**
     * @param  array<string, mixed>  $caso
     * @param  list<string>  $codigosCorpus
     * @return array<string, mixed>
     */
    private function ejecutarCaso(
        array $caso,
        Ticket $ticket,
        Usuario $evaluador,
        MetodoIa $metodo,
        int $repeticion,
        int $intentosMaximos,
        int $esperaMs,
        string $runId,
        array $codigosCorpus,
    ): array {
        $intentosPermitidos = $metodo->usaLlm() ? $intentosMaximos : 1;
        $historial = [];
        $evaluacion = null;
        $intento = 0;

        while ($intento < $intentosPermitidos) {
            $intento++;

            $evaluacion = $this->asistente->generar(
                $ticket,
                $evaluador,
                $metodo,
                esDatoSintetico: true,
                incluirClasificacionActual: false,
            );

            $parametros = $evaluacion->parametros ?? [];
            $parametros['experimento'] = [
                'run_id' => $runId,
                'caso_id' => $caso['id'],
                'metodo' => $metodo->value,
                'repeticion' => $repeticion,
                'intento' => $intento,
                'intentos_maximos' => $intentosPermitidos,
                'prompt_ciego' => true,
                'corpus_version' => DatasetEvaluacionRag::VERSION_CORPUS,
            ];
            $evaluacion->forceFill(['parametros' => $parametros])->save();

            $historial[] = [
                'intento' => $intento,
                'id_evaluacion_rag' => (int) $evaluacion->id_evaluacion_rag,
                'estado' => $evaluacion->estado,
                'error_mensaje' => $evaluacion->error_mensaje,
            ];

            if ($evaluacion->estado === 'exitosa') {
                break;
            }

            if ($intento < $intentosPermitidos && $esperaMs > 0) {
                $this->esperar($esperaMs * $intento);
            }
        }

        /** @var EvaluacionRag $evaluacion */
        $evaluacion->loadMissing('fuentes.articulo');

        $fuentesDetalle = $evaluacion->fuentes
            ->map(fn ($fuente): array => [
                'codigo_articulo' => $fuente->articulo?->codigo_articulo,
                'posicion' => (int) $fuente->posicion,
                'score' => $fuente->score,
            ])
            ->values()
            ->all();

        $fuentes = array_values(array_filter(array_column($fuentesDetalle, 'codigo_articulo')));
        $ultimoIntento = end($historial) ?: [];

        return [
            'run_id' => $runId,
            'caso_id' => $caso['id'],
            'metodo' => $metodo->value,
            'repeticion' => $repeticion,
            'intento' => $intento,
            'intentos_realizados' => count($historial),
            'intentos_historial' => $historial,
            'id_evaluacion_rag' => (int) $evaluacion->id_evaluacion_rag,
            'estado' => $evaluacion->estado,
            'error_mensaje' => $evaluacion->error_mensaje,
            'servicio_esperado' => $caso['servicio_codigo'],
            'categoria_esperada' => $caso['categoria_esperada'],
            'prioridad_esperada' => $caso['prioridad_esperada'],
            'dificultad' => $caso['dificultad'],
            'servicio_sugerido' => $evaluacion->servicio_sugerido,
            'categoria_sugerida' => $evaluacion->categoria_sugerida,
            'prioridad_sugerida' => $evaluacion->prioridad_sugerida,
            'confianza' => $evaluacion->confianza,
            'tiempo_procesamiento_ms' => (int) $evaluacion->tiempo_procesamiento_ms,
            'tokens_entrada' => $evaluacion->tokens_entrada,
            'tokens_salida' => $evaluacion->tokens_salida,
            'proveedor' => $evaluacion->proveedor,
            'modelo_utilizado' => $evaluacion->modelo_utilizado,
            'fuentes' => $fuentes,
            'fuentes_detalle' => $fuentesDetalle,
            'articulos_relevantes' => array_values($caso['articulos_relevantes']),
            'puntos_clave' => array_values($caso['puntos_clave']),
            'posible_causa' => $evaluacion->posible_causa,
            'solucion_recomendada' => $evaluacion->solucion_recomendada,
            'articulos_relevantes_corpus' => array_values(array_intersect($fuentes, $caso['articulos_relevantes'])),
            'articulos_fuera_corpus' => array_values(array_diff($fuentes, $codigosCorpus)),
            'ultimo_intento' => $ultimoIntento,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $resultados
     */
    private function escribirCsv(string $ruta, array $resultados): void
    {
        $handle = fopen($ruta, 'wb');

        if ($handle === false) {
            throw new RuntimeException("No se pudo abrir el archivo CSV para escritura: {$ruta}");
        }

        try {
            fputcsv($handle, self::COLUMNAS_CSV, ',', '"', '\\', "\n");

            foreach ($resultados as $fila) {
                $registro = [];

                foreach (self::COLUMNAS_CSV as $columna) {
                    $valor = $fila[$columna] ?? null;

                    $registro[] = match (true) {
                        is_array($valor) => $columna === 'fuentes_detalle'
                            ? json_encode($valor, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                            : implode('|', array_map('strval', $valor)),
                        is_bool($valor) => $valor ? '1' : '0',
                        $valor === null => '',
                        default => (string) $valor,
                    };
                }

                fputcsv($handle, $registro, ',', '"', '\\', "\n");
            }
        } finally {
            fclose($handle);
        }
    }

    private function esperar(int $milisegundos): void
    {
        if ($milisegundos > 0) {
            usleep($milisegundos * 1000);
        }
    }
}
