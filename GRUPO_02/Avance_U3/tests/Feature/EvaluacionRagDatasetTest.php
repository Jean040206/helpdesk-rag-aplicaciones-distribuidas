<?php

namespace Tests\Feature;

use App\Models\BaseConocimiento;
use App\Services\Rag\Evaluacion\DatasetEvaluacionRag;
use Database\Seeders\EvaluacionRagSeeder;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use InvalidArgumentException;
use Tests\Concerns\ResetsTruncatedDatabase;
use Tests\TestCase;

class EvaluacionRagDatasetTest extends TestCase
{
    use DatabaseTruncation, ResetsTruncatedDatabase;

    protected $seed = true;

    public function test_dataset_is_valid_and_stratified(): void
    {
        $dataset = app(DatasetEvaluacionRag::class);
        $resumen = $dataset->validar();

        $this->assertSame('1.0.0', $resumen['version']);
        $this->assertSame('1.0.0', $resumen['corpus_version']);
        $this->assertSame(30, $resumen['casos']);
        $this->assertSame(18, $resumen['articulos']);
        $this->assertSame($dataset->hashCorpus(), $resumen['corpus_sha256']);

        $casos = $dataset->casos();

        $porServicio = collect($casos)->countBy('servicio_codigo')->all();
        $porPrioridad = collect($casos)->countBy('prioridad_esperada')->all();
        $porDificultad = collect($casos)->countBy('dificultad')->all();

        $this->assertSame([
            'SRV-SIS' => 5,
            'SRV-COR' => 5,
            'SRV-RED' => 5,
            'SRV-EQU' => 5,
            'SRV-SW' => 5,
            'SRV-IMP' => 5,
        ], $porServicio);
        $this->assertSame(6, $porPrioridad['Baja'] ?? 0);
        $this->assertSame(11, $porPrioridad['Media'] ?? 0);
        $this->assertSame(8, $porPrioridad['Alta'] ?? 0);
        $this->assertSame(5, $porPrioridad['Crítica'] ?? 0);
        $this->assertSame(10, $porDificultad['facil'] ?? 0);
        $this->assertSame(10, $porDificultad['media'] ?? 0);
        $this->assertSame(10, $porDificultad['dificil'] ?? 0);
    }

    public function test_dataset_cases_reference_only_corpus_articles_of_their_service(): void
    {
        $dataset = app(DatasetEvaluacionRag::class);
        $corpus = collect($dataset->cargarCorpus()['articulos'])->keyBy('codigo_articulo');

        foreach ($dataset->casos() as $caso) {
            foreach ($caso['articulos_relevantes'] as $codigo) {
                $this->assertTrue($corpus->has($codigo), "{$caso['id']} referencia {$codigo}");
                $this->assertSame($caso['servicio_codigo'], $corpus[$codigo]['servicio_codigo']);
                $this->assertSame($caso['categoria_esperada'], $corpus[$codigo]['categoria']);
            }
        }
    }

    public function test_evaluation_corpus_seeder_is_idempotent_and_does_not_touch_demo_articles(): void
    {
        $this->assertSame(4, BaseConocimiento::count());

        $this->seed(EvaluacionRagSeeder::class);
        $this->seed(EvaluacionRagSeeder::class);

        $this->assertSame(22, BaseConocimiento::count());
        $this->assertSame(18, BaseConocimiento::where('codigo_articulo', 'like', 'KB-EVAL-%')->count());
        $this->assertSame(4, BaseConocimiento::where('codigo_articulo', 'like', 'KB-2026-%')->count());
        $this->assertSame(3, BaseConocimiento::where('codigo_articulo', 'like', 'KB-EVAL-%')
            ->whereHas('servicio', fn ($query) => $query->where('codigo_servicio', 'SRV-SIS'))
            ->count());
    }

    public function test_validation_rejects_a_modified_corpus_hash(): void
    {
        $dataset = app(DatasetEvaluacionRag::class);
        $casos = $dataset->cargarCasos();
        $casos['corpus_sha256'] = str_repeat('0', 64);

        $ruta = tempnam(sys_get_temp_dir(), 'casos_rag_');
        file_put_contents($ruta, json_encode($casos, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

        try {
            $this->expectException(InvalidArgumentException::class);
            $this->expectExceptionMessage('hash SHA-256 del corpus');
            $dataset->validar($ruta);
        } finally {
            @unlink($ruta);
        }
    }
}
