<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\Prioridad;
use App\Models\Servicio;
use App\Models\Ticket;
use App\Models\TicketHistorial;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TicketWorkflowValidationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_assignment_rejects_users_without_the_technician_role_or_inactive_technicians(): void
    {
        $supervisor = $this->usuario('supervisor.demo@demo.test');
        $ticket = $this->ticket('TKT-2026-0003');
        $prioridad = Prioridad::where('nombre', 'Alta')->firstOrFail();

        $this->actingAs($supervisor)->post(route('tickets.assign', $ticket), [
            'id_tecnico_asignado' => $supervisor->id_usuario,
            'id_prioridad' => $prioridad->id_prioridad,
        ])->assertSessionHasErrors('id_tecnico_asignado');

        $tecnicoInactivo = $this->usuario('tecnico2.demo@demo.test');
        $tecnicoInactivo->update(['activo' => false]);

        $this->actingAs($supervisor)->post(route('tickets.assign', $ticket), [
            'id_tecnico_asignado' => $tecnicoInactivo->id_usuario,
            'id_prioridad' => $prioridad->id_prioridad,
        ])->assertSessionHasErrors('id_tecnico_asignado');

        $ticket->refresh();
        $this->assertNull($ticket->id_tecnico_asignado);
        $this->assertSame(Ticket::ESTADO_ABIERTO, (int) $ticket->id_estado);
    }

    public function test_final_state_tickets_cannot_be_reassigned(): void
    {
        $supervisor = $this->usuario('supervisor.demo@demo.test');
        $tecnico = $this->usuario('tecnico2.demo@demo.test');
        $prioridad = Prioridad::where('nombre', 'Media')->firstOrFail();
        $ticket = $this->ticket('TKT-2026-0001');
        $ticket->update(['id_estado' => Ticket::ESTADO_RESUELTO]);

        $this->actingAs($supervisor)->post(route('tickets.assign', $ticket), [
            'id_tecnico_asignado' => $tecnico->id_usuario,
            'id_prioridad' => $prioridad->id_prioridad,
        ])->assertForbidden();

        $ticket->refresh();
        $this->assertSame(Ticket::ESTADO_RESUELTO, (int) $ticket->id_estado);
        $this->assertSame('tecnico1.demo@demo.test', $ticket->tecnicoAsignado?->email);
    }

    public function test_reassignment_keeps_the_state_and_records_a_follow_up(): void
    {
        $supervisor = $this->usuario('supervisor.demo@demo.test');
        $tecnico = $this->usuario('tecnico2.demo@demo.test');
        $prioridad = Prioridad::where('nombre', 'Media')->firstOrFail();
        $ticket = $this->ticket('TKT-2026-0002');
        $historialAntes = TicketHistorial::where('id_ticket', $ticket->id_ticket)->count();

        $this->actingAs($supervisor)->post(route('tickets.assign', $ticket), [
            'id_tecnico_asignado' => $tecnico->id_usuario,
            'id_prioridad' => $prioridad->id_prioridad,
            'observacion' => 'Reasignación por carga de trabajo del técnico.',
        ])->assertRedirect(route('tickets.show', $ticket));

        $ticket->refresh();
        $this->assertSame(Ticket::ESTADO_EN_PROCESO, (int) $ticket->id_estado);
        $this->assertSame($tecnico->id_usuario, (int) $ticket->id_tecnico_asignado);
        $this->assertSame($historialAntes, TicketHistorial::where('id_ticket', $ticket->id_ticket)->count());

        $this->assertDatabaseHas('ticket_seguimiento', [
            'id_ticket' => $ticket->id_ticket,
            'id_usuario' => $supervisor->id_usuario,
            'tipo_registro' => 'Comentario',
            'comentario' => 'Reasignación de técnico: '.$tecnico->nombre_completo.' (prioridad Media).',
        ]);
        $this->assertDatabaseHas('auditoria', [
            'accion' => 'ASIGNAR_TECNICO',
            'id_usuario' => $supervisor->id_usuario,
        ]);
    }

    public function test_technician_cannot_skip_or_reverse_workflow_states(): void
    {
        $tecnico = $this->usuario('tecnico1.demo@demo.test');

        $asignado = $this->ticket('TKT-2026-0001');
        $this->actingAs($tecnico)->post(route('tickets.status', $asignado), [
            'id_estado' => Ticket::ESTADO_RESUELTO,
            'solucion_aplicada' => 'Intento de saltar el estado En Proceso.',
        ])->assertForbidden();

        $enProceso = $this->ticket('TKT-2026-0002');
        $this->actingAs($tecnico)->post(route('tickets.status', $enProceso), [
            'id_estado' => Ticket::ESTADO_ASIGNADO,
            'observacion' => 'Intento de retroceder el flujo.',
        ])->assertForbidden();

        $this->actingAs($tecnico)->post(route('tickets.status', $enProceso), [
            'id_estado' => Ticket::ESTADO_CERRADO,
            'observacion' => 'El técnico no puede cerrar directamente.',
        ])->assertForbidden();

        $this->assertSame(Ticket::ESTADO_ASIGNADO, (int) $asignado->fresh()->id_estado);
        $this->assertSame(Ticket::ESTADO_EN_PROCESO, (int) $enProceso->fresh()->id_estado);
    }

    public function test_closed_tickets_cannot_be_reopened_by_privileged_roles(): void
    {
        $supervisor = $this->usuario('supervisor.demo@demo.test');
        $admin = $this->usuario('admin.demo@demo.test');
        $ticket = $this->ticket('TKT-2026-0001');
        $ticket->update([
            'id_estado' => Ticket::ESTADO_CERRADO,
            'solucion_aplicada' => 'Solución previa registrada.',
        ]);

        $this->actingAs($supervisor)->post(route('tickets.status', $ticket), [
            'id_estado' => Ticket::ESTADO_EN_PROCESO,
            'observacion' => 'Intento de reapertura por supervisión.',
        ])->assertForbidden();

        $this->actingAs($admin)->post(route('tickets.status', $ticket), [
            'id_estado' => Ticket::ESTADO_ABIERTO,
            'observacion' => 'Intento de reapertura por administración.',
        ])->assertForbidden();

        $this->assertSame(Ticket::ESTADO_CERRADO, (int) $ticket->fresh()->id_estado);
    }

    public function test_status_payload_is_validated_server_side(): void
    {
        $supervisor = $this->usuario('supervisor.demo@demo.test');
        $ticket = $this->ticket('TKT-2026-0001');

        $this->actingAs($supervisor)
            ->post(route('tickets.status', $ticket), [])
            ->assertSessionHasErrors('id_estado');

        $this->actingAs($supervisor)
            ->post(route('tickets.status', $ticket), ['id_estado' => 999999])
            ->assertSessionHasErrors('id_estado');

        $this->assertSame(Ticket::ESTADO_ASIGNADO, (int) $ticket->fresh()->id_estado);
    }

    public function test_comment_length_is_validated_and_closed_tickets_reject_comments(): void
    {
        $propietario = $this->usuario('docente.demo@demo.test');
        $admin = $this->usuario('admin.demo@demo.test');
        $ticket = $this->ticket('TKT-2026-0001');

        $this->actingAs($propietario)
            ->post(route('tickets.comment', $ticket), ['comentario' => ''])
            ->assertSessionHasErrors('comentario');

        $this->actingAs($propietario)
            ->post(route('tickets.comment', $ticket), ['comentario' => 'ab'])
            ->assertSessionHasErrors('comentario');

        $this->actingAs($propietario)
            ->post(route('tickets.comment', $ticket), ['comentario' => str_repeat('a', 2001)])
            ->assertSessionHasErrors('comentario');

        $ticket->update(['id_estado' => Ticket::ESTADO_CERRADO]);

        $this->actingAs($propietario)
            ->post(route('tickets.comment', $ticket), ['comentario' => 'Comentario posterior al cierre.'])
            ->assertForbidden();

        $this->actingAs($admin)
            ->post(route('tickets.comment', $ticket), ['comentario' => 'Comentario administrativo posterior al cierre.'])
            ->assertForbidden();
    }

    public function test_evidence_upload_limits_are_enforced(): void
    {
        Storage::fake('local');
        $solicitante = $this->usuario('docente.demo@demo.test');

        $demasiados = array_map(
            fn (int $indice) => UploadedFile::fake()->create("evidencia-{$indice}.jpg", 10, 'image/jpeg'),
            range(1, 6)
        );

        $this->actingAs($solicitante)
            ->post(route('tickets.store'), $this->datosTicket(['evidencias' => $demasiados]))
            ->assertSessionHasErrors('evidencias');

        $this->assertDatabaseCount('tickets', 3);

        $this->actingAs($solicitante)
            ->post(route('tickets.store'), $this->datosTicket([
                'evidencias' => [UploadedFile::fake()->create('grande.jpg', 3072, 'image/jpeg')],
            ]))
            ->assertSessionHasErrors('evidencias.0');

        $this->assertDatabaseCount('tickets', 3);
    }

    private function usuario(string $email): Usuario
    {
        return Usuario::where('email', $email)->firstOrFail();
    }

    private function ticket(string $codigo): Ticket
    {
        return Ticket::where('codigo_ticket', $codigo)->firstOrFail();
    }

    private function datosTicket(array $overrides = []): array
    {
        $servicio = Servicio::where('codigo_servicio', 'SRV-SIS')->firstOrFail();
        $categoria = Categoria::where('nombre', 'Acceso y Credenciales Incorrectas')->firstOrFail();
        $prioridad = Prioridad::where('nombre', 'Alta')->firstOrFail();

        return array_merge([
            'id_servicio' => $servicio->id_servicio,
            'id_categoria' => $categoria->id_categoria,
            'id_prioridad' => $prioridad->id_prioridad,
            'asunto' => 'No puedo acceder al sistema académico',
            'descripcion' => 'Al ingresar mis credenciales aparece un mensaje de usuario o contraseña incorrectos en el sistema académico.',
        ], $overrides);
    }
}
