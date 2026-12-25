<?php

namespace Tests\Feature;

use App\Services\Rag\Evaluacion\MetricasRagService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

class MetricasRagTest extends TestCase
{
    /** @var list<string> */
    private array $archivosTemporales = [];

    protected function tearDown(): void
    {
        foreach ($this->archivosTemporales as $ruta) {
            if (is_dir($ruta)) {
                File::deleteDirectory($ruta);
            } elseif (is_file($ruta)) {
                @unlink($ruta);
            }
        }

        parent::tearDown();
    }

    public function test_metrics_service_computes_classification_retrieval_latency_tokens_and_errors(): void
    {
        $metricas = app(MetricasRagService::class)->calcular($this->manifest(), 'resultados.json');

        $this->assertSame('run-prueba', $metricas['run_id']);
        $this->assertSame(5, $metricas['resumen']['total_ejecuciones']);
        $this->assertSame(['Asistente_RAG', 'LLM_Sin_Contexto', 'Recuperacion_KB'], $metricas['resumen']['metodos']);

        $rag = $metricas['resumen']['por_metodo']['Asistente_RAG'];

        $this->assertSame(3, $rag['total']);
        $this->assertSame(2, $rag['exitosas']);
        $this->assertSame(1, $rag['errores']);
        $this->assertSame(0.6667, $rag['tasa_exito']);
        $this->assertSame(0.3333, $rag['tasa_error']);

        $this->assertSame(0.6667, $rag['clasificacion']['accuracy_servicio']);
        $this->assertSame(0.3333, $rag['clasificacion']['accuracy_categoria']);
        $this->assertSame(0.6667, $rag['clasificacion']['accuracy_prioridad']);
        $this->assertSame(0.3333, $rag['clasificacion']['macro_precision_categoria']);
        $this->assertSame(0.3333, $rag['clasificacion']['macro_recall_categoria']);
        $this->assertSame(0.3333, $rag['clasificacion']['macro_f1_categoria']);

        $f1 = $rag['clasificacion']['f1_por_categoria'];
        $this->assertSame(1.0, $f1['Acceso y Credenciales Incorrectas']['f1']);
        $this->assertSame(0.0, $f1['Sincronización y Bloqueo de Correo']['f1']);
        $this->assertSame(0.0, $f1['Falla de Hardware / No Enciende']['f1']);
        $this->assertSame(1, $f1['Sincronización y Bloqueo de Correo']['fn']);

        $dificultad = $rag['clasificacion']['accuracy_por_dificultad'];
        $this->assertSame(2, $dificultad['facil']['total']);
        $this->assertSame(0.5, $dificultad['facil']['accuracy_categoria']);
        $this->assertSame(0.0, $dificultad['media']['accuracy_categoria']);

        $this->assertTrue($rag['recuperacion']['aplica']);
        $this->assertSame(5, $rag['recuperacion']['k']);
        $this->assertSame(0.1333, $rag['recuperacion']['precision_at_5']);
        $this->assertSame(0.5, $rag['recuperacion']['recall_at_5']);
        $this->assertSame(0.5, $rag['recuperacion']['mrr']);
        $this->assertSame(0.3333, $rag['recuperacion']['hit_at_1']);
        $this->assertSame(0.6667, $rag['recuperacion']['hit_at_5']);

        $this->assertSame(200.0, $rag['latencia_ms']['media']);
        $this->assertSame(200.0, $rag['latencia_ms']['mediana']);
        $this->assertSame(300.0, $rag['latencia_ms']['p95']);
        $this->assertSame(100.0, $rag['latencia_ms']['min']);
        $this->assertSame(300.0, $rag['latencia_ms']['max']);

        $this->assertSame(300, $rag['tokens']['entrada_total']);
        $this->assertSame(150, $rag['tokens']['salida_total']);
        $this->assertSame(150.0, $rag['tokens']['entrada_promedio']);
        $this->assertSame(75.0, $rag['tokens']['salida_promedio']);
        $this->assertSame(2, $rag['tokens']['filas_con_tokens']);
        $this->assertSame(85.0, $rag['confianza_promedio']);
        $this->assertSame(['gemini-4-hydrogen', 'gemini-helium'], $rag['modelos']);

        $sinContexto = $metricas['resumen']['por_metodo']['LLM_Sin_Contexto'];
        $this->assertSame(1, $sinContexto['total']);
        $this->assertSame(1.0, $sinContexto['clasificacion']['accuracy_categoria']);
        $this->assertSame(1.0, $sinContexto['clasificacion']['macro_f1_categoria']);
        $this->assertFalse($sinContexto['recuperacion']['aplica']);
        $this->assertNull($sinContexto['recuperacion']['precision_at_5']);
        $this->assertNull($sinContexto['recuperacion']['recall_at_5']);
        $this->assertNull($sinContexto['recuperacion']['mrr']);
        $this->assertSame(80, $sinContexto['tokens']['entrada_total']);
        $this->assertSame(70.0, $sinContexto['confianza_promedio']);

        $soloKb = $metricas['resumen']['por_metodo']['Recuperacion_KB'];
        $this->assertSame(1.0, $soloKb['clasificacion']['accuracy_servicio']);
        $this->assertSame(1.0, $soloKb['clasificacion']['accuracy_categoria']);
        $this->assertSame(0.0, $soloKb['clasificacion']['accuracy_prioridad']);
        $this->assertSame(1.0, $soloKb['clasificacion']['macro_f1_categoria']);
        $this->assertTrue($soloKb['recuperacion']['aplica']);
        $this->assertSame(0.2, $soloKb['recuperacion']['precision_at_5']);
        $this->assertSame(1.0, $soloKb['recuperacion']['recall_at_5']);
        $this->assertSame(1.0, $soloKb['recuperacion']['mrr']);
        $this->assertSame(0, $soloKb['tokens']['entrada_total']);
        $this->assertNull($soloKb['tokens']['entrada_promedio']);
        $this->assertNull($soloKb['confianza_promedio']);
    }

    public function test_command_writes_metrics_json_and_prints_tables(): void
    {
        $directorio = $this->directorioTemporal();
        $archivo = $directorio.DIRECTORY_SEPARATOR.'resultados.json';
        file_put_contents($archivo, json_encode($this->manifest(), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

        $codigo = Artisan::call('rag:metrics', ['archivo' => $directorio, '--salida' => $directorio]);
        $salida = Artisan::output();

        $this->assertSame(0, $codigo, $salida);
        $this->assertStringContainsString('Métricas del experimento RAG', $salida);
        $this->assertStringContainsString('Asistente_RAG', $salida);
        $this->assertStringContainsString('Macro F1', $salida);
        $this->assertStringContainsString('F1 por categoría', $salida);

        $rutaMetricas = $directorio.DIRECTORY_SEPARATOR.'metricas.json';
        $this->assertFileExists($rutaMetricas);
        $metricas = json_decode((string) file_get_contents($rutaMetricas), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(5, $metricas['resumen']['total_ejecuciones']);
        $this->assertSame(0.3333, $metricas['resumen']['por_metodo']['Asistente_RAG']['clasificacion']['macro_f1_categoria']);
    }

    public function test_command_supports_sin_guardar_and_reports_missing_or_invalid_files(): void
    {
        $directorio = $this->directorioTemporal();
        $archivo = $directorio.DIRECTORY_SEPARATOR.'resultados.json';
        file_put_contents($archivo, json_encode($this->manifest(), JSON_UNESCAPED_UNICODE));

        $codigo = Artisan::call('rag:metrics', ['archivo' => $archivo, '--sin-guardar' => true]);
        $this->assertSame(0, $codigo, Artisan::output());
        $this->assertFileDoesNotExist($directorio.DIRECTORY_SEPARATOR.'metricas.json');

        $codigo = Artisan::call('rag:metrics', ['archivo' => $directorio.DIRECTORY_SEPARATOR.'no-existe.json']);
        $this->assertSame(1, $codigo);
        $this->assertStringContainsString('No existe el archivo de resultados', Artisan::output());

        $invalido = $directorio.DIRECTORY_SEPARATOR.'invalido.json';
        file_put_contents($invalido, '{no es json');
        $codigo = Artisan::call('rag:metrics', ['archivo' => $invalido]);
        $this->assertSame(1, $codigo);
        $this->assertStringContainsString('JSON inválido', Artisan::output());
    }

    private function directorioTemporal(): string
    {
        $directorio = storage_path('framework/testing/rag-metrics-'.Str::lower(Str::random(10)));
        File::ensureDirectoryExists($directorio);
        $this->archivosTemporales[] = $directorio;

        return $directorio;
    }

    /**
     * @return array<string, mixed>
     */
    private function manifest(): array
    {
        return [
            'run_id' => 'run-prueba',
            'dataset' => ['version' => '1.0.0', 'corpus_version' => '1.0.0'],
            'configuracion' => ['metodos' => ['Asistente_RAG', 'LLM_Sin_Contexto', 'Recuperacion_KB'], 'prompt_ciego' => true],
            'resultados' => [
                [
                    'metodo' => 'Asistente_RAG',
                    'estado' => 'exitosa',
                    'servicio_esperado' => 'SRV-SIS',
                    'categoria_esperada' => 'Acceso y Credenciales Incorrectas',
                    'prioridad_esperada' => 'Alta',
                    'dificultad' => 'facil',
                    'servicio_sugerido' => 'Sistemas Institucionales',
                    'categoria_sugerida' => 'Acceso y Credenciales Incorrectas',
                    'prioridad_sugerida' => 'Alta',
                    'fuentes' => ['KB-EVAL-001', 'KB-EVAL-002'],
                    'articulos_relevantes' => ['KB-EVAL-001', 'KB-EVAL-003'],
                    'tiempo_procesamiento_ms' => 100,
                    'tokens_entrada' => 100,
                    'tokens_salida' => 50,
                    'confianza' => 90,
                    'modelo_utilizado' => 'gemini-4-hydrogen',
                ],
                [
                    'metodo' => 'Asistente_RAG',
                    'estado' => 'error',
                    'servicio_esperado' => 'SRV-COR',
                    'categoria_esperada' => 'Sincronización y Bloqueo de Correo',
                    'prioridad_esperada' => 'Media',
                    'dificultad' => 'media',
                    'servicio_sugerido' => null,
                    'categoria_sugerida' => null,
                    'prioridad_sugerida' => null,
                    'fuentes' => [],
                    'articulos_relevantes' => ['KB-EVAL-004'],
                    'tiempo_procesamiento_ms' => 200,
                    'tokens_entrada' => null,
                    'tokens_salida' => null,
                    'confianza' => null,
                    'modelo_utilizado' => 'gemini-4-hydrogen',
                ],
                [
                    'metodo' => 'Asistente_RAG',
                    'estado' => 'exitosa',
                    'servicio_esperado' => 'SRV-EQU',
                    'categoria_esperada' => 'Falla de Hardware / No Enciende',
                    'prioridad_esperada' => 'Alta',
                    'dificultad' => 'facil',
                    'servicio_sugerido' => 'Equipos Informáticos',
                    'categoria_sugerida' => 'Instalación o Error de Software',
                    'prioridad_sugerida' => 'Alta',
                    'fuentes' => ['KB-EVAL-014', 'KB-EVAL-010'],
                    'articulos_relevantes' => ['KB-EVAL-010'],
                    'tiempo_procesamiento_ms' => 300,
                    'tokens_entrada' => 200,
                    'tokens_salida' => 100,
                    'confianza' => 80,
                    'modelo_utilizado' => 'gemini-helium',
                ],
                [
                    'metodo' => 'LLM_Sin_Contexto',
                    'estado' => 'exitosa',
                    'servicio_esperado' => 'SRV-SIS',
                    'categoria_esperada' => 'Acceso y Credenciales Incorrectas',
                    'prioridad_esperada' => 'Alta',
                    'dificultad' => 'facil',
                    'servicio_sugerido' => 'Sistemas Institucionales',
                    'categoria_sugerida' => 'Acceso y Credenciales Incorrectas',
                    'prioridad_sugerida' => 'Alta',
                    'fuentes' => [],
                    'articulos_relevantes' => ['KB-EVAL-001'],
                    'tiempo_procesamiento_ms' => 50,
                    'tokens_entrada' => 80,
                    'tokens_salida' => 20,
                    'confianza' => 70,
                    'modelo_utilizado' => 'gemini-4-hydrogen',
                ],
                [
                    'metodo' => 'Recuperacion_KB',
                    'estado' => 'exitosa',
                    'servicio_esperado' => 'SRV-SW',
                    'categoria_esperada' => 'Instalación o Error de Software',
                    'prioridad_esperada' => 'Media',
                    'dificultad' => 'media',
                    'servicio_sugerido' => 'Software y Licencias',
                    'categoria_sugerida' => 'Instalación o Error de Software',
                    'prioridad_sugerida' => null,
                    'fuentes' => ['KB-EVAL-014'],
                    'articulos_relevantes' => ['KB-EVAL-014'],
                    'tiempo_procesamiento_ms' => 10,
                    'tokens_entrada' => null,
                    'tokens_salida' => null,
                    'confianza' => null,
                    'modelo_utilizado' => null,
                ],
            ],
        ];
    }
}
