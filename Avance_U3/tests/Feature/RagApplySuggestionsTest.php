<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\EvaluacionRag;
use App\Models\Prioridad;
use App\Models\Servicio;
use App\Models\Ticket;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RagApplySuggestionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_supervisor_can_apply_valid_rag_suggestions_to_ticket(): void
    {
        $ticket = $this->ticket('TKT-2026-0003');
        $servicio = Servicio::where('codigo_servicio', 'SRV-RED')->firstOrFail();
        $categoria = Categoria::where('id_servicio_default', $servicio->id_servicio)->firstOrFail();
        $prioridad = Prioridad::where('nombre', 'Alta')->firstOrFail();

        $evaluacion = $this->evaluacion($ticket, [
            'servicio_sugerido' => $servicio->nombre,
            'categoria_sugerida' => $categoria->nombre,
            'prioridad_sugerida' => $prioridad->nombre,
        ]);

        $this->actingAs($this->usuario('supervisor.demo@demo.test'))
            ->get(route('tickets.show', $ticket))
            ->assertOk()
            ->assertSee('Aplicar sugerencias al ticket');

        $response = $this->actingAs($this->usuario('supervisor.demo@demo.test'))
            ->post(route('tickets.rag.apply', [$ticket, $evaluacion]));

        $response->assertRedirect(route('tickets.show', $ticket).'#rag')
            ->assertSessionHas('status');

        $ticket->refresh();
        $this->assertSame((int) $servicio->id_servicio, (int) $ticket->id_servicio);
        $this->assertSame((int) $categoria->id_categoria, (int) $ticket->id_categoria);
        $this->assertSame((int) $prioridad->id_prioridad, (int) $ticket->id_prioridad);

        $this->assertDatabaseHas('auditoria', [
            'modulo' => 'Asistente RAG',
            'accion' => 'APLICAR_SUGERENCIAS_RAG',
            'id_usuario' => $this->usuario('supervisor.demo@demo.test')->id_usuario,
        ]);
    }

    public function test_apply_rejects_category_that_does_not_belong_to_suggested_service(): void
    {
        $ticket = $this->ticket('TKT-2026-0003');
        $servicioRed = Servicio::where('codigo_servicio', 'SRV-RED')->firstOrFail();
        $servicioSistemas = Servicio::where('codigo_servicio', 'SRV-SIS')->firstOrFail();
        $categoriaAjena = Categoria::where('id_servicio_default', $servicioSistemas->id_servicio)->firstOrFail();
        $prioridad = Prioridad::where('nombre', 'Alta')->firstOrFail();
        $servicioOriginal = $ticket->id_servicio;

        $evaluacion = $this->evaluacion($ticket, [
            'servicio_sugerido' => $servicioRed->nombre,
            'categoria_sugerida' => $categoriaAjena->nombre,
            'prioridad_sugerida' => $prioridad->nombre,
        ]);

        $response = $this->actingAs($this->usuario('supervisor.demo@demo.test'))
            ->post(route('tickets.rag.apply', [$ticket, $evaluacion]));

        $response->assertRedirect(route('tickets.show', $ticket).'#rag')
            ->assertSessionHas('error');

        $this->assertSame((int) $servicioOriginal, (int) $ticket->fresh()->id_servicio);
        $this->assertDatabaseMissing('auditoria', ['accion' => 'APLICAR_SUGERENCIAS_RAG']);
    }

    public function test_apply_rejects_incomplete_or_unknown_suggestions(): void
    {
        $ticket = $this->ticket('TKT-2026-0003');
        $prioridad = Prioridad::where('nombre', 'Alta')->firstOrFail();

        $evaluacion = $this->evaluacion($ticket, [
            'servicio_sugerido' => 'Servicio Inexistente',
            'categoria_sugerida' => 'Categoría Inexistente',
            'prioridad_sugerida' => $prioridad->nombre,
        ]);

        $this->actingAs($this->usuario('supervisor.demo@demo.test'))
            ->post(route('tickets.rag.apply', [$ticket, $evaluacion]))
            ->assertRedirect(route('tickets.show', $ticket).'#rag')
            ->assertSessionHas('error');

        $this->assertDatabaseMissing('auditoria', ['accion' => 'APLICAR_SUGERENCIAS_RAG']);
    }

    public function test_apply_rejects_evaluation_from_another_ticket(): void
    {
        $ticket = $this->ticket('TKT-2026-0003');
        $otroTicket = $this->ticket('TKT-2026-0001');
        $servicio = Servicio::where('codigo_servicio', 'SRV-SIS')->firstOrFail();
        $categoria = Categoria::where('id_servicio_default', $servicio->id_servicio)->firstOrFail();

        $evaluacion = $this->evaluacion($otroTicket, [
            'servicio_sugerido' => $servicio->nombre,
            'categoria_sugerida' => $categoria->nombre,
            'prioridad_sugerida' => 'Alta',
        ]);

        $this->actingAs($this->usuario('supervisor.demo@demo.test'))
            ->post(route('tickets.rag.apply', [$ticket, $evaluacion]))
            ->assertNotFound();
    }

    public function test_apply_rejects_discarded_evaluation(): void
    {
        $ticket = $this->ticket('TKT-2026-0003');
        $servicio = Servicio::where('codigo_servicio', 'SRV-RED')->firstOrFail();
        $categoria = Categoria::where('id_servicio_default', $servicio->id_servicio)->firstOrFail();

        $evaluacion = $this->evaluacion($ticket, [
            'decision_tecnico' => 'Descartada',
            'servicio_sugerido' => $servicio->nombre,
            'categoria_sugerida' => $categoria->nombre,
            'prioridad_sugerida' => 'Alta',
        ]);

        $this->actingAs($this->usuario('supervisor.demo@demo.test'))
            ->post(route('tickets.rag.apply', [$ticket, $evaluacion]))
            ->assertRedirect(route('tickets.show', $ticket).'#rag')
            ->assertSessionHas('error');

        $this->assertDatabaseMissing('auditoria', ['accion' => 'APLICAR_SUGERENCIAS_RAG']);
    }

    public function test_apply_is_forbidden_for_solicitante_and_unassigned_technician_or_closed_ticket(): void
    {
        $ticket = $this->ticket('TKT-2026-0003');
        $servicio = Servicio::where('codigo_servicio', 'SRV-RED')->firstOrFail();
        $categoria = Categoria::where('id_servicio_default', $servicio->id_servicio)->firstOrFail();

        $evaluacion = $this->evaluacion($ticket, [
            'servicio_sugerido' => $servicio->nombre,
            'categoria_sugerida' => $categoria->nombre,
            'prioridad_sugerida' => 'Alta',
        ]);

        $this->actingAs($this->usuario('docente.demo@demo.test'))
            ->post(route('tickets.rag.apply', [$ticket, $evaluacion]))
            ->assertForbidden();

        $this->actingAs($this->usuario('tecnico2.demo@demo.test'))
            ->post(route('tickets.rag.apply', [$ticket, $evaluacion]))
            ->assertForbidden();

        $ticket->update(['id_estado' => Ticket::ESTADO_CERRADO]);

        $this->actingAs($this->usuario('supervisor.demo@demo.test'))
            ->post(route('tickets.rag.apply', [$ticket, $evaluacion]))
            ->assertForbidden();

        $this->assertDatabaseMissing('auditoria', ['accion' => 'APLICAR_SUGERENCIAS_RAG']);
    }

    public function test_apply_reports_when_ticket_already_matches_suggestions(): void
    {
        $ticket = $this->ticket('TKT-2026-0001');
        $servicio = Servicio::where('codigo_servicio', 'SRV-SIS')->firstOrFail();
        $categoria = Categoria::where('id_servicio_default', $servicio->id_servicio)->firstOrFail();

        $evaluacion = $this->evaluacion($ticket, [
            'servicio_sugerido' => $servicio->nombre,
            'categoria_sugerida' => $categoria->nombre,
            'prioridad_sugerida' => 'Alta',
        ]);

        $this->actingAs($this->usuario('supervisor.demo@demo.test'))
            ->post(route('tickets.rag.apply', [$ticket, $evaluacion]))
            ->assertRedirect(route('tickets.show', $ticket).'#rag')
            ->assertSessionHas('status', 'El ticket ya tiene aplicada la clasificación sugerida.');

        $this->assertDatabaseMissing('auditoria', ['accion' => 'APLICAR_SUGERENCIAS_RAG']);
    }

    private function evaluacion(Ticket $ticket, array $atributos = []): EvaluacionRag
    {
        return EvaluacionRag::create(array_merge([
            'id_ticket' => $ticket->id_ticket,
            'metodo_ia' => 'Asistente_RAG',
            'proveedor' => 'Google Gemini',
            'modelo_utilizado' => 'gemini-4-hydrogen',
            'estado' => 'exitosa',
            'decision_tecnico' => 'Pendiente',
        ], $atributos));
    }

    private function usuario(string $email): Usuario
    {
        return Usuario::where('email', $email)->firstOrFail();
    }

    private function ticket(string $codigo): Ticket
    {
        return Ticket::where('codigo_ticket', $codigo)->firstOrFail();
    }
}
