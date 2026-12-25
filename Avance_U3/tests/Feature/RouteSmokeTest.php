<?php

namespace Tests\Feature;

use App\Models\BaseConocimiento;
use App\Models\EvaluacionRag;
use App\Models\Ticket;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RouteSmokeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_guests_are_redirected_to_login_from_protected_sections(): void
    {
        $this->get(route('login'))->assertOk();
        $this->get('/')->assertRedirect(route('login'));

        foreach ([
            route('dashboard'),
            route('tickets.index'),
            route('tickets.create'),
            route('kb.index'),
            route('rag.index'),
            route('admin.index'),
        ] as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }
    }

    public function test_solicitante_can_access_own_ticket_routes_only(): void
    {
        $usuario = $this->usuario('docente.demo@demo.test');
        $ticketPropio = $this->ticket('TKT-2026-0003');
        $ticketAjeno = $this->ticket('TKT-2026-0002');

        $this->actingAs($usuario)->get('/')->assertRedirect(route('dashboard'));

        foreach ([
            route('dashboard'),
            route('tickets.index'),
            route('tickets.create'),
            route('tickets.show', $ticketPropio),
            route('tickets.edit', $ticketPropio),
        ] as $url) {
            $this->actingAs($usuario)->get($url)->assertOk();
        }

        $this->actingAs($usuario)
            ->get(route('tickets.show', $ticketAjeno))
            ->assertForbidden();

        foreach ([
            route('kb.index'),
            route('kb.create'),
            route('rag.index'),
            route('admin.index'),
        ] as $url) {
            $this->actingAs($usuario)->get($url)->assertForbidden();
        }
    }

    public function test_technician_can_access_assigned_tickets_and_read_only_knowledge_base(): void
    {
        $usuario = $this->usuario('tecnico1.demo@demo.test');
        $ticketAsignado = $this->ticket('TKT-2026-0001');
        $ticketSinAsignar = $this->ticket('TKT-2026-0003');
        $articulo = $this->articulo('KB-2026-001');

        foreach ([
            route('dashboard'),
            route('tickets.index'),
            route('tickets.create'),
            route('tickets.show', $ticketAsignado),
            route('kb.index'),
            route('kb.show', $articulo),
        ] as $url) {
            $this->actingAs($usuario)->get($url)->assertOk();
        }

        $this->actingAs($usuario)
            ->get(route('tickets.show', $ticketSinAsignar))
            ->assertForbidden();

        $this->actingAs($usuario)
            ->get(route('tickets.edit', $ticketAsignado))
            ->assertForbidden();

        foreach ([
            route('kb.create'),
            route('kb.edit', $articulo),
            route('rag.index'),
            route('admin.index'),
        ] as $url) {
            $this->actingAs($usuario)->get($url)->assertForbidden();
        }
    }

    public function test_supervisor_can_review_tickets_and_manage_the_knowledge_base(): void
    {
        $usuario = $this->usuario('supervisor.demo@demo.test');
        $ticket = $this->ticket('TKT-2026-0001');
        $articulo = $this->articulo('KB-2026-001');

        foreach ([
            route('dashboard'),
            route('tickets.index'),
            route('tickets.create'),
            route('tickets.show', $ticket),
            route('kb.index'),
            route('kb.show', $articulo),
            route('kb.create'),
            route('kb.edit', $articulo),
            route('rag.index'),
        ] as $url) {
            $this->actingAs($usuario)->get($url)->assertOk();
        }

        $this->actingAs($usuario)
            ->get(route('tickets.edit', $ticket))
            ->assertForbidden();

        $this->actingAs($usuario)
            ->get(route('admin.index'))
            ->assertForbidden();
    }

    public function test_admin_can_access_every_management_screen(): void
    {
        $usuario = $this->usuario('admin.demo@demo.test');
        $ticket = $this->ticket('TKT-2026-0001');
        $articulo = $this->articulo('KB-2026-001');
        $evaluacion = EvaluacionRag::create([
            'id_ticket' => $ticket->id_ticket,
            'id_tecnico_evaluador' => $this->usuario('tecnico1.demo@demo.test')->id_usuario,
            'metodo_ia' => 'Asistente_RAG',
            'estado' => 'exitosa',
            'decision_tecnico' => 'Pendiente',
        ]);

        foreach ([
            route('dashboard'),
            route('tickets.index'),
            route('tickets.create'),
            route('tickets.show', $ticket),
            route('tickets.edit', $ticket),
            route('kb.index'),
            route('kb.show', $articulo),
            route('kb.create'),
            route('kb.edit', $articulo),
            route('rag.index'),
            route('rag.show', $evaluacion),
            route('admin.index'),
        ] as $url) {
            $this->actingAs($usuario)->get($url)->assertOk();
        }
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
