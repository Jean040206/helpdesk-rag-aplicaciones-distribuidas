<?php

namespace Tests\Feature;

use App\Models\BaseConocimiento;
use App\Models\Categoria;
use App\Models\Prioridad;
use App\Models\Servicio;
use App\Models\Ticket;
use App\Models\Usuario;
use App\Services\Rag\KnowledgeRetriever;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Tests\Concerns\ResetsTruncatedDatabase;
use Tests\TestCase;

class KnowledgeRetrieverTest extends TestCase
{
    use DatabaseTruncation, ResetsTruncatedDatabase;

    protected $seed = true;

    public function test_articles_from_the_ticket_service_are_preferred_over_global_matches(): void
    {
        $ticket = $this->ticket('TKT-2026-0003');
        $autor = $this->usuario('tecnico1.demo@demo.test');
        $servicioRed = Servicio::where('codigo_servicio', 'SRV-RED')->firstOrFail();
        $categoriaRed = Categoria::where('nombre', 'Caída de Conectividad / Sin Internet')->firstOrFail();

        $competidor = BaseConocimiento::create([
            'codigo_articulo' => 'KB-2026-900',
            'id_servicio' => $servicioRed->id_servicio,
            'id_categoria' => $categoriaRed->id_categoria,
            'id_autor' => $autor->id_usuario,
            'tipo_documento' => 'Procedimiento',
            'titulo' => 'Impresora impresora cola de impresion atascada spooler red',
            'sintomas_problema' => 'Impresora atascada, cola de impresion bloqueada y trabajos que no salen de la impresora departamental.',
            'pasos_solucion' => 'Reiniciar la cola de impresion, limpiar el spooler y validar la impresora de red.',
            'palabras_clave' => 'impresora cola impresion atascada spooler red',
        ]);

        $articulos = $this->retriever()->recuperar($ticket);

        $this->assertGreaterThanOrEqual(2, $articulos->count());
        $this->assertSame('KB-2026-004', $articulos->first()->codigo_articulo);
        $this->assertSame(
            'SRV-IMP',
            $articulos->first()->servicio?->codigo_servicio
        );

        $posicionCompetidor = $articulos->search(
            fn (BaseConocimiento $articulo): bool => $articulo->id_articulo === $competidor->id_articulo
        );

        $this->assertNotFalse($posicionCompetidor);
        $this->assertGreaterThan(0, $posicionCompetidor);
    }

    public function test_inactive_articles_are_never_recovered(): void
    {
        $ticket = $this->ticket('TKT-2026-0003');
        $inactivo = $this->articulo('KB-2026-004');
        $inactivo->update(['activo' => false]);

        $articulos = $this->retriever()->recuperar($ticket);

        $this->assertTrue($articulos->isNotEmpty());
        $this->assertFalse($articulos->contains('id_articulo', $inactivo->id_articulo));
        $this->assertTrue($articulos->every(fn (BaseConocimiento $articulo): bool => (bool) $articulo->activo));
    }

    public function test_the_number_of_sources_is_limited_and_invalid_limits_are_clamped(): void
    {
        $ticket = $this->ticket('TKT-2026-0001');

        $this->assertCount(1, $this->retriever()->recuperar($ticket, 1));
        $this->assertCount(1, $this->retriever()->recuperar($ticket, 0));
        $this->assertLessThanOrEqual(2, $this->retriever()->recuperar($ticket, 2)->count());
        $this->assertLessThanOrEqual(10, $this->retriever()->recuperar($ticket, 50)->count());
    }

    public function test_retrieval_falls_back_to_the_category_and_service_when_no_keyword_matches(): void
    {
        $solicitante = $this->usuario('docente.demo@demo.test');
        $autor = $this->usuario('tecnico1.demo@demo.test');
        $prioridad = Prioridad::where('nombre', 'Media')->firstOrFail();

        $servicio = Servicio::create([
            'codigo_servicio' => 'SRV-LAB',
            'nombre' => 'Zzyzx Qqqq',
            'descripcion' => 'Servicio sintético para pruebas de recuperación.',
            'activo' => true,
        ]);
        $categoria = Categoria::create([
            'id_servicio_default' => $servicio->id_servicio,
            'nombre' => 'Wwww Vvvv',
            'descripcion' => 'Categoría sintética para pruebas de recuperación.',
        ]);

        BaseConocimiento::create([
            'codigo_articulo' => 'KB-2026-901',
            'id_servicio' => $servicio->id_servicio,
            'id_categoria' => $categoria->id_categoria,
            'id_autor' => $autor->id_usuario,
            'tipo_documento' => 'Manual',
            'titulo' => 'Calibración del microscopio de laboratorio',
            'sintomas_problema' => 'El microscopio presenta lecturas fuera de rango y requiere calibración.',
            'pasos_solucion' => 'Seguir el procedimiento de calibración y registrar los valores obtenidos.',
            'palabras_clave' => 'calibracion microscopio laboratorio',
        ]);

        $ticket = Ticket::create([
            'codigo_ticket' => 'TKT-2026-9901',
            'id_solicitante' => $solicitante->id_usuario,
            'id_servicio' => $servicio->id_servicio,
            'id_categoria' => $categoria->id_categoria,
            'id_prioridad' => $prioridad->id_prioridad,
            'id_estado' => Ticket::ESTADO_ABIERTO,
            'asunto' => 'Zzyzx qqqq',
            'descripcion' => 'Vvvvv xxxxx yyyyy zzzzz.',
        ]);

        $articulos = $this->retriever()->recuperar($ticket);

        $this->assertSame(['KB-2026-901'], $articulos->pluck('codigo_articulo')->all());
    }

    public function test_text_query_combines_the_ticket_fields(): void
    {
        $ticket = $this->ticket('TKT-2026-0001');

        $texto = $this->retriever()->textoConsulta($ticket);

        $this->assertStringContainsString('No puedo acceder al sistema académico', $texto);
        $this->assertStringContainsString('credenciales son incorrectas', $texto);
        $this->assertStringContainsString('Acceso y Credenciales Incorrectas', $texto);
        $this->assertStringContainsString('Sistemas Institucionales', $texto);
    }

    private function retriever(): KnowledgeRetriever
    {
        return app(KnowledgeRetriever::class);
    }

    private function usuario(string $email): Usuario
    {
        return Usuario::where('email', $email)->firstOrFail();
    }

    private function ticket(string $codigo): Ticket
    {
        return Ticket::where('codigo_ticket', $codigo)->firstOrFail();
    }

    private function articulo(string $codigo): BaseConocimiento
    {
        return BaseConocimiento::where('codigo_articulo', $codigo)->firstOrFail();
    }
}
