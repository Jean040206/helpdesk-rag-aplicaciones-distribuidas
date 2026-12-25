<?php

namespace Database\Seeders;

use App\Models\BaseConocimiento;
use App\Models\Categoria;
use App\Models\Servicio;
use App\Models\Usuario;
use App\Services\Rag\Evaluacion\DatasetEvaluacionRag;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Siembra el corpus sintético de evaluación (KB-EVAL-001..018).
 * No forma parte de DatabaseSeeder: se ejecuta de forma explícita
 * en la base de datos destinada al experimento comparativo.
 */
class EvaluacionRagSeeder extends Seeder
{
    public function run(DatasetEvaluacionRag $dataset): void
    {
        $corpus = $dataset->cargarCorpus();

        $servicios = Servicio::pluck('id_servicio', 'codigo_servicio');
        $categorias = Categoria::pluck('id_categoria', 'nombre');
        $autor = Usuario::where('email', 'tecnico1.demo@demo.test')->value('id_usuario')
            ?? Usuario::orderBy('id_usuario')->value('id_usuario');

        if ($autor === null) {
            throw new RuntimeException('EvaluacionRagSeeder requiere al menos un usuario; ejecute UsuarioSeeder primero.');
        }

        foreach ($corpus['articulos'] as $articulo) {
            $servicio = $articulo['servicio_codigo'];
            $categoria = $articulo['categoria'];

            if (! isset($servicios[$servicio], $categorias[$categoria])) {
                throw new RuntimeException(
                    "EvaluacionRagSeeder requiere el catálogo base (servicio {$servicio} y categoría {$categoria})."
                );
            }

            BaseConocimiento::updateOrCreate(
                ['codigo_articulo' => $articulo['codigo_articulo']],
                [
                    'id_servicio' => $servicios[$servicio],
                    'id_categoria' => $categorias[$categoria],
                    'id_autor' => $autor,
                    'tipo_documento' => $articulo['tipo_documento'],
                    'titulo' => $articulo['titulo'],
                    'sintomas_problema' => $articulo['sintomas_problema'],
                    'pasos_solucion' => $articulo['pasos_solucion'],
                    'palabras_clave' => $articulo['palabras_clave'],
                    'activo' => true,
                ]
            );
        }
    }
}
