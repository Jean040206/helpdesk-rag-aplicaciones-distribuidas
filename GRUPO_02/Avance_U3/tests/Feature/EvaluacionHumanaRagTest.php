<?php

namespace Tests\Feature;

use App\Services\Rag\Evaluacion\EvaluacionHumanaRagService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class EvaluacionHumanaRagTest extends TestCase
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

    public function test_export_generates_blinded_workbook_and_secret_method_map(): void
    {
        $directorio = $this->directorioTemporal();
        $archivo = $directorio.'/resultados.json';
        file_put_contents($archivo, json_encode($this->manifest(), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

        $codigo = Artisan::call('rag:evaluacion-humana', [
            'accion' => 'exportar',
            '--resultados' => $archivo,
            '--directorio' => $directorio.'/salida',
        ]);

        $salida = Artisan::output();
        $this->assertSame(0, $codigo, $salida);
        $this->assertStringContainsString('Cuadernillo ciego generado', $salida);
        $this->assertFileExists($directorio.'/salida/cuadernillo_evaluacion.csv');
        $this->assertFileExists($directorio.'/salida/mapa_metodos.csv');
        $this->assertFileExists($directorio.'/salida/LEEME.txt');

        $cuadernillo = $this->leerCsv($directorio.'/salida/cuadernillo_evaluacion.csv');
        $mapa = $this->leerCsv($directorio.'/salida/mapa_metodos.csv');

        // 2 casos x 2 métodos exitosos; la fila con error se omite.
        $this->assertCount(4, $cuadernillo);
        $this->assertCount(4, $mapa);
        $this->assertSame(EvaluacionHumanaRagService::COLUMNAS_CUADERNILLO, array_keys($cuadernillo[0]));
        $this->assertSame('EV-001', $cuadernillo[0]['item_id']);
        $this->assertStringNotContainsString('Asistente_RAG', json_encode($cuadernillo, JSON_UNESCAPED_UNICODE));
        $this->assertStringNotContainsString('LLM_Sin_Contexto', json_encode($cuadernillo, JSON_UNESCAPED_UNICODE));
        $this->assertSame('', $cuadernillo[0]['evaluador']);
        $this->assertSame('', $cuadernillo[0]['relevancia_1_5']);

        $metodos = array_column($mapa, 'metodo');
        sort($metodos);
        $this->assertSame(['Asistente_RAG', 'Asistente_RAG', 'LLM_Sin_Contexto', 'LLM_Sin_Contexto'], $metodos);

        $mapaCaso1 = collect($mapa)->firstWhere('caso_id', 'EVAL-001');
        $item1 = collect($cuadernillo)->firstWhere('item_id', $mapaCaso1['item_id']);
        $this->assertStringContainsString('No puedo ingresar al Sistema Académico', $item1['asunto']);
        $this->assertStringContainsString('Servicio: Sistemas Institucionales', $item1['clasificacion_sugerida']);
        $this->assertStringContainsString('reiniciar el contador', $item1['referencia_puntos_clave']);

        // Determinismo del orden ciego para la misma ejecución.
        Artisan::call('rag:evaluacion-humana', [
            'accion' => 'exportar',
            '--resultados' => $archivo,
            '--directorio' => $directorio.'/salida2',
        ]);
        $this->assertSame(
            File::get($directorio.'/salida/mapa_metodos.csv'),
            File::get($directorio.'/salida2/mapa_metodos.csv')
        );
    }

    public function test_consolidate_computes_averages_distributions_and_inter_rater_agreement(): void
    {
        $directorio = $this->directorioTemporal();
        $archivo = $directorio.'/resultados.json';
        file_put_contents($archivo, json_encode($this->manifest(), JSON_UNESCAPED_UNICODE));

        Artisan::call('rag:evaluacion-humana', [
            'accion' => 'exportar',
            '--resultados' => $archivo,
            '--directorio' => $directorio.'/eval',
        ]);

        $cuadernilloPath = $directorio.'/eval/cuadernillo_evaluacion.csv';
        $mapa = collect($this->leerCsv($directorio.'/eval/mapa_metodos.csv'))->keyBy('item_id');
        $filas = $this->leerCsv($cuadernilloPath);
        $calificadas = [];

        // Puntajes por método (en el orden en que aparecen los ítems de ese método).
        $puntajes = [
            'Asistente_RAG' => [
                'evaluador_a' => [
                    'relevancia' => [5, 4],
                    'fidelidad' => [4, 4],
                    'utilidad' => [5, 3],
                ],
                'evaluador_b' => [
                    'relevancia' => [5, 3],
                    'fidelidad' => [4, 5],
                    'utilidad' => [4, 3],
                ],
            ],
            'LLM_Sin_Contexto' => [
                'evaluador_a' => [
                    'relevancia' => [2, 3],
                    'fidelidad' => [2, 2],
                    'utilidad' => [1, 3],
                ],
                'evaluador_b' => [
                    'relevancia' => [3, 3],
                    'fidelidad' => [1, 2],
                    'utilidad' => [2, 3],
                ],
            ],
        ];

        foreach (['evaluador_a', 'evaluador_b'] as $evaluador) {
            $conteoPorMetodo = [];

            foreach ($filas as $fila) {
                $metodo = $mapa[$fila['item_id']]['metodo'];
                $indice = $conteoPorMetodo[$metodo] ?? 0;
                $conteoPorMetodo[$metodo] = $indice + 1;

                $fila['evaluador'] = $evaluador;
                $fila['relevancia_1_5'] = (string) $puntajes[$metodo][$evaluador]['relevancia'][$indice];
                $fila['fidelidad_1_5'] = (string) $puntajes[$metodo][$evaluador]['fidelidad'][$indice];
                $fila['utilidad_1_5'] = (string) $puntajes[$metodo][$evaluador]['utilidad'][$indice];
                $fila['observaciones'] = 'prueba';
                $calificadas[] = $fila;
            }
        }

        $rutaCalificada = $directorio.'/eval/cuadernillo_calificado.csv';
        $this->escribirCsv($rutaCalificada, EvaluacionHumanaRagService::COLUMNAS_CUADERNILLO, $calificadas);

        $codigo = Artisan::call('rag:evaluacion-humana', [
            'accion' => 'consolidar',
            '--hoja' => $rutaCalificada,
        ]);

        $salida = Artisan::output();
        $this->assertSame(0, $codigo, $salida);
        $this->assertStringContainsString('Evaluación humana consolidada', $salida);
        $this->assertFileExists($directorio.'/eval/evaluacion_humana.json');

        $json = json_decode(File::get($directorio.'/eval/evaluacion_humana.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('run-humano', $json['run_id']);
        $this->assertSame(['evaluador_a', 'evaluador_b'], $json['evaluadores']);
        $this->assertSame(4, $json['total_items']);
        $this->assertSame(8, $json['total_evaluaciones']);
        $this->assertSame(4, $json['acuerdo_entre_evaluadores']['items_con_al_menos_dos_evaluadores']);
        $this->assertSame(4, $json['acuerdo_entre_evaluadores']['pares_comparados']);

        $acuerdo = $json['acuerdo_entre_evaluadores']['por_dimension'];
        $this->assertSame(0.5, $acuerdo['relevancia']['acuerdo_exacto']);
        $this->assertSame(0.5, $acuerdo['relevancia']['diferencia_media_absoluta']);
        $this->assertSame(0.5, $acuerdo['fidelidad']['acuerdo_exacto']);
        $this->assertSame(0.5, $acuerdo['fidelidad']['diferencia_media_absoluta']);
        $this->assertSame(0.5, $acuerdo['utilidad']['acuerdo_exacto']);
        $this->assertSame(0.5, $acuerdo['utilidad']['diferencia_media_absoluta']);

        $this->assertCount(2, $json['por_metodo']);
        $rag = $json['por_metodo']['Asistente_RAG'];
        $this->assertSame(2, $rag['items_evaluados']);
        $this->assertSame(4, $rag['evaluaciones']);
        $this->assertSame(4.25, $rag['promedio_relevancia']);
        $this->assertSame(4.25, $rag['promedio_fidelidad']);
        $this->assertSame(3.75, $rag['promedio_utilidad']);
        $this->assertSame(4.0833, $rag['indice_calidad_promedio']);
        $this->assertSame(2, $rag['distribucion']['relevancia'][5]);
        $this->assertSame(1, $rag['distribucion']['relevancia'][4]);
        $this->assertSame(1, $rag['distribucion']['relevancia'][3]);

        $sinContexto = $json['por_metodo']['LLM_Sin_Contexto'];
        $this->assertSame(2, $sinContexto['items_evaluados']);
        $this->assertSame(4, $sinContexto['evaluaciones']);
        $this->assertSame(2.75, $sinContexto['promedio_relevancia']);
        $this->assertSame(1.75, $sinContexto['promedio_fidelidad']);
        $this->assertSame(2.25, $sinContexto['promedio_utilidad']);
        $this->assertSame(2.25, $sinContexto['indice_calidad_promedio']);

        $itemRag = collect($json['items'])->first(fn (array $item): bool => $item['metodo'] === 'Asistente_RAG'
            && $item['caso_id'] === 'EVAL-001');
        $this->assertSame(2, $itemRag['evaluadores']);
        $this->assertCount(3, $itemRag['promedios']);
        $this->assertArrayHasKey('indice_calidad', $itemRag);
    }

    public function test_consolidate_rejects_missing_scores_invalid_values_and_duplicate_ratings(): void
    {
        $directorio = $this->directorioTemporal();
        $archivo = $directorio.'/resultados.json';
        file_put_contents($archivo, json_encode($this->manifest(), JSON_UNESCAPED_UNICODE));
        Artisan::call('rag:evaluacion-humana', ['accion' => 'exportar', '--resultados' => $archivo, '--directorio' => $directorio.'/eval']);
        $ruta = $directorio.'/eval/cuadernillo_evaluacion.csv';
        $servicio = app(EvaluacionHumanaRagService::class);
        $mapa = $directorio.'/eval/mapa_metodos.csv';

        // Sin filas calificadas.
        try {
            $servicio->consolidar($ruta, $mapa);
            $this->fail('Se esperaba error por hoja sin calificar.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('No hay filas calificadas', $exception->getMessage());
        }

        $columnas = EvaluacionHumanaRagService::COLUMNAS_CUADERNILLO;
        $base = $this->leerCsv($ruta)[0];

        foreach (['6', '0', 'abc', ''] as $valorInvalido) {
            $fila = $base;
            $fila['evaluador'] = 'evaluador_a';
            $fila['relevancia_1_5'] = $valorInvalido === '' ? '4' : $valorInvalido;
            $fila['fidelidad_1_5'] = '4';
            // Dejamos utilidad vacía salvo que probemos el caso de puntaje faltante.
            $fila['utilidad_1_5'] = $valorInvalido === '' ? '' : '4';
            $rutaPrueba = $directorio.'/eval/prueba.csv';
            $this->escribirCsv($rutaPrueba, $columnas, [$fila]);

            try {
                $servicio->consolidar($rutaPrueba, $mapa);
                $this->fail("Se esperaba error para el valor «{$valorInvalido}».");
            } catch (RuntimeException $exception) {
                $this->assertStringContainsString('inválido', $exception->getMessage());
            }
        }

        $fila = $base;
        $fila['evaluador'] = 'evaluador_a';
        $fila['relevancia_1_5'] = '4';
        $fila['fidelidad_1_5'] = '4';
        $fila['utilidad_1_5'] = '4';
        $duplicada = $fila;
        $duplicada['evaluador'] = 'Evaluador_A ';
        $rutaPrueba = $directorio.'/eval/duplicada.csv';
        $this->escribirCsv($rutaPrueba, $columnas, [$fila, $duplicada]);

        try {
            $servicio->consolidar($rutaPrueba, $mapa);
            $this->fail('Se esperaba error por calificación duplicada.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('calificó dos veces', $exception->getMessage());
        }

        $codigo = Artisan::call('rag:evaluacion-humana', ['accion' => 'inexistente']);
        $this->assertSame(1, $codigo);
        $this->assertStringContainsString('Acción no válida', Artisan::output());
    }

    private function directorioTemporal(): string
    {
        $directorio = storage_path('framework/testing/rag-humana-'.Str::lower(Str::random(10)));
        File::ensureDirectoryExists($directorio);
        $this->directoriosTemporales[] = $directorio;

        return $directorio;
    }

    /**
     * @param  list<string>  $encabezado
     * @param  list<array<string, mixed>>  $filas
     */
    private function escribirCsv(string $ruta, array $encabezado, array $filas): void
    {
        $handle = fopen($ruta, 'wb');
        fputcsv($handle, $encabezado, ',', '"', '\\');

        foreach ($filas as $fila) {
            fputcsv($handle, array_map(fn (string $columna): string => (string) ($fila[$columna] ?? ''), $encabezado), ',', '"', '\\');
        }

        fclose($handle);
    }

    /**
     * @return list<array<string, string>>
     */
    private function leerCsv(string $ruta): array
    {
        $handle = fopen($ruta, 'rb');
        $encabezado = fgetcsv($handle, 0, ',', '"', '\\');
        $filas = [];

        while (($fila = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {
            $fila = array_map(fn (?string $v): string => trim((string) $v), $fila);
            $filas[] = array_combine($encabezado, array_pad($fila, count($encabezado), ''));
        }

        fclose($handle);

        return $filas;
    }

    /**
     * @return array<string, mixed>
     */
    private function manifest(): array
    {
        return [
            'run_id' => 'run-humano',
            'dataset' => ['version' => '1.0.0', 'corpus_version' => '1.0.0'],
            'resultados' => [
                [
                    'metodo' => 'Asistente_RAG',
                    'estado' => 'exitosa',
                    'caso_id' => 'EVAL-001',
                    'repeticion' => 1,
                    'id_evaluacion_rag' => 11,
                    'servicio_sugerido' => 'Sistemas Institucionales',
                    'categoria_sugerida' => 'Acceso y Credenciales Incorrectas',
                    'prioridad_sugerida' => 'Alta',
                    'posible_causa' => 'Cuenta bloqueada.',
                    'solucion_recomendada' => 'Reiniciar contador y generar contraseña temporal.',
                    'modelo_utilizado' => 'gemini-helium',
                ],
                [
                    'metodo' => 'LLM_Sin_Contexto',
                    'estado' => 'exitosa',
                    'caso_id' => 'EVAL-001',
                    'repeticion' => 1,
                    'id_evaluacion_rag' => 12,
                    'servicio_sugerido' => 'Sistemas Institucionales',
                    'categoria_sugerida' => 'Acceso y Credenciales Incorrectas',
                    'prioridad_sugerida' => 'Media',
                    'posible_causa' => 'Contraseña incorrecta.',
                    'solucion_recomendada' => 'Restablecer contraseña.',
                    'modelo_utilizado' => 'gemini-helium',
                ],
                [
                    'metodo' => 'Asistente_RAG',
                    'estado' => 'exitosa',
                    'caso_id' => 'EVAL-003',
                    'repeticion' => 1,
                    'id_evaluacion_rag' => 13,
                    'servicio_sugerido' => 'Sistemas Institucionales',
                    'categoria_sugerida' => 'Acceso y Credenciales Incorrectas',
                    'prioridad_sugerida' => 'Baja',
                    'posible_causa' => 'Sesión expirada.',
                    'solucion_recomendada' => 'Cerrar sesión y volver a ingresar.',
                    'modelo_utilizado' => 'gemini-helium',
                ],
                [
                    'metodo' => 'LLM_Sin_Contexto',
                    'estado' => 'exitosa',
                    'caso_id' => 'EVAL-003',
                    'repeticion' => 1,
                    'id_evaluacion_rag' => 14,
                    'servicio_sugerido' => 'Sistemas Institucionales',
                    'categoria_sugerida' => 'Acceso y Credenciales Incorrectas',
                    'prioridad_sugerida' => 'Baja',
                    'posible_causa' => 'Olvido de contraseña.',
                    'solucion_recomendada' => 'Contactar al administrador.',
                    'modelo_utilizado' => 'gemini-helium',
                ],
                [
                    'metodo' => 'Asistente_RAG',
                    'estado' => 'error',
                    'caso_id' => 'EVAL-002',
                    'repeticion' => 1,
                    'id_evaluacion_rag' => 15,
                    'servicio_sugerido' => null,
                    'categoria_sugerida' => null,
                    'prioridad_sugerida' => null,
                    'posible_causa' => null,
                    'solucion_recomendada' => null,
                    'modelo_utilizado' => 'gemini-helium',
                ],
            ],
        ];
    }
}
