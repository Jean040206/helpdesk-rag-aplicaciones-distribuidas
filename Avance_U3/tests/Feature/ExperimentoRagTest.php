<?php

namespace Tests\Feature;

use App\Enums\MetodoIa;
use App\Models\BaseConocimiento;
use App\Models\EvaluacionRag;
use App\Models\Ticket;
use Database\Seeders\EvaluacionRagSeeder;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Concerns\ResetsTruncatedDatabase;
use Tests\TestCase;

class ExperimentoRagTest extends TestCase
{
    use DatabaseTruncation, ResetsTruncatedDatabase;

    protected $seed = true;

    /** @var list<string> */
    private array $directoriosTemporales = [];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.gemini.key' => 'clave-de-prueba',
            'services.gemini.model' => 'gemini-4-hydrogen',
            'services.gemini.fallback_model' => 'gemini-helium',
            'services.gemini.temperature' => 0.2,
            'services.gemini.max_output_tokens' => 2048,
        ]);

        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        foreach ($this->directoriosTemporales as $directorio) {
            File::deleteDirectory($directorio);
        }

        parent::tearDown();
    }

    public function test_runner_executes_methods_exports_json_and_csv_and_persists_experiment_metadata(): void
    {
        $this->usarSoloCorpusEvaluacion();
        $this->fakeGeminiSuccess();

        $salida = $this->directorioTemporal();

        $codigo = Artisan::call('rag:experiment', [
            '--metodo' => ['Asistente_RAG', 'LLM_Sin_Contexto', 'Recuperacion_KB'],
            '--casos' => 'EVAL-001,EVAL-002',
            '--intentos' => 1,
            '--espera-ms' => 0,
            '--pausa-ms' => 0,
            '--repeticiones' => 1,
            '--run-id' => 'test-run',
            '--salida' => $salida,
        ]);

        $this->assertSame(0, $codigo, Artisan::output());

        $rutaJson = $salida.DIRECTORY_SEPARATOR.'resultados.json';
        $rutaCsv = $salida.DIRECTORY_SEPARATOR.'resultados.csv';
        $this->assertFileExists($rutaJson);
        $this->assertFileExists($rutaCsv);

        $manifest = json_decode((string) file_get_contents($rutaJson), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('test-run', $manifest['run_id']);
        $this->assertSame(2, $manifest['dataset']['casos_ejecutados']);
        $this->assertSame(['EVAL-001', 'EVAL-002'], $manifest['dataset']['casos_ids']);
        $this->assertTrue($manifest['configuracion']['prompt_ciego']);
        $this->assertSame(['Asistente_RAG', 'LLM_Sin_Contexto', 'Recuperacion_KB'], $manifest['configuracion']['metodos']);
        $this->assertCount(6, $manifest['resultados']);
        $this->assertSame(6, $manifest['resumen']['total_ejecuciones']);

        foreach ($manifest['resumen']['por_metodo'] as $resumen) {
            $this->assertSame(2, $resumen['total']);
            $this->assertSame(2, $resumen['exitosas']);
            $this->assertSame(0, $resumen['errores']);
        }

        $handle = fopen($rutaCsv, 'rb');
        $this->assertNotFalse($handle);
        $encabezado = fgetcsv($handle, 0, ',', '"', '\\');
        $registrosCsv = 0;

        while (fgetcsv($handle, 0, ',', '"', '\\') !== false) {
            $registrosCsv++;
        }

        fclose($handle);
        $this->assertSame('run_id', $encabezado[0] ?? null);
        $this->assertSame('caso_id', $encabezado[1] ?? null);
        $this->assertSame('metodo', $encabezado[2] ?? null);
        $this->assertSame(6, $registrosCsv);

        $porMetodo = collect($manifest['resultados'])->groupBy('metodo');

        $rag = $porMetodo['Asistente_RAG']->keyBy('caso_id');
        $sinContexto = $porMetodo['LLM_Sin_Contexto']->keyBy('caso_id');
        $soloKb = $porMetodo['Recuperacion_KB']->keyBy('caso_id');

        $this->assertSame('KB-EVAL-001', $rag['EVAL-001']['fuentes'][0]);
        $this->assertContains('KB-EVAL-001', $rag['EVAL-001']['fuentes']);
        $this->assertLessThanOrEqual(5, count($rag['EVAL-001']['fuentes']));
        $this->assertSame([], $sinContexto['EVAL-001']['fuentes']);
        $this->assertSame(150, $sinContexto['EVAL-001']['tokens_entrada']);
        $this->assertGreaterThanOrEqual(1, count($soloKb['EVAL-001']['fuentes']));
        $this->assertNull($soloKb['EVAL-001']['modelo_utilizado']);
        $this->assertSame('Asistente_RAG', $rag['EVAL-001']['metodo']);
        $this->assertSame('exitosa', $rag['EVAL-001']['estado']);

        $this->assertSame(6, EvaluacionRag::count());
        $this->assertSame(2, EvaluacionRag::where('metodo_ia', MetodoIa::AsistenteRag->value)->count());
        $this->assertSame(2, EvaluacionRag::where('metodo_ia', MetodoIa::LlmSinContexto->value)->count());
        $this->assertSame(2, EvaluacionRag::where('metodo_ia', MetodoIa::RecuperacionKb->value)->count());
        $this->assertSame(6, EvaluacionRag::where('es_dato_sintetico', true)->count());

        $evaluacionRag = EvaluacionRag::where('metodo_ia', 'Asistente_RAG')
            ->whereHas('ticket', fn ($query) => $query->where('codigo_ticket', 'EVAL-RAG-001'))
            ->firstOrFail();

        $this->assertSame('test-run', $evaluacionRag->parametros['experimento']['run_id']);
        $this->assertSame('EVAL-001', $evaluacionRag->parametros['experimento']['caso_id']);
        $this->assertSame(1, $evaluacionRag->parametros['experimento']['intento']);
        $this->assertTrue($evaluacionRag->parametros['experimento']['prompt_ciego']);
        $this->assertFalse($evaluacionRag->parametros['clasificacion_actual_en_prompt']);
        $this->assertStringNotContainsString('Servicio actual:', (string) $evaluacionRag->prompt_enviado);
        $this->assertStringNotContainsString('Categoría actual:', (string) $evaluacionRag->prompt_enviado);
        $this->assertStringNotContainsString('Prioridad actual:', (string) $evaluacionRag->prompt_enviado);
        $this->assertStringContainsString('CATÁLOGO DE REFERENCIA', (string) $evaluacionRag->prompt_enviado);
        $this->assertStringContainsString('ARTÍCULOS RECUPERADOS', (string) $evaluacionRag->prompt_enviado);

        $evaluacionSinContexto = EvaluacionRag::where('metodo_ia', 'LLM_Sin_Contexto')
            ->whereHas('ticket', fn ($query) => $query->where('codigo_ticket', 'EVAL-RAG-001'))
            ->firstOrFail();

        $this->assertFalse($evaluacionSinContexto->parametros['clasificacion_actual_en_prompt']);
        $this->assertStringNotContainsString('Servicio actual:', (string) $evaluacionSinContexto->prompt_enviado);
        $this->assertStringNotContainsString('ARTÍCULOS RECUPERADOS', (string) $evaluacionSinContexto->prompt_enviado);
        $this->assertSame(0, $evaluacionSinContexto->fuentes()->count());

        $ticket = Ticket::where('codigo_ticket', 'EVAL-RAG-001')->firstOrFail();
        $this->assertSame('Sistemas Institucionales', $ticket->servicio->nombre);
        $this->assertSame('Acceso y Credenciales Incorrectas', $ticket->categoria->nombre);

        Http::assertSentCount(4);
        Http::assertSent(fn (ClientRequest $request): bool => str_contains(
            $request['contents'][0]['parts'][0]['text'],
            'TICKET'
        ));
    }

    public function test_runner_retries_llm_errors_and_exports_the_final_attempt(): void
    {
        $this->usarSoloCorpusEvaluacion();

        $exito = $this->respuestaGeminiExitosa();
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::sequence()
                ->push(['error' => ['message' => 'fallo temporal de prueba']], 500)
                ->push($exito, 200),
        ]);

        $salida = $this->directorioTemporal();

        $codigo = Artisan::call('rag:experiment', [
            '--metodo' => 'LLM_Sin_Contexto',
            '--casos' => 'EVAL-006',
            '--intentos' => 2,
            '--espera-ms' => 0,
            '--pausa-ms' => 0,
            '--run-id' => 'test-retry',
            '--salida' => $salida,
        ]);

        $this->assertSame(0, $codigo, Artisan::output());

        $manifest = json_decode((string) file_get_contents($salida.DIRECTORY_SEPARATOR.'resultados.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->assertCount(1, $manifest['resultados']);

        $fila = $manifest['resultados'][0];
        $this->assertSame('exitosa', $fila['estado']);
        $this->assertSame(2, $fila['intentos_realizados']);
        $this->assertCount(2, $fila['intentos_historial']);
        $this->assertSame('error', $fila['intentos_historial'][0]['estado']);
        $this->assertSame('exitosa', $fila['intentos_historial'][1]['estado']);
        $this->assertSame($fila['id_evaluacion_rag'], $fila['intentos_historial'][1]['id_evaluacion_rag']);
        $this->assertStringContainsString('HTTP 500', (string) $fila['intentos_historial'][0]['error_mensaje']);

        $this->assertSame(2, EvaluacionRag::count());
        $this->assertSame(1, EvaluacionRag::where('estado', 'error')->count());
        $this->assertSame(1, EvaluacionRag::where('estado', 'exitosa')->count());
        $this->assertSame(2, (int) EvaluacionRag::max('parametros->experimento->intento'));
        Http::assertSentCount(2);
    }

    public function test_runner_requires_the_evaluation_corpus_and_rejects_mixed_corpus_by_default(): void
    {
        $salida = $this->directorioTemporal();

        $codigo = Artisan::call('rag:experiment', [
            '--metodo' => 'Recuperacion_KB',
            '--casos' => 'EVAL-001',
            '--pausa-ms' => 0,
            '--salida' => $salida,
        ]);

        $this->assertSame(1, $codigo);
        $this->assertStringContainsString('Faltan artículos del corpus de evaluación', Artisan::output());

        $this->seed(EvaluacionRagSeeder::class);

        $codigo = Artisan::call('rag:experiment', [
            '--metodo' => 'Recuperacion_KB',
            '--casos' => 'EVAL-001',
            '--pausa-ms' => 0,
            '--salida' => $salida,
        ]);

        $this->assertSame(1, $codigo);
        $this->assertStringContainsString('artículos fuera del corpus de evaluación', Artisan::output());

        $codigo = Artisan::call('rag:experiment', [
            '--metodo' => 'Recuperacion_KB',
            '--casos' => 'EVAL-001',
            '--pausa-ms' => 0,
            '--permitir-corpus-mixto' => true,
            '--run-id' => 'test-mixto',
            '--salida' => $salida,
        ]);

        $this->assertSame(0, $codigo, Artisan::output());
        $this->assertFileExists($salida.DIRECTORY_SEPARATOR.'resultados.json');
        $this->assertSame(1, EvaluacionRag::count());
        $this->assertSame('Recuperacion_KB', EvaluacionRag::firstOrFail()->metodo_ia);
    }

    public function test_command_rejects_unknown_method_and_unknown_case(): void
    {
        $codigo = Artisan::call('rag:experiment', ['--metodo' => 'Inexistente']);
        $this->assertSame(1, $codigo);
        $this->assertStringContainsString('Método no válido', Artisan::output());

        $codigo = Artisan::call('rag:experiment', [
            '--metodo' => 'Recuperacion_KB',
            '--casos' => 'EVAL-999',
        ]);
        $this->assertSame(1, $codigo);
        $this->assertStringContainsString('EVAL-999', Artisan::output());
    }

    private function usarSoloCorpusEvaluacion(): void
    {
        BaseConocimiento::query()->delete();
        $this->seed(EvaluacionRagSeeder::class);
        $this->assertSame(18, BaseConocimiento::count());
    }

    private function directorioTemporal(): string
    {
        $directorio = storage_path('framework/testing/rag-exp-'.Str::lower(Str::random(10)));
        $this->directoriosTemporales[] = $directorio;

        return $directorio;
    }

    private function fakeGeminiSuccess(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response($this->respuestaGeminiExitosa(), 200),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function respuestaGeminiExitosa(): array
    {
        return [
            'candidates' => [[
                'content' => [
                    'parts' => [[
                        'text' => json_encode([
                            'categoria_sugerida' => 'Acceso y Credenciales Incorrectas',
                            'prioridad_sugerida' => 'Alta',
                            'servicio_sugerido' => 'Sistemas Institucionales',
                            'posible_causa' => 'Cuenta bloqueada por intentos fallidos.',
                            'solucion_recomendada' => '1. Reiniciar el contador de intentos. 2. Generar contraseña temporal.',
                            'confianza' => 88.5,
                            'articulos_relevantes' => [],
                        ], JSON_UNESCAPED_UNICODE),
                    ]],
                ],
                'finishReason' => 'STOP',
            ]],
            'usageMetadata' => [
                'promptTokenCount' => 150,
                'candidatesTokenCount' => 80,
            ],
            'modelVersion' => 'gemini-4-hydrogen',
        ];
    }
}
