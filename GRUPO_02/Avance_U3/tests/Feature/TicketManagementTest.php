<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\Prioridad;
use App\Models\Servicio;
use App\Models\Ticket;
use App\Models\TicketEvidencia;
use App\Models\TicketHistorial;
use App\Models\TicketSeguimiento;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TicketManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_guests_are_redirected_from_tickets(): void
    {
        $this->get(route('tickets.index'))->assertRedirect(route('login'));
        $this->get(route('tickets.create'))->assertRedirect(route('login'));
    }

    public function test_solicitante_can_create_a_ticket(): void
    {
        $usuario = $this->usuario('docente.demo@demo.test');

        $response = $this->actingAs($usuario)->post(route('tickets.store'), $this->datosTicket());

        $ticket = Ticket::query()->latest('id_ticket')->firstOrFail();

        $response->assertRedirect(route('tickets.show', $ticket));
        $this->assertMatchesRegularExpression('/^TKT-\d{4}-\d{4}$/', $ticket->codigo_ticket);
        $this->assertSame($usuario->id_usuario, $ticket->id_solicitante);
        $this->assertSame(Ticket::ESTADO_ABIERTO, (int) $ticket->id_estado);
        $this->assertDatabaseHas('ticket_historial', [
            'id_ticket' => $ticket->id_ticket,
            'id_estado_anterior' => null,
            'id_estado_nuevo' => Ticket::ESTADO_ABIERTO,
        ]);
        $this->assertDatabaseHas('auditoria', [
            'accion' => 'REGISTRO_TICKET',
            'id_usuario' => $usuario->id_usuario,
        ]);
    }

    public function test_ticket_creation_requires_server_side_validation(): void
    {
        $usuario = $this->usuario('docente.demo@demo.test');

        $response = $this->actingAs($usuario)->post(route('tickets.store'), []);

        $response->assertSessionHasErrors(['id_servicio', 'id_categoria', 'id_prioridad', 'asunto', 'descripcion']);
        $this->assertDatabaseCount('tickets', 3);
    }

    public function test_category_must_belong_to_selected_service(): void
    {
        $usuario = $this->usuario('docente.demo@demo.test');
        $servicio = Servicio::where('codigo_servicio', 'SRV-SIS')->firstOrFail();
        $categoriaCorreo = Categoria::where('nombre', 'Sincronización y Bloqueo de Correo')->firstOrFail();
        $prioridad = Prioridad::where('nombre', 'Alta')->firstOrFail();

        $response = $this->actingAs($usuario)->post(route('tickets.store'), [
            'id_servicio' => $servicio->id_servicio,
            'id_categoria' => $categoriaCorreo->id_categoria,
            'id_prioridad' => $prioridad->id_prioridad,
            'asunto' => 'Categoría incorrecta para el servicio',
            'descripcion' => 'Esta combinación de servicio y categoría no debe ser aceptada por el sistema.',
        ]);

        $response->assertSessionHasErrors('id_categoria');
        $this->assertDatabaseCount('tickets', 3);
    }

    public function test_evidence_must_have_an_allowed_file_type(): void
    {
        Storage::fake('local');
        $usuario = $this->usuario('docente.demo@demo.test');

        $response = $this->actingAs($usuario)->post(route('tickets.store'), $this->datosTicket([
            'evidencias' => [UploadedFile::fake()->create('malware.exe', 10, 'application/octet-stream')],
        ]));

        $response->assertSessionHasErrors('evidencias.0');
        $this->assertDatabaseCount('tickets', 3);
    }

    public function test_ticket_creation_stores_evidence(): void
    {
        Storage::fake('local');
        $usuario = $this->usuario('docente.demo@demo.test');

        $response = $this->actingAs($usuario)->post(route('tickets.store'), $this->datosTicket([
            'evidencias' => [UploadedFile::fake()->create('captura.png', 300, 'image/png')],
        ]));

        $ticket = Ticket::query()->latest('id_ticket')->firstOrFail();
        $evidencia = TicketEvidencia::where('id_ticket', $ticket->id_ticket)->firstOrFail();

        $response->assertRedirect(route('tickets.show', $ticket));
        $this->assertSame('captura.png', $evidencia->nombre_original);
        $this->assertSame('png', $evidencia->extension);
        Storage::disk('local')->assertExists($evidencia->ruta_archivo);
    }

    public function test_solicitante_only_sees_own_tickets(): void
    {
        $usuario = $this->usuario('docente.demo@demo.test');

        $response = $this->actingAs($usuario)->get(route('tickets.index'));

        $response->assertOk();
        $response->assertSee('TKT-2026-0001');
        $response->assertSee('TKT-2026-0003');
        $response->assertDontSee('TKT-2026-0002');
    }

    public function test_technician_only_sees_assigned_tickets(): void
    {
        $usuario = $this->usuario('tecnico1.demo@demo.test');

        $response = $this->actingAs($usuario)->get(route('tickets.index'));

        $response->assertOk();
        $response->assertSee('TKT-2026-0001');
        $response->assertSee('TKT-2026-0002');
        $response->assertDontSee('TKT-2026-0003');
    }

    public function test_supervisor_and_admin_see_all_tickets(): void
    {
        foreach (['supervisor.demo@demo.test', 'admin.demo@demo.test'] as $email) {
            $response = $this->actingAs($this->usuario($email))->get(route('tickets.index'));

            $response->assertOk();
            $response->assertSee('TKT-2026-0001');
            $response->assertSee('TKT-2026-0002');
            $response->assertSee('TKT-2026-0003');
        }
    }

    public function test_solicitante_cannot_view_another_users_ticket(): void
    {
        $usuario = $this->usuario('docente.demo@demo.test');
        $ticketAjeno = $this->ticket('TKT-2026-0002');

        $this->actingAs($usuario)
            ->get(route('tickets.show', $ticketAjeno))
            ->assertForbidden();
    }

    public function test_solicitante_can_view_own_ticket(): void
    {
        $usuario = $this->usuario('docente.demo@demo.test');
        $ticket = $this->ticket('TKT-2026-0003');

        $this->actingAs($usuario)
            ->get(route('tickets.show', $ticket))
            ->assertOk()
            ->assertSee('TKT-2026-0003');
    }

    public function test_supervisor_can_assign_a_technician(): void
    {
        $supervisor = $this->usuario('supervisor.demo@demo.test');
        $tecnico = $this->usuario('tecnico2.demo@demo.test');
        $prioridad = Prioridad::where('nombre', 'Alta')->firstOrFail();
        $ticket = $this->ticket('TKT-2026-0003');

        $response = $this->actingAs($supervisor)->post(route('tickets.assign', $ticket), [
            'id_tecnico_asignado' => $tecnico->id_usuario,
            'id_prioridad' => $prioridad->id_prioridad,
            'observacion' => 'Asignado por especialidad de impresoras.',
        ]);

        $response->assertRedirect(route('tickets.show', $ticket));

        $ticket->refresh();
        $this->assertSame($tecnico->id_usuario, (int) $ticket->id_tecnico_asignado);
        $this->assertSame($supervisor->id_usuario, (int) $ticket->id_supervisor_asignador);
        $this->assertSame(Ticket::ESTADO_ASIGNADO, (int) $ticket->id_estado);
        $this->assertNotNull($ticket->fecha_asignacion);
        $this->assertDatabaseHas('ticket_historial', [
            'id_ticket' => $ticket->id_ticket,
            'id_estado_anterior' => Ticket::ESTADO_ABIERTO,
            'id_estado_nuevo' => Ticket::ESTADO_ASIGNADO,
        ]);
        $this->assertDatabaseHas('auditoria', [
            'accion' => 'ASIGNAR_TECNICO',
            'id_usuario' => $supervisor->id_usuario,
        ]);
    }

    public function test_technician_cannot_assign_tickets(): void
    {
        $tecnico = $this->usuario('tecnico1.demo@demo.test');
        $ticket = $this->ticket('TKT-2026-0003');
        $prioridad = Prioridad::where('nombre', 'Alta')->firstOrFail();

        $this->actingAs($tecnico)->post(route('tickets.assign', $ticket), [
            'id_tecnico_asignado' => $tecnico->id_usuario,
            'id_prioridad' => $prioridad->id_prioridad,
        ])->assertForbidden();
    }

    public function test_technician_can_advance_assigned_ticket_and_register_solution(): void
    {
        $tecnico = $this->usuario('tecnico1.demo@demo.test');
        $ticket = $this->ticket('TKT-2026-0001');

        $this->actingAs($tecnico)->post(route('tickets.status', $ticket), [
            'id_estado' => Ticket::ESTADO_EN_PROCESO,
            'diagnostico_tecnico' => 'Cuenta bloqueada por intentos fallidos acumulados.',
            'observacion' => 'Se inicia diagnóstico del bloqueo.',
        ])->assertRedirect(route('tickets.show', $ticket));

        $ticket->refresh();
        $this->assertSame(Ticket::ESTADO_EN_PROCESO, (int) $ticket->id_estado);
        $this->assertNotNull($ticket->diagnostico_tecnico);

        $this->actingAs($tecnico)->post(route('tickets.status', $ticket), [
            'id_estado' => Ticket::ESTADO_RESUELTO,
            'solucion_aplicada' => 'Se reinició el contador de intentos y se generó una clave temporal.',
            'observacion' => 'Solución aplicada y validada con el usuario.',
        ])->assertRedirect(route('tickets.show', $ticket));

        $ticket->refresh();
        $this->assertSame(Ticket::ESTADO_RESUELTO, (int) $ticket->id_estado);
        $this->assertNotNull($ticket->solucion_aplicada);
        $this->assertNotNull($ticket->fecha_resolucion);
        $this->assertDatabaseHas('ticket_historial', [
            'id_ticket' => $ticket->id_ticket,
            'id_estado_anterior' => Ticket::ESTADO_ASIGNADO,
            'id_estado_nuevo' => Ticket::ESTADO_EN_PROCESO,
        ]);
        $this->assertDatabaseHas('ticket_seguimiento', [
            'id_ticket' => $ticket->id_ticket,
            'tipo_registro' => 'Solucion',
        ]);
        $this->assertDatabaseHas('auditoria', [
            'accion' => 'CAMBIO_ESTADO',
            'id_usuario' => $tecnico->id_usuario,
        ]);
    }

    public function test_resolving_a_ticket_requires_a_solution(): void
    {
        $supervisor = $this->usuario('supervisor.demo@demo.test');
        $ticket = $this->ticket('TKT-2026-0001');

        $response = $this->actingAs($supervisor)->post(route('tickets.status', $ticket), [
            'id_estado' => Ticket::ESTADO_RESUELTO,
        ]);

        $response->assertSessionHasErrors('solucion_aplicada');
        $this->assertSame(Ticket::ESTADO_ASIGNADO, (int) $ticket->fresh()->id_estado);
    }

    public function test_technician_cannot_update_unassigned_ticket(): void
    {
        $tecnico = $this->usuario('tecnico1.demo@demo.test');
        $ticket = $this->ticket('TKT-2026-0003');

        $this->actingAs($tecnico)->post(route('tickets.status', $ticket), [
            'id_estado' => Ticket::ESTADO_EN_PROCESO,
            'diagnostico_tecnico' => 'Intento no autorizado.',
        ])->assertForbidden();
    }

    public function test_solicitante_can_close_a_resolved_ticket(): void
    {
        $usuario = $this->usuario('docente.demo@demo.test');
        $ticket = $this->ticket('TKT-2026-0001');
        $ticket->update([
            'id_estado' => Ticket::ESTADO_RESUELTO,
            'solucion_aplicada' => 'Solución registrada por soporte.',
            'fecha_resolucion' => now(),
        ]);

        $this->actingAs($usuario)->post(route('tickets.status', $ticket), [
            'id_estado' => Ticket::ESTADO_CERRADO,
            'observacion' => 'Conforme con la solución.',
        ])->assertRedirect(route('tickets.show', $ticket));

        $this->assertSame(Ticket::ESTADO_CERRADO, (int) $ticket->fresh()->id_estado);
        $this->assertDatabaseHas('ticket_historial', [
            'id_ticket' => $ticket->id_ticket,
            'id_estado_anterior' => Ticket::ESTADO_RESUELTO,
            'id_estado_nuevo' => Ticket::ESTADO_CERRADO,
        ]);
    }

    public function test_solicitante_cannot_close_an_open_ticket(): void
    {
        $usuario = $this->usuario('docente.demo@demo.test');
        $ticket = $this->ticket('TKT-2026-0003');

        $this->actingAs($usuario)->post(route('tickets.status', $ticket), [
            'id_estado' => Ticket::ESTADO_CERRADO,
        ])->assertForbidden();
    }

    public function test_solicitante_can_edit_own_open_ticket(): void
    {
        $usuario = $this->usuario('docente.demo@demo.test');
        $ticket = $this->ticket('TKT-2026-0003');

        $datos = $this->datosTicket([
            'id_servicio' => $ticket->id_servicio,
            'id_categoria' => $ticket->id_categoria,
            'id_prioridad' => $ticket->id_prioridad,
            'asunto' => 'Impresora de red no imprime actas actualizado',
        ]);

        $this->actingAs($usuario)
            ->put(route('tickets.update', $ticket), $datos)
            ->assertRedirect(route('tickets.show', $ticket));

        $this->assertSame('Impresora de red no imprime actas actualizado', $ticket->fresh()->asunto);
    }

    public function test_solicitante_cannot_edit_an_assigned_ticket(): void
    {
        $usuario = $this->usuario('docente.demo@demo.test');
        $ticket = $this->ticket('TKT-2026-0001');

        $datos = $this->datosTicket([
            'id_servicio' => $ticket->id_servicio,
            'id_categoria' => $ticket->id_categoria,
            'id_prioridad' => $ticket->id_prioridad,
            'asunto' => 'Intento de edición posterior a la asignación',
        ]);

        $this->actingAs($usuario)
            ->put(route('tickets.update', $ticket), $datos)
            ->assertForbidden();
    }

    public function test_admin_can_edit_any_ticket(): void
    {
        $admin = $this->usuario('admin.demo@demo.test');
        $ticket = $this->ticket('TKT-2026-0002');

        $datos = $this->datosTicket([
            'id_servicio' => $ticket->id_servicio,
            'id_categoria' => $ticket->id_categoria,
            'id_prioridad' => $ticket->id_prioridad,
            'asunto' => 'Correo institucional bloqueado - revisión administrativa',
        ]);

        $this->actingAs($admin)
            ->put(route('tickets.update', $ticket), $datos)
            ->assertRedirect(route('tickets.show', $ticket));

        $this->assertSame('Correo institucional bloqueado - revisión administrativa', $ticket->fresh()->asunto);
    }

    public function test_only_admin_can_delete_tickets(): void
    {
        $supervisor = $this->usuario('supervisor.demo@demo.test');
        $ticket = $this->ticket('TKT-2026-0003');

        $this->actingAs($supervisor)
            ->delete(route('tickets.destroy', $ticket))
            ->assertForbidden();

        $this->assertDatabaseHas('tickets', ['id_ticket' => $ticket->id_ticket]);

        $admin = $this->usuario('admin.demo@demo.test');

        $this->actingAs($admin)
            ->delete(route('tickets.destroy', $ticket))
            ->assertRedirect(route('tickets.index'));

        $this->assertDatabaseMissing('tickets', ['id_ticket' => $ticket->id_ticket]);
        $this->assertDatabaseHas('auditoria', [
            'accion' => 'ELIMINAR_TICKET',
            'id_usuario' => $admin->id_usuario,
        ]);
    }

    public function test_deleting_a_ticket_removes_its_evidence_files(): void
    {
        Storage::fake('local');
        $admin = $this->usuario('admin.demo@demo.test');
        $ticket = $this->ticket('TKT-2026-0003');
        $ruta = 'ticket_evidencias/'.$ticket->id_ticket.'/evidencia.pdf';

        Storage::disk('local')->put($ruta, 'contenido de prueba');
        TicketEvidencia::create([
            'id_ticket' => $ticket->id_ticket,
            'nombre_original' => 'evidencia.pdf',
            'ruta_archivo' => $ruta,
            'extension' => 'pdf',
            'tamano_kb' => 1,
        ]);

        $this->actingAs($admin)
            ->delete(route('tickets.destroy', $ticket))
            ->assertRedirect(route('tickets.index'));

        Storage::disk('local')->assertMissing($ruta);
    }

    public function test_unrelated_users_cannot_comment_and_participants_can(): void
    {
        $propietario = $this->usuario('docente.demo@demo.test');
        $tecnico = $this->usuario('tecnico1.demo@demo.test');
        $ajeno = $this->usuario('registro.demo@demo.test');
        $ticket = $this->ticket('TKT-2026-0001');
        $comentariosPrevios = TicketSeguimiento::where('id_ticket', $ticket->id_ticket)
            ->where('tipo_registro', 'Comentario')
            ->count();

        $this->actingAs($ajeno)->post(route('tickets.comment', $ticket), [
            'comentario' => 'Comentario no autorizado.',
        ])->assertForbidden();

        $this->actingAs($propietario)->post(route('tickets.comment', $ticket), [
            'comentario' => 'Aporto información adicional sobre la incidencia.',
        ])->assertRedirect(route('tickets.show', $ticket));

        $this->actingAs($tecnico)->post(route('tickets.comment', $ticket), [
            'comentario' => 'Se revisará el caso en la siguiente ventana de soporte.',
        ])->assertRedirect(route('tickets.show', $ticket));

        $this->assertSame($comentariosPrevios + 2, TicketSeguimiento::where('id_ticket', $ticket->id_ticket)
            ->where('tipo_registro', 'Comentario')
            ->count());
    }

    public function test_evidence_download_is_restricted_to_ticket_participants(): void
    {
        Storage::fake('local');
        $propietario = $this->usuario('docente.demo@demo.test');
        $ajeno = $this->usuario('registro.demo@demo.test');
        $ticket = $this->ticket('TKT-2026-0003');
        $ruta = 'ticket_evidencias/'.$ticket->id_ticket.'/captura.png';

        Storage::disk('local')->put($ruta, 'imagen de prueba');
        $evidencia = TicketEvidencia::create([
            'id_ticket' => $ticket->id_ticket,
            'nombre_original' => 'captura.png',
            'ruta_archivo' => $ruta,
            'extension' => 'png',
            'tamano_kb' => 1,
        ]);

        $this->actingAs($ajeno)
            ->get(route('tickets.evidence.download', [$ticket, $evidencia]))
            ->assertForbidden();

        $this->actingAs($propietario)
            ->get(route('tickets.evidence.download', [$ticket, $evidencia]))
            ->assertDownload('captura.png');
    }

    public function test_ticket_history_records_initial_state(): void
    {
        $ticket = $this->ticket('TKT-2026-0003');

        $this->assertDatabaseHas('ticket_historial', [
            'id_ticket' => $ticket->id_ticket,
            'id_estado_anterior' => null,
            'id_estado_nuevo' => Ticket::ESTADO_ABIERTO,
        ]);
        $this->assertSame(1, TicketHistorial::where('id_ticket', $ticket->id_ticket)->count());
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
