<?php

namespace Tests\Feature;

use App\Models\EvaluacionRag;
use App\Models\Ticket;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_dashboard_summary_matches_the_tickets_visible_to_each_role(): void
    {
        $esperados = [
            'docente.demo@demo.test' => [
                'total' => 2,
                'abiertos' => 1,
                'en_atencion' => 1,
                'resueltos' => 0,
            ],
            'tecnico1.demo@demo.test' => [
                'total' => 2,
                'abiertos' => 0,
                'en_atencion' => 2,
                'resueltos' => 0,
            ],
            'supervisor.demo@demo.test' => [
                'total' => 3,
                'abiertos' => 1,
                'en_atencion' => 2,
                'resueltos' => 0,
            ],
            'admin.demo@demo.test' => [
                'total' => 3,
                'abiertos' => 1,
                'en_atencion' => 2,
                'resueltos' => 0,
            ],
        ];

        foreach ($esperados as $email => $resumen) {
            $response = $this->actingAs($this->usuario($email))->get(route('dashboard'));

            $response->assertOk();
            $this->assertSame($resumen, $response->viewData('resumen'));
        }
    }

    public function test_dashboard_latest_tickets_are_limited_to_the_visible_scope(): void
    {
        $response = $this->actingAs($this->usuario('docente.demo@demo.test'))
            ->get(route('dashboard'));

        $codigos = collect($response->viewData('ultimosTickets'))
            ->pluck('codigo_ticket')
            ->sort()
            ->values()
            ->all();

        $this->assertSame(['TKT-2026-0001', 'TKT-2026-0003'], $codigos);
    }

    public function test_solicitante_does_not_receive_global_dashboard_metrics(): void
    {
        $response = $this->actingAs($this->usuario('docente.demo@demo.test'))
            ->get(route('dashboard'));

        $response->assertOk();
        $this->assertNull($response->viewData('totalArticulos'));
        $this->assertNull($response->viewData('ragEvaluadas'));
        $this->assertNull($response->viewData('ragAceptadas'));
        $this->assertNull($response->viewData('totalUsuarios'));
        $this->assertFalse($response->viewData('mostrarPanelLateral'));
    }

    public function test_technician_receives_knowledge_metrics_but_not_rag_or_user_metrics(): void
    {
        $response = $this->actingAs($this->usuario('tecnico1.demo@demo.test'))
            ->get(route('dashboard'));

        $response->assertOk();
        $this->assertSame(4, $response->viewData('totalArticulos'));
        $this->assertNull($response->viewData('ragEvaluadas'));
        $this->assertNull($response->viewData('ragAceptadas'));
        $this->assertNull($response->viewData('totalUsuarios'));
        $this->assertTrue($response->viewData('mostrarPanelLateral'));
    }

    public function test_supervisor_receives_knowledge_and_rag_metrics_but_not_user_count(): void
    {
        $response = $this->actingAs($this->usuario('supervisor.demo@demo.test'))
            ->get(route('dashboard'));

        $response->assertOk();
        $this->assertSame(4, $response->viewData('totalArticulos'));
        $this->assertSame(0, $response->viewData('ragEvaluadas'));
        $this->assertSame(0, $response->viewData('ragAceptadas'));
        $this->assertNull($response->viewData('totalUsuarios'));
        $this->assertTrue($response->viewData('mostrarPanelLateral'));
    }

    public function test_admin_receives_all_dashboard_metrics(): void
    {
        $response = $this->actingAs($this->usuario('admin.demo@demo.test'))
            ->get(route('dashboard'));

        $response->assertOk();
        $this->assertSame(4, $response->viewData('totalArticulos'));
        $this->assertSame(0, $response->viewData('ragEvaluadas'));
        $this->assertSame(0, $response->viewData('ragAceptadas'));
        $this->assertSame(6, $response->viewData('totalUsuarios'));
        $this->assertTrue($response->viewData('mostrarPanelLateral'));
    }

    public function test_rag_metrics_update_when_evaluations_are_recorded(): void
    {
        $ticket = $this->ticket('TKT-2026-0001');

        EvaluacionRag::create([
            'id_ticket' => $ticket->id_ticket,
            'metodo_ia' => 'Asistente_RAG',
            'decision_tecnico' => 'Aceptada',
            'estado' => 'exitosa',
        ]);
        EvaluacionRag::create([
            'id_ticket' => $ticket->id_ticket,
            'metodo_ia' => 'Asistente_RAG',
            'decision_tecnico' => 'Pendiente',
            'estado' => 'error',
        ]);

        $response = $this->actingAs($this->usuario('supervisor.demo@demo.test'))
            ->get(route('dashboard'));

        $response->assertOk();
        $this->assertSame(2, $response->viewData('ragEvaluadas'));
        $this->assertSame(1, $response->viewData('ragAceptadas'));
    }

    public function test_dashboard_groups_visible_tickets_by_service_for_admin(): void
    {
        $response = $this->actingAs($this->usuario('admin.demo@demo.test'))
            ->get(route('dashboard'));

        $response->assertOk()
            ->assertSee('Tickets por servicio')
            ->assertSee('SRV-SIS')
            ->assertSee('SRV-COR')
            ->assertSee('SRV-IMP');

        $grupos = collect($response->viewData('ticketsPorServicio'))->keyBy('codigo_servicio');

        $this->assertCount(3, $grupos);
        $this->assertSame(1, (int) $grupos['SRV-SIS']->total);
        $this->assertSame(1, (int) $grupos['SRV-COR']->total);
        $this->assertSame(1, (int) $grupos['SRV-IMP']->total);
        $this->assertSame(0, (int) $grupos['SRV-SIS']->abiertos);
        $this->assertSame(1, (int) $grupos['SRV-IMP']->abiertos);
    }

    public function test_dashboard_service_grouping_respects_visible_scope_for_solicitante(): void
    {
        $response = $this->actingAs($this->usuario('docente.demo@demo.test'))
            ->get(route('dashboard'));

        $response->assertOk()
            ->assertSee('Tickets por servicio')
            ->assertSee('SRV-SIS')
            ->assertSee('SRV-IMP')
            ->assertDontSee('SRV-COR');

        $grupos = collect($response->viewData('ticketsPorServicio'))->keyBy('codigo_servicio');

        $this->assertCount(2, $grupos);
        $this->assertSame(1, (int) $grupos['SRV-SIS']->total);
        $this->assertSame(1, (int) $grupos['SRV-IMP']->total);
        $this->assertSame(1, (int) $grupos['SRV-IMP']->abiertos);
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
