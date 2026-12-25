<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

class PaqueteReproducibilidadRagTest extends TestCase
{
    /** @var list<string> */
    private array $directoriosTemporales = [];

    protected function tearDown(): void
    {
        foreach ($this->directoriosTemporales as $directorio) {
            File::deleteDirectory($directorio);
        }

        parent::tearDown();
    }

    public function test_command_builds_reproducibility_package_without_secrets_and_with_valid_manifest(): void
    {
        config(['services.gemini.key' => 'secreto-no-debe-salir']);
        $directorio = $this->directorioTemporal();
        File::ensureDirectoryExists($directorio.'/run');
        $archivo = $directorio.'/run/resultados.json';
        file_put_contents($archivo, json_encode($this->manifest(), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        file_put_contents($directorio.'/run/resultados.csv', "run_id,caso_id,metodo\nrepro-test,EVAL-001,Asistente_RAG\n");

        $salida = $directorio.'/paquete';
        $codigo = Artisan::call('rag:reproducibilidad', [
            '--resultados' => $archivo,
            '--salida' => $salida,
        ]);

        $consola = Artisan::output();
        $this->assertSame(0, $codigo, $consola);
        $this->assertStringContainsString('Paquete de reproducibilidad generado', $consola);
        $this->assertStringContainsString('Advertencia', $consola);

        foreach ([
            'README.md',
            'metadata.json',
            'config_snapshot.json',
            'MANIFEST_SHA256.txt',
            'dataset/casos_v1.json',
            'dataset/corpus_v1.json',
            'prompts/prompts.jsonl',
            'raw/evaluaciones.jsonl',
            'raw/resultados.json',
            'raw/resultados.csv',
            'resultados/metricas.json',
            'evaluacion_humana/cuadernillo_evaluacion.csv',
            'evaluacion_humana/mapa_metodos.csv',
        ] as $relativa) {
            $this->assertFileExists($salida.'/'.$relativa, "Falta {$relativa}");
        }

        $metadata = json_decode(File::get($salida.'/metadata.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('repro-test', $metadata['run_id']);
        $this->assertSame(3, $metadata['total_ejecuciones']);
        $this->assertSame(3, $metadata['evaluaciones_en_resultados']);
        $this->assertSame(0, $metadata['evaluaciones_en_bd']);
        $this->assertSame(0, $metadata['prompts_exportados']);
        $this->assertStringContainsString('No se encontraron en la base de datos', $metadata['advertencias'][0]);
        $this->assertSame('evaluacion_humana/cuadernillo_evaluacion.csv', $metadata['cuadernillo_humano']);

        $snapshot = json_decode(File::get($salida.'/config_snapshot.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('gemini-4-hydrogen', $snapshot['configuracion_entorno']['gemini_model']);
        $this->assertTrue($snapshot['configuracion_entorno']['gemini_api_key_presente']);
        $this->assertStringContainsString('no se incluye', mb_strtolower((string) $snapshot['nota']));
        $this->assertStringNotContainsString('secreto-no-debe-salir', File::get($salida.'/config_snapshot.json'));

        $hashes = [
            'casos_v1.json' => hash_file('sha256', base_path('database/data/evaluacion_rag/casos_v1.json')),
            'corpus_v1.json' => hash_file('sha256', base_path('database/data/evaluacion_rag/corpus_v1.json')),
        ];
        $this->assertSame($hashes, $snapshot['hashes_dataset']);

        $metricas = json_decode(File::get($salida.'/resultados/metricas.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(3, $metricas['resumen']['total_ejecuciones']);
        $this->assertArrayHasKey('Asistente_RAG', $metricas['resumen']['por_metodo']);
        $this->assertArrayHasKey('Recuperacion_KB', $metricas['resumen']['por_metodo']);

        $readme = File::get($salida.'/README.md');
        $this->assertStringContainsString('Paquete de reproducibilidad', $readme);
        $this->assertStringContainsString('rag:experiment', $readme);
        $this->assertStringContainsString('rag:evaluacion-humana', $readme);
        $this->assertStringContainsString($hashes['casos_v1.json'], $readme);
        $this->assertStringContainsString('No se encontraron en la base de datos', $readme);

        // Ningún archivo del paquete puede contener la clave de API.
        foreach (File::allFiles($salida) as $archivoPaquete) {
            $this->assertStringNotContainsString('secreto-no-debe-salir', File::get($archivoPaquete->getPathname()), $archivoPaquete->getRelativePathname());
        }

        // El manifiesto SHA-256 debe cubrir todos los archivos salvo sí mismo y coincidir con su hash.
        $lineas = file($salida.'/MANIFEST_SHA256.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $esperados = [];
        $iterador = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($salida, \FilesystemIterator::SKIP_DOTS));

        foreach ($iterador as $item) {
            if (! $item->isFile()) {
                continue;
            }

            $relativa = str_replace('\\', '/', substr($item->getPathname(), strlen($salida) + 1));

            if ($relativa !== 'MANIFEST_SHA256.txt') {
                $esperados[] = $relativa;
            }
        }

        sort($esperados);
        $declarados = [];

        foreach ($lineas as $linea) {
            [$hash, $relativa] = explode('  ', $linea, 2);
            $this->assertSame(hash_file('sha256', $salida.'/'.$relativa), $hash, $relativa);
            $declarados[] = $relativa;
        }

        $this->assertSame($esperados, $declarados);
    }

    public function test_command_rejects_missing_results_and_non_empty_output_directory(): void
    {
        $directorio = $this->directorioTemporal();
        $archivo = $directorio.'/resultados.json';
        file_put_contents($archivo, json_encode($this->manifest(), JSON_UNESCAPED_UNICODE));
        $salida = $directorio.'/paquete';
        File::ensureDirectoryExists($salida);
        file_put_contents($salida.'/ocupado.txt', 'x');

        $codigo = Artisan::call('rag:reproducibilidad', [
            '--resultados' => $archivo,
            '--salida' => $salida,
        ]);
        $this->assertSame(1, $codigo);
        $this->assertStringContainsString('no está vacío', Artisan::output());

        $codigo = Artisan::call('rag:reproducibilidad', [
            '--resultados' => $directorio.'/no-existe.json',
            '--salida' => $directorio.'/otro',
        ]);
        $this->assertSame(1, $codigo);
        $this->assertStringContainsString('No existe el archivo de resultados', Artisan::output());
    }

    private function directorioTemporal(): string
    {
        $directorio = storage_path('framework/testing/rag-repro-'.Str::lower(Str::random(10)));
        File::ensureDirectoryExists($directorio);
        $this->directoriosTemporales[] = $directorio;

        return $directorio;
    }

    /**
     * @return array<string, mixed>
     */
    private function manifest(): array
    {
        return [
            'run_id' => 'repro-test',
            'dataset' => ['version' => '1.0.0', 'corpus_version' => '1.0.0', 'casos_ejecutados' => 1],
            'configuracion' => ['metodos' => ['Asistente_RAG', 'LLM_Sin_Contexto', 'Recuperacion_KB'], 'prompt_ciego' => true],
            'resultados' => [
                [
                    'run_id' => 'repro-test',
                    'caso_id' => 'EVAL-001',
                    'metodo' => 'Asistente_RAG',
                    'repeticion' => 1,
                    'id_evaluacion_rag' => 99991,
                    'estado' => 'exitosa',
                    'servicio_esperado' => 'SRV-SIS',
                    'categoria_esperada' => 'Acceso y Credenciales Incorrectas',
                    'prioridad_esperada' => 'Alta',
                    'dificultad' => 'facil',
                    'servicio_sugerido' => 'Sistemas Institucionales',
                    'categoria_sugerida' => 'Acceso y Credenciales Incorrectas',
                    'prioridad_sugerida' => 'Alta',
                    'fuentes' => ['KB-EVAL-001'],
                    'articulos_relevantes' => ['KB-EVAL-001'],
                    'tiempo_procesamiento_ms' => 100,
                    'tokens_entrada' => 100,
                    'tokens_salida' => 50,
                    'confianza' => 90,
                    'modelo_utilizado' => 'gemini-helium',
                ],
                [
                    'run_id' => 'repro-test',
                    'caso_id' => 'EVAL-001',
                    'metodo' => 'LLM_Sin_Contexto',
                    'repeticion' => 1,
                    'id_evaluacion_rag' => 99992,
                    'estado' => 'exitosa',
                    'servicio_esperado' => 'SRV-SIS',
                    'categoria_esperada' => 'Acceso y Credenciales Incorrectas',
                    'prioridad_esperada' => 'Alta',
                    'dificultad' => 'facil',
                    'servicio_sugerido' => 'Sistemas Institucionales',
                    'categoria_sugerida' => 'Acceso y Credenciales Incorrectas',
                    'prioridad_sugerida' => 'Media',
                    'fuentes' => [],
                    'articulos_relevantes' => ['KB-EVAL-001'],
                    'tiempo_procesamiento_ms' => 80,
                    'tokens_entrada' => 60,
                    'tokens_salida' => 40,
                    'confianza' => 70,
                    'modelo_utilizado' => 'gemini-helium',
                ],
                [
                    'run_id' => 'repro-test',
                    'caso_id' => 'EVAL-001',
                    'metodo' => 'Recuperacion_KB',
                    'repeticion' => 1,
                    'id_evaluacion_rag' => 99993,
                    'estado' => 'exitosa',
                    'servicio_esperado' => 'SRV-SIS',
                    'categoria_esperada' => 'Acceso y Credenciales Incorrectas',
                    'prioridad_esperada' => 'Alta',
                    'dificultad' => 'facil',
                    'servicio_sugerido' => 'Sistemas Institucionales',
                    'categoria_sugerida' => 'Acceso y Credenciales Incorrectas',
                    'prioridad_sugerida' => null,
                    'fuentes' => ['KB-EVAL-001'],
                    'articulos_relevantes' => ['KB-EVAL-001'],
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
