<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\Prioridad;
use App\Models\Servicio;
use App\Models\Ticket;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TicketFiltersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_search_matches_ticket_code_and_subject_within_the_visible_scope(): void
    {
        $supervisor = $this->usuario('supervisor.demo@demo.test');

        $porCodigo = $this->actingAs($supervisor)
            ->get(route('tickets.index', ['q' => 'TKT-2026-0002']));

        $porCodigo->assertOk();
        $this->assertSame(['TKT-2026-0002'], $this->codigos($porCodigo));

        $porAsunto = $this->actingAs($supervisor)
            ->get(route('tickets.index', ['q' => 'actas']));

        $porAsunto->assertOk();
        $this->assertSame(['TKT-2026-0003'], $this->codigos($porAsunto));

        $sinResultados = $this->actingAs($supervisor)
            ->get(route('tickets.index', ['q' => 'consulta inexistente']));

        $sinResultados->assertOk();
        $this->assertSame([], $this->codigos($sinResultados));
    }

    public function test_search_does_not_expand_the_tickets_visible_to_the_role(): void
    {
        $solicitante = $this->usuario('docente.demo@demo.test');

        $response = $this->actingAs($solicitante)
            ->get(route('tickets.index', ['q' => 'TKT-2026-0002']));

        $response->assertOk();
        $this->assertSame([], $this->codigos($response));
    }

    public function test_search_treats_like_wildcards_as_literal_text(): void
    {
        $supervisor = $this->usuario('supervisor.demo@demo.test');
        $ticket = $this->ticket('TKT-2026-0003');
        $ticket->update(['asunto' => 'Licencia con descuento del 100% aprobada']);

        $porcentaje = $this->actingAs($supervisor)
            ->get(route('tickets.index', ['q' => '100%']));

        $porcentaje->assertOk();
        $this->assertSame(['TKT-2026-0003'], $this->codigos($porcentaje));

        $comodin = $this->actingAs($supervisor)
            ->get(route('tickets.index', ['q' => '%']));

        $comodin->assertOk();
        $this->assertSame(['TKT-2026-0003'], $this->codigos($comodin));

        $guionBajo = $this->actingAs($supervisor)
            ->get(route('tickets.index', ['q' => '_']));

        $guionBajo->assertOk();
        $this->assertSame([], $this->codigos($guionBajo));
    }

    public function test_tickets_can_be_filtered_by_state_priority_and_service(): void
    {
        $supervisor = $this->usuario('supervisor.demo@demo.test');

        $this->assertSame(
            ['TKT-2026-0001'],
            $this->codigos($this->actingAs($supervisor)->get(route('tickets.index', [
                'id_estado' => Ticket::ESTADO_ASIGNADO,
            ])))
        );

        $this->assertSame(
            ['TKT-2026-0002'],
            $this->codigos($this->actingAs($supervisor)->get(route('tickets.index', [
                'id_estado' => Ticket::ESTADO_EN_PROCESO,
            ])))
        );

        $prioridadAlta = Prioridad::where('nombre', 'Alta')->firstOrFail();
        $this->assertSame(
            ['TKT-2026-0001', 'TKT-2026-0002'],
            $this->codigos($this->actingAs($supervisor)->get(route('tickets.index', [
                'id_prioridad' => $prioridadAlta->id_prioridad,
            ])))
        );

        $servicioCorreo = Servicio::where('codigo_servicio', 'SRV-COR')->firstOrFail();
        $this->assertSame(
            ['TKT-2026-0002'],
            $this->codigos($this->actingAs($supervisor)->get(route('tickets.index', [
                'id_servicio' => $servicioCorreo->id_servicio,
            ])))
        );

        $servicioSistemas = Servicio::where('codigo_servicio', 'SRV-SIS')->firstOrFail();
        $this->assertSame(
            ['TKT-2026-0001'],
            $this->codigos($this->actingAs($supervisor)->get(route('tickets.index', [
                'id_servicio' => $servicioSistemas->id_servicio,
                'id_estado' => Ticket::ESTADO_ASIGNADO,
            ])))
        );
    }

    public function test_filters_respect_role_visibility_instead_of_exposing_other_tickets(): void
    {
        $solicitante = $this->usuario('docente.demo@demo.test');
        $tecnico = $this->usuario('tecnico1.demo@demo.test');
        $tecnicoSinTickets = $this->usuario('tecnico2.demo@demo.test');

        $servicioCorreo = Servicio::where('codigo_servicio', 'SRV-COR')->firstOrFail();
        $servicioImpresoras = Servicio::where('codigo_servicio', 'SRV-IMP')->firstOrFail();

        $this->assertSame(
            [],
            $this->codigos($this->actingAs($solicitante)->get(route('tickets.index', [
                'id_servicio' => $servicioCorreo->id_servicio,
            ])))
        );

        $this->assertSame(
            [],
            $this->codigos($this->actingAs($solicitante)->get(route('tickets.index', [
                'id_estado' => Ticket::ESTADO_EN_PROCESO,
            ])))
        );

        $this->assertSame(
            [],
            $this->codigos($this->actingAs($tecnico)->get(route('tickets.index', [
                'id_servicio' => $servicioImpresoras->id_servicio,
            ])))
        );

        $this->assertSame(
            [],
            $this->codigos($this->actingAs($tecnicoSinTickets)->get(route('tickets.index')))
        );
    }

    public function test_ticket_list_is_paginated_and_preserves_the_search_query(): void
    {
        $solicitante = $this->usuario('docente.demo@demo.test');
        $servicio = Servicio::where('codigo_servicio', 'SRV-SIS')->firstOrFail();
        $categoria = Categoria::where('nombre', 'Acceso y Credenciales Incorrectas')->firstOrFail();
        $prioridad = Prioridad::where('nombre', 'Media')->firstOrFail();

        foreach (range(1, 9) as $indice) {
            Ticket::create([
                'codigo_ticket' => sprintf('TKT-2026-10%02d', $indice),
                'id_solicitante' => $solicitante->id_usuario,
                'id_servicio' => $servicio->id_servicio,
                'id_categoria' => $categoria->id_categoria,
                'id_prioridad' => $prioridad->id_prioridad,
                'id_estado' => Ticket::ESTADO_ABIERTO,
                'asunto' => 'Ticket paginado numero '.$indice,
                'descripcion' => 'Descripción sintética para validar la paginación de la bandeja de tickets.',
            ]);
        }

        $primeraPagina = $this->actingAs($solicitante)
            ->get(route('tickets.index', ['q' => 'TKT-2026-']));

        $primeraPagina->assertOk();
        $paginador = $primeraPagina->viewData('tickets');
        $this->assertSame(11, $paginador->total());
        $this->assertCount(10, $paginador->items());
        $this->assertStringContainsString('q=TKT-2026-', $paginador->url(2));

        $segundaPagina = $this->actingAs($solicitante)
            ->get(route('tickets.index', ['q' => 'TKT-2026-', 'page' => 2]));

        $segundaPagina->assertOk();
        $paginadorPaginaDos = $segundaPagina->viewData('tickets');
        $this->assertSame(11, $paginadorPaginaDos->total());
        $this->assertCount(1, $paginadorPaginaDos->items());
    }

    private function usuario(string $email): Usuario
    {
        return Usuario::where('email', $email)->firstOrFail();
    }

    private function ticket(string $codigo): Ticket
    {
        return Ticket::where('codigo_ticket', $codigo)->firstOrFail();
    }

    /**
     * @return list<string>
     */
    private function codigos($response): array
    {
        return collect($response->viewData('tickets')->items())
            ->pluck('codigo_ticket')
            ->sort()
            ->values()
            ->all();
    }
}
