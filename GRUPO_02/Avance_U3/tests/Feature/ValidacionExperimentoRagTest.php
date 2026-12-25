<?php

namespace Tests\Feature;

use App\Models\BaseConocimiento;
use Database\Seeders\EvaluacionRagSeeder;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Concerns\ResetsTruncatedDatabase;
use Tests\TestCase;

class ValidacionExperimentoRagTest extends TestCase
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

    public function test_valida_una_ejecucion_completa_y_guarda_el_reporte(): void
    {
        $this->usarSoloCorpusEvaluacion();
        $this->fakeGeminiSuccess();
        $salida = $this->ejecutarExperimentoCompleto();
        $this->generarMetricas($salida);

        $codigo = Artisan::call('rag:validar', [
            'archivo' => $salida,
            '--estricto' => true,
            '--guardar' => true,
        ]);

        $this->assertSame(0, $codigo, Artisan::output());
        $this->assertFileExists($salida.DIRECTORY_SEPARATOR.'validacion.json');

        $reporte = json_decode((string) file_get_contents($salida.DIRECTORY_SEPARATOR.'validacion.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->assertTrue($reporte['valido']);
        $this->assertTrue($reporte['estricto']);
        $this->assertSame('validacion-completa', $reporte['run_id']);
        $this->assertSame(6, $reporte['conteos']['esperadas']);
        $this->assertSame(6, $reporte['conteos']['observadas']);
        $this->assertSame(6, $reporte['conteos']['exitosas']);
        $this->assertSame(0, $reporte['conteos']['con_error']);
        $this->assertSame([], $reporte['errores']);
        $this->assertSame([], $reporte['advertencias']);

        foreach ($reporte['verificaciones'] as $verificacion) {
            $this->assertSame('ok', $verificacion['estado'], $verificacion['nombre']);
        }

        $this->assertSame([
            ['nombre' => 'dataset_versionado_y_manifiesto'],
            ['nombre' => 'combinaciones_esperadas'],
            ['nombre' => 'integridad_de_filas'],
            ['nombre' => 'resumen_manifiesto'],
            ['nombre' => 'csv_coherente'],
            ['nombre' => 'metricas_coherentes'],
        ], array_map(fn (array $v): array => ['nombre' => $v['nombre']], $reporte['verificaciones']));

        $this->assertNull($reporte['metricas']['LLM_Sin_Contexto']['precision_at_5']);
        $this->assertNotNull($reporte['metricas']['Asistente_RAG']['precision_at_5']);
        $this->assertNotNull($reporte['metricas']['Recuperacion_KB']['precision_at_5']);
        $this->assertSame(2, $reporte['metricas']['Asistente_RAG']['total']);
    }

    public function test_detecta_filas_faltantes_y_combinaciones_duplicadas(): void
    {
        $this->usarSoloCorpusEvaluacion();
        $this->fakeGeminiSuccess();
        $salida = $this->ejecutarExperimentoCompleto();
        $rutaJson = $salida.DIRECTORY_SEPARATOR.'resultados.json';
        $manifest = json_decode((string) file_get_contents($rutaJson), true, 512, JSON_THROW_ON_ERROR);

        $manifest['resultados'][count($manifest['resultados']) - 1] = $manifest['resultados'][0];
        File::put($rutaJson, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        $codigo = Artisan::call('rag:validar', ['archivo' => $rutaJson]);
        $salidaComando = Artisan::output();

        $this->assertSame(1, $codigo, $salidaComando);
        $this->assertStringContainsString('Faltan 1 combinaciones caso/método/repetición', $salidaComando);
        $this->assertStringContainsString('combinaciones caso/método/repetición duplicadas', $salidaComando);
    }

    public function test_detecta_inconsistencias_en_el_csv(): void
    {
        $this->usarSoloCorpusEvaluacion();
        $this->fakeGeminiSuccess();
        $salida = $this->ejecutarExperimentoCompleto();
        $rutaCsv = $salida.DIRECTORY_SEPARATOR.'resultados.csv';
        $contenido = (string) file_get_contents($rutaCsv);
        $modificado = preg_replace('/,exitosa,/', ',error,', $contenido, 1);
        $this->assertNotSame($contenido, $modificado);
        File::put($rutaCsv, (string) $modificado);

        $codigo = Artisan::call('rag:validar', ['archivo' => $salida]);
        $salidaComando = Artisan::output();

        $this->assertSame(1, $codigo, $salidaComando);
        $this->assertStringContainsString('resultados.csv difiere', $salidaComando);
        $this->assertStringContainsString('columna «estado»', $salidaComando);
    }

    public function test_metricas_ausentes_es_advertencia_o_error_en_modo_estricto(): void
    {
        $this->usarSoloCorpusEvaluacion();
        $this->fakeGeminiSuccess();
        $salida = $this->ejecutarExperimentoCompleto();

        $codigo = Artisan::call('rag:validar', ['archivo' => $salida]);
        $salidaComando = Artisan::output();

        $this->assertSame(0, $codigo, $salidaComando);
        $this->assertStringContainsString('Advertencia: No existe metricas.json', $salidaComando);
        $this->assertStringContainsString('Validación superada', $salidaComando);

        $codigo = Artisan::call('rag:validar', ['archivo' => $salida, '--estricto' => true]);
        $salidaComando = Artisan::output();

        $this->assertSame(1, $codigo, $salidaComando);
        $this->assertStringContainsString('No existe metricas.json', $salidaComando);
    }

    public function test_detecta_metricas_alteradas_contra_el_recalculo(): void
    {
        $this->usarSoloCorpusEvaluacion();
        $this->fakeGeminiSuccess();
        $salida = $this->ejecutarExperimentoCompleto();
        $this->generarMetricas($salida);

        $rutaMetricas = $salida.DIRECTORY_SEPARATOR.'metricas.json';
        $metricas = json_decode((string) file_get_contents($rutaMetricas), true, 512, JSON_THROW_ON_ERROR);
        $metricas['resumen']['por_metodo'][0]['exitosas'] = 99;
        File::put($rutaMetricas, json_encode($metricas, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        $codigo = Artisan::call('rag:validar', ['archivo' => $salida, '--estricto' => true]);
        $salidaComando = Artisan::output();

        $this->assertSame(1, $codigo, $salidaComando);
        $this->assertStringContainsString('metricas.json no coincide con el recálculo en «resumen»', $salidaComando);
    }

    public function test_detecta_etiquetas_alteradas_y_fuentes_fuera_del_corpus(): void
    {
        $this->usarSoloCorpusEvaluacion();
        $this->fakeGeminiSuccess();
        $salida = $this->ejecutarExperimentoCompleto();
        $rutaJson = $salida.DIRECTORY_SEPARATOR.'resultados.json';
        $manifest = json_decode((string) file_get_contents($rutaJson), true, 512, JSON_THROW_ON_ERROR);

        $manifest['resultados'][0]['categoria_esperada'] = 'Categoría ajena';
        $manifest['resultados'][0]['fuentes'] = ['KB-2026-001'];
        File::put($rutaJson, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        $codigo = Artisan::call('rag:validar', ['archivo' => $rutaJson]);
        $salidaComando = Artisan::output();

        $this->assertSame(1, $codigo, $salidaComando);
        $this->assertStringContainsString('categoria_esperada no coincide con el dataset versionado', $salidaComando);
        $this->assertStringContainsString('fuentes contiene artículos fuera del corpus de evaluación', $salidaComando);
    }

    public function test_las_filas_con_error_cuentan_en_el_denominador_y_pasan_la_validacion(): void
    {
        $this->usarSoloCorpusEvaluacion();
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'error' => ['message' => 'fallo temporal controlado de prueba'],
            ], 500),
        ]);

        $salida = $this->directorioTemporal();
        $codigo = Artisan::call('rag:experiment', [
            '--metodo' => 'LLM_Sin_Contexto',
            '--casos' => 'EVAL-001',
            '--intentos' => 2,
            '--espera-ms' => 0,
            '--pausa-ms' => 0,
            '--run-id' => 'validacion-con-error',
            '--salida' => $salida,
        ]);

        $this->assertSame(0, $codigo, Artisan::output());
        $this->generarMetricas($salida);

        $codigo = Artisan::call('rag:validar', [
            'archivo' => $salida,
            '--estricto' => true,
            '--guardar' => true,
        ]);

        $this->assertSame(0, $codigo, Artisan::output());

        $reporte = json_decode((string) file_get_contents($salida.DIRECTORY_SEPARATOR.'validacion.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->assertTrue($reporte['valido']);
        $this->assertSame(1, $reporte['conteos']['esperadas']);
        $this->assertSame(1, $reporte['conteos']['observadas']);
        $this->assertSame(0, $reporte['conteos']['exitosas']);
        $this->assertSame(1, $reporte['conteos']['con_error']);
        $this->assertSame(0, $reporte['metricas']['LLM_Sin_Contexto']['tasa_exito']);
        $this->assertSame(0, $reporte['metricas']['LLM_Sin_Contexto']['accuracy_categoria']);
        $this->assertNull($reporte['metricas']['LLM_Sin_Contexto']['precision_at_5']);
    }

    private function ejecutarExperimentoCompleto(): string
    {
        $salida = $this->directorioTemporal();

        $codigo = Artisan::call('rag:experiment', [
            '--metodo' => ['Asistente_RAG', 'LLM_Sin_Contexto', 'Recuperacion_KB'],
            '--casos' => 'EVAL-001,EVAL-002',
            '--intentos' => 1,
            '--espera-ms' => 0,
            '--pausa-ms' => 0,
            '--repeticiones' => 1,
            '--run-id' => 'validacion-completa',
            '--salida' => $salida,
        ]);

        $this->assertSame(0, $codigo, Artisan::output());

        return $salida;
    }

    private function generarMetricas(string $salida): void
    {
        $codigo = Artisan::call('rag:metrics', [
            'archivo' => $salida.DIRECTORY_SEPARATOR.'resultados.json',
        ]);

        $this->assertSame(0, $codigo, Artisan::output());
    }

    private function usarSoloCorpusEvaluacion(): void
    {
        BaseConocimiento::query()->delete();
        $this->seed(EvaluacionRagSeeder::class);
        $this->assertSame(18, BaseConocimiento::count());
    }

    private function directorioTemporal(): string
    {
        $directorio = storage_path('framework/testing/rag-val-'.Str::lower(Str::random(10)));
        $this->directoriosTemporales[] = $directorio;

        return $directorio;
    }

    private function fakeGeminiSuccess(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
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
            ], 200),
        ]);
    }
}
