<?php

namespace Tests\Unit;

use App\Models\Estado;
use App\Models\Rol;
use App\Models\Ticket;
use App\Models\Usuario;
use App\Policies\TicketPolicy;
use Tests\TestCase;

class TicketPolicyTest extends TestCase
{
    private TicketPolicy $policy;

    protected function setUp(): void
    {
        parent::setUp();

        $this->policy = new TicketPolicy;
    }

    public function test_view_allows_privileged_roles_owner_and_assigned_technician(): void
    {
        $ticket = $this->ticket(idSolicitante: 10, idTecnico: 20);

        $this->assertTrue($this->policy->view($this->usuario('Administrador', 1), $ticket));
        $this->assertTrue($this->policy->view($this->usuario('Supervisor', 2), $ticket));
        $this->assertTrue($this->policy->view($this->usuario('Solicitante', 10), $ticket));
        $this->assertTrue($this->policy->view($this->usuario('Tecnico', 20), $ticket));

        $this->assertFalse($this->policy->view($this->usuario('Solicitante', 11), $ticket));
        $this->assertFalse($this->policy->view($this->usuario('Tecnico', 21), $ticket));
    }

    public function test_update_allows_admin_or_owner_of_an_open_ticket(): void
    {
        $abierto = $this->ticket(idSolicitante: 10, estado: Ticket::ESTADO_ABIERTO);
        $asignado = $this->ticket(idSolicitante: 10, estado: Ticket::ESTADO_ASIGNADO);

        $this->assertTrue($this->policy->update($this->usuario('Administrador', 1), $asignado));
        $this->assertTrue($this->policy->update($this->usuario('Solicitante', 10), $abierto));
        $this->assertFalse($this->policy->update($this->usuario('Solicitante', 10), $asignado));
        $this->assertFalse($this->policy->update($this->usuario('Solicitante', 11), $abierto));
        $this->assertFalse($this->policy->update($this->usuario('Supervisor', 2), $abierto));
        $this->assertFalse($this->policy->update($this->usuario('Tecnico', 20), $abierto));
    }

    public function test_delete_is_admin_only_and_create_is_available_to_all_roles(): void
    {
        $ticket = $this->ticket();

        $this->assertTrue($this->policy->delete($this->usuario('Administrador', 1), $ticket));
        $this->assertFalse($this->policy->delete($this->usuario('Supervisor', 2), $ticket));
        $this->assertFalse($this->policy->delete($this->usuario('Tecnico', 20), $ticket));
        $this->assertFalse($this->policy->delete($this->usuario('Solicitante', 10), $ticket));

        foreach (['Administrador', 'Supervisor', 'Tecnico', 'Solicitante'] as $rol) {
            $this->assertTrue($this->policy->create($this->usuario($rol, 1)));
        }
    }

    public function test_assign_is_restricted_to_privileged_roles_and_open_workflow_states(): void
    {
        foreach ([
            Ticket::ESTADO_ABIERTO,
            Ticket::ESTADO_ASIGNADO,
            Ticket::ESTADO_EN_PROCESO,
        ] as $estado) {
            $ticket = $this->ticket(estado: $estado);

            $this->assertTrue($this->policy->assign($this->usuario('Administrador', 1), $ticket));
            $this->assertTrue($this->policy->assign($this->usuario('Supervisor', 2), $ticket));
            $this->assertFalse($this->policy->assign($this->usuario('Tecnico', 20), $ticket));
            $this->assertFalse($this->policy->assign($this->usuario('Solicitante', 10), $ticket));
        }

        foreach ([Ticket::ESTADO_RESUELTO, Ticket::ESTADO_CERRADO] as $estado) {
            $ticket = $this->ticket(estado: $estado);

            $this->assertFalse($this->policy->assign($this->usuario('Administrador', 1), $ticket));
            $this->assertFalse($this->policy->assign($this->usuario('Supervisor', 2), $ticket));
        }
    }

    public function test_update_status_enforces_the_role_specific_workflow(): void
    {
        $admin = $this->usuario('Administrador', 1);
        $supervisor = $this->usuario('Supervisor', 2);
        $tecnico = $this->usuario('Tecnico', 20);
        $otroTecnico = $this->usuario('Tecnico', 21);
        $propietario = $this->usuario('Solicitante', 10);
        $ajeno = $this->usuario('Solicitante', 11);

        $asignado = $this->ticket(idSolicitante: 10, idTecnico: 20, estado: Ticket::ESTADO_ASIGNADO);
        $enProceso = $this->ticket(idSolicitante: 10, idTecnico: 20, estado: Ticket::ESTADO_EN_PROCESO);
        $resuelto = $this->ticket(idSolicitante: 10, idTecnico: 20, estado: Ticket::ESTADO_RESUELTO);
        $cerrado = $this->ticket(idSolicitante: 10, idTecnico: 20, estado: Ticket::ESTADO_CERRADO);
        $abiertoSinTecnico = $this->ticket(idSolicitante: 10, idTecnico: null);

        $this->assertFalse($this->policy->updateStatus($admin, $asignado, $this->estado(Ticket::ESTADO_ASIGNADO)));
        $this->assertTrue($this->policy->updateStatus($admin, $asignado, $this->estado(Ticket::ESTADO_RESUELTO)));
        $this->assertTrue($this->policy->updateStatus($supervisor, $asignado, $this->estado(Ticket::ESTADO_EN_PROCESO)));
        $this->assertFalse($this->policy->updateStatus($admin, $asignado, $this->estado(Ticket::ESTADO_ABIERTO)));
        $this->assertFalse($this->policy->updateStatus($admin, $cerrado, $this->estado(Ticket::ESTADO_EN_PROCESO)));
        $this->assertFalse($this->policy->updateStatus($admin, $abiertoSinTecnico, $this->estado(Ticket::ESTADO_ASIGNADO)));

        $this->assertTrue($this->policy->updateStatus($tecnico, $asignado, $this->estado(Ticket::ESTADO_EN_PROCESO)));
        $this->assertTrue($this->policy->updateStatus($tecnico, $enProceso, $this->estado(Ticket::ESTADO_RESUELTO)));
        $this->assertFalse($this->policy->updateStatus($tecnico, $asignado, $this->estado(Ticket::ESTADO_RESUELTO)));
        $this->assertFalse($this->policy->updateStatus($tecnico, $enProceso, $this->estado(Ticket::ESTADO_ASIGNADO)));
        $this->assertFalse($this->policy->updateStatus($otroTecnico, $asignado, $this->estado(Ticket::ESTADO_EN_PROCESO)));

        $this->assertTrue($this->policy->updateStatus($propietario, $resuelto, $this->estado(Ticket::ESTADO_CERRADO)));
        $this->assertFalse($this->policy->updateStatus($propietario, $asignado, $this->estado(Ticket::ESTADO_CERRADO)));
        $this->assertFalse($this->policy->updateStatus($ajeno, $resuelto, $this->estado(Ticket::ESTADO_CERRADO)));
    }

    public function test_comments_are_allowed_to_participants_until_the_ticket_is_closed(): void
    {
        $abierto = $this->ticket(idSolicitante: 10, idTecnico: 20, estado: Ticket::ESTADO_EN_PROCESO);
        $cerrado = $this->ticket(idSolicitante: 10, idTecnico: 20, estado: Ticket::ESTADO_CERRADO);

        $this->assertTrue($this->policy->comment($this->usuario('Administrador', 1), $abierto));
        $this->assertTrue($this->policy->comment($this->usuario('Supervisor', 2), $abierto));
        $this->assertTrue($this->policy->comment($this->usuario('Solicitante', 10), $abierto));
        $this->assertTrue($this->policy->comment($this->usuario('Tecnico', 20), $abierto));
        $this->assertFalse($this->policy->comment($this->usuario('Solicitante', 11), $abierto));
        $this->assertFalse($this->policy->comment($this->usuario('Tecnico', 21), $abierto));
        $this->assertFalse($this->policy->comment($this->usuario('Administrador', 1), $cerrado));
    }

    public function test_rag_rules_respect_assignment_and_closed_state(): void
    {
        $abierto = $this->ticket(idSolicitante: 10, idTecnico: 20, estado: Ticket::ESTADO_ASIGNADO);
        $cerrado = $this->ticket(idSolicitante: 10, idTecnico: 20, estado: Ticket::ESTADO_CERRADO);

        $this->assertTrue($this->policy->viewRag($this->usuario('Administrador', 1), $abierto));
        $this->assertTrue($this->policy->viewRag($this->usuario('Supervisor', 2), $abierto));
        $this->assertTrue($this->policy->viewRag($this->usuario('Tecnico', 20), $abierto));
        $this->assertFalse($this->policy->viewRag($this->usuario('Tecnico', 21), $abierto));
        $this->assertFalse($this->policy->viewRag($this->usuario('Solicitante', 10), $abierto));
        $this->assertFalse($this->policy->viewRag($this->usuario('Evaluador', 1), $cerrado));

        $this->assertTrue($this->policy->generateRag($this->usuario('Administrador', 1), $abierto));
        $this->assertTrue($this->policy->generateRag($this->usuario('Supervisor', 2), $abierto));
        $this->assertTrue($this->policy->generateRag($this->usuario('Tecnico', 20), $abierto));
        $this->assertFalse($this->policy->generateRag($this->usuario('Tecnico', 21), $abierto));
        $this->assertFalse($this->policy->generateRag($this->usuario('Solicitante', 10), $abierto));
        $this->assertFalse($this->policy->generateRag($this->usuario('Administrador', 1), $cerrado));
        $this->assertFalse($this->policy->decideRag($this->usuario('Supervisor', 2), $cerrado));
    }

    private function usuario(string $rol, int $id): Usuario
    {
        $usuario = new Usuario;
        $usuario->id_usuario = $id;
        $usuario->setRelation('rol', new Rol(['nombre' => $rol]));

        return $usuario;
    }

    private function ticket(
        int $idSolicitante = 10,
        ?int $idTecnico = 20,
        int $estado = Ticket::ESTADO_ABIERTO
    ): Ticket {
        $ticket = new Ticket;
        $ticket->id_solicitante = $idSolicitante;
        $ticket->id_tecnico_asignado = $idTecnico;
        $ticket->id_estado = $estado;

        return $ticket;
    }

    private function estado(int $id): Estado
    {
        $estado = new Estado;
        $estado->id_estado = $id;

        return $estado;
    }
}
