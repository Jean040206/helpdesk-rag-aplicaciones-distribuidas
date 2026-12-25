<?php

namespace Tests\Feature;

use App\Models\BaseConocimiento;
use App\Models\Estado;
use App\Models\EvaluacionRag;
use App\Models\Prioridad;
use App\Models\Servicio;
use App\Models\Ticket;
use App\Models\TicketSeguimiento;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Matriz consolidada de roles, permisos, CSRF e IDOR (F3.3).
 *
 * Complementa las suites específicas de autenticación, administración y RAG
 * con casos cruzados entre usuarios, roles y tickets ajenos.
 */
class SeguridadMatrizTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_solicitante_no_puede_operar_sobre_tickets_de_otro_solicitante(): void
    {
        $ticketAjeno = $this->ticket('TKT-2026-0002');
        $docente = $this->usuario('docente.demo@demo.test');
        $evaluacion = $this->evaluacion($ticketAjeno);
        $seguimientosAntes = TicketSeguimiento::where('id_ticket', $ticketAjeno->id_ticket)->count();

        $this->actingAs($docente)->get(route('tickets.show', $ticketAjeno))->assertForbidden();
        $this->actingAs($docente)->get(route('tickets.edit', $ticketAjeno))->assertForbidden();
        $this->actingAs($docente)->put(route('tickets.update', $ticketAjeno), $this->payloadTicket($ticketAjeno))->assertForbidden();
        $this->actingAs($docente)->delete(route('tickets.destroy', $ticketAjeno))->assertForbidden();
        $this->actingAs($docente)->post(route('tickets.assign', $ticketAjeno), $this->payloadAsignacion())->assertForbidden();
        $this->actingAs($docente)->post(route('tickets.status', $ticketAjeno), $this->payloadEstado('En Proceso'))->assertForbidden();
        $this->actingAs($docente)->post(route('tickets.comment', $ticketAjeno), ['comentario' => 'Intento de comentario ajeno'])->assertForbidden();
        $this->actingAs($docente)->post(route('tickets.rag.generate', $ticketAjeno))->assertForbidden();
        $this->actingAs($docente)->post(route('tickets.rag.decision', [$ticketAjeno, $evaluacion]), ['decision_tecnico' => 'Aceptada'])->assertForbidden();
        $this->actingAs($docente)->post(route('tickets.rag.apply', [$ticketAjeno, $evaluacion]))->assertForbidden();
        $this->actingAs($docente)->get(route('rag.show', $evaluacion))->assertForbidden();
        $this->actingAs($docente)->get(route('rag.index'))->assertForbidden();

        $ticketAjeno->refresh();
        $this->assertSame('El usuario no puede acceder al correo institucional', $ticketAjeno->asunto);
        $this->assertSame($seguimientosAntes, TicketSeguimiento::where('id_ticket', $ticketAjeno->id_ticket)->count());
        $this->assertDatabaseMissing('auditoria', ['accion' => 'APLICAR_SUGERENCIAS_RAG']);
        $this->assertSame('Pendiente', $evaluacion->fresh()->decision_tecnico);
    }

    public function test_solicitante_solo_gestiona_su_ticket_en_estado_abierto_y_no_puede_asignar_ni_cambiar_estado(): void
    {
        $ticketPropio = $this->ticket('TKT-2026-0003');
        $docente = $this->usuario('docente.demo@demo.test');
        $registro = $this->usuario('registro.demo@demo.test');

        $this->actingAs($registro)->get(route('tickets.show', $ticketPropio))->assertForbidden();

        $this->actingAs($docente)->get(route('tickets.show', $ticketPropio))->assertOk();
        $this->actingAs($docente)->get(route('tickets.edit', $ticketPropio))->assertOk();
        $this->actingAs($docente)->post(route('tickets.comment', $ticketPropio), [
            'comentario' => 'Comentario válido del solicitante en su propio ticket.',
        ])->assertRedirect();
        $this->assertDatabaseHas('ticket_seguimiento', [
            'id_ticket' => $ticketPropio->id_ticket,
            'id_usuario' => $docente->id_usuario,
            'comentario' => 'Comentario válido del solicitante en su propio ticket.',
        ]);

        $this->actingAs($docente)->post(route('tickets.assign', $ticketPropio), $this->payloadAsignacion())->assertForbidden();
        $this->actingAs($docente)->post(route('tickets.status', $ticketPropio), $this->payloadEstado('Asignado'))->assertForbidden();
        $this->actingAs($docente)->post(route('tickets.status', $ticketPropio), $this->payloadEstado('Cerrado'))->assertForbidden();
        $this->actingAs($docente)->delete(route('tickets.destroy', $ticketPropio))->assertForbidden();

        $this->assertSame(Ticket::ESTADO_ABIERTO, (int) $ticketPropio->fresh()->id_estado);
    }

    public function test_tecnico_no_asignado_no_accede_al_ticket_ni_a_su_informacion_rag(): void
    {
        $ticket = $this->ticket('TKT-2026-0001');
        $tecnico2 = $this->usuario('tecnico2.demo@demo.test');
        $tecnico1 = $this->usuario('tecnico1.demo@demo.test');
        $evaluacion = $this->evaluacion($ticket);

        $this->actingAs($tecnico2)->get(route('tickets.show', $ticket))->assertForbidden();
        $this->actingAs($tecnico2)->get(route('tickets.edit', $ticket))->assertForbidden();
        $this->actingAs($tecnico2)->put(route('tickets.update', $ticket), $this->payloadTicket($ticket))->assertForbidden();
        $this->actingAs($tecnico2)->delete(route('tickets.destroy', $ticket))->assertForbidden();
        $this->actingAs($tecnico2)->post(route('tickets.comment', $ticket), ['comentario' => 'Técnico ajeno intentando comentar'])->assertForbidden();
        $this->actingAs($tecnico2)->post(route('tickets.status', $ticket), $this->payloadEstado('En Proceso'))->assertForbidden();
        $this->actingAs($tecnico2)->post(route('tickets.assign', $ticket), $this->payloadAsignacion())->assertForbidden();
        $this->actingAs($tecnico2)->post(route('tickets.rag.generate', $ticket))->assertForbidden();
        $this->actingAs($tecnico2)->post(route('tickets.rag.decision', [$ticket, $evaluacion]), ['decision_tecnico' => 'Aceptada'])->assertForbidden();
        $this->actingAs($tecnico2)->post(route('tickets.rag.apply', [$ticket, $evaluacion]))->assertForbidden();
        $this->actingAs($tecnico2)->get(route('rag.show', $evaluacion))->assertForbidden();
        $this->actingAs($tecnico2)->get(route('rag.index'))->assertForbidden();

        // Tampoco puede consultar el historial por otro ticket ni la evaluación desde una ruta ajena.
        $otroTicket = $this->ticket('TKT-2026-0003');
        $this->actingAs($tecnico2)->get(route('tickets.show', $otroTicket))->assertForbidden();

        // El técnico asignado sí puede consultar el ticket y la evaluación.
        $this->actingAs($tecnico1)->get(route('tickets.show', $ticket))->assertOk();
        $this->actingAs($tecnico1)->get(route('rag.show', $evaluacion))->assertOk();

        // Un evaluador asignado no puede aplicar sugerencias si no tiene rol de Supervisor/Administrador
        // sobre un ticket ajeno; el técnico asignado sí está autorizado por política.
        $this->assertSame('Pendiente', $evaluacion->fresh()->decision_tecnico);
    }

    public function test_tecnico_asignado_puede_comentar_avanzar_estado_pero_no_editar_campos_ni_asignar(): void
    {
        $ticket = $this->ticket('TKT-2026-0001');
        $tecnico1 = $this->usuario('tecnico1.demo@demo.test');
        $estadoEnProceso = Estado::where('nombre', 'En Proceso')->firstOrFail();

        $this->actingAs($tecnico1)->get(route('tickets.show', $ticket))->assertOk();
        $this->actingAs($tecnico1)->post(route('tickets.comment', $ticket), [
            'comentario' => 'Diagnóstico registrado por el técnico asignado.',
        ])->assertRedirect();
        $this->actingAs($tecnico1)->post(route('tickets.status', $ticket), $this->payloadEstado('En Proceso'))->assertRedirect();
        $this->assertSame((int) $estadoEnProceso->id_estado, (int) $ticket->fresh()->id_estado);

        $this->actingAs($tecnico1)->put(route('tickets.update', $ticket), $this->payloadTicket($ticket))->assertForbidden();
        $this->actingAs($tecnico1)->delete(route('tickets.destroy', $ticket))->assertForbidden();
        $this->actingAs($tecnico1)->post(route('tickets.assign', $ticket), $this->payloadAsignacion())->assertForbidden();
    }

    public function test_supervisor_no_puede_acceder_a_administracion_de_usuarios_servicios_ni_auditoria(): void
    {
        $usuarios = [
            'docente.demo@demo.test',
            'tecnico1.demo@demo.test',
            'supervisor.demo@demo.test',
        ];
        $usuarioObjetivo = $this->usuario('registro.demo@demo.test');
        $servicioObjetivo = Servicio::where('codigo_servicio', 'SRV-SIS')->firstOrFail();

        foreach ($usuarios as $email) {
            $usuario = $this->usuario($email);

            $this->actingAs($usuario)->get(route('admin.index'))->assertForbidden();
            $this->actingAs($usuario)->get(route('admin.auditoria.index'))->assertForbidden();
            $this->actingAs($usuario)->get(route('admin.usuarios.create'))->assertForbidden();
            $this->actingAs($usuario)->post(route('admin.usuarios.store'), [])->assertForbidden();
            $this->actingAs($usuario)->get(route('admin.usuarios.edit', $usuarioObjetivo))->assertForbidden();
            $this->actingAs($usuario)->put(route('admin.usuarios.update', $usuarioObjetivo), [])->assertForbidden();
            $this->actingAs($usuario)->patch(route('admin.usuarios.toggle', $usuarioObjetivo))->assertForbidden();
            $this->actingAs($usuario)->get(route('admin.servicios.index'))->assertForbidden();
            $this->actingAs($usuario)->get(route('admin.servicios.create'))->assertForbidden();
            $this->actingAs($usuario)->post(route('admin.servicios.store'), [])->assertForbidden();
            $this->actingAs($usuario)->get(route('admin.servicios.edit', $servicioObjetivo))->assertForbidden();
            $this->actingAs($usuario)->put(route('admin.servicios.update', $servicioObjetivo), [])->assertForbidden();
            $this->actingAs($usuario)->patch(route('admin.servicios.toggle', $servicioObjetivo))->assertForbidden();
        }

        $this->assertTrue((bool) $usuarioObjetivo->fresh()->activo);
        $this->assertTrue((bool) $servicioObjetivo->fresh()->activo);
    }

    public function test_invitados_son_redirigidos_al_login_en_rutas_protegidas(): void
    {
        $rutas = [
            '/dashboard',
            '/tickets',
            '/tickets/create',
            '/rag/evaluaciones',
            '/kb',
            '/kb/importar',
            '/admin',
            '/admin/auditoria',
            '/admin/servicios',
            '/admin/usuarios/crear',
        ];

        foreach ($rutas as $ruta) {
            $this->get($ruta)->assertRedirect(route('login'));
        }
    }

    public function test_base_de_conocimiento_respeta_roles_estado_activo_y_descarga_de_documentos(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('kb_pruebas/manual-seguridad.md', "# Manual de prueba\n\nContenido de prueba.");

        $articulo = BaseConocimiento::query()->where('codigo_articulo', 'KB-2026-001')->firstOrFail();
        $articulo->update([
            'archivo_ruta' => 'kb_pruebas/manual-seguridad.md',
            'archivo_original' => 'manual-seguridad.md',
        ]);

        $docente = $this->usuario('docente.demo@demo.test');
        $tecnico1 = $this->usuario('tecnico1.demo@demo.test');
        $tecnico2 = $this->usuario('tecnico2.demo@demo.test');
        $supervisor = $this->usuario('supervisor.demo@demo.test');

        $payloadKb = $this->payloadKb($articulo);

        // Solicitante: sin acceso a la base de conocimiento ni a la importación.
        $this->actingAs($docente)->get(route('kb.index'))->assertForbidden();
        $this->actingAs($docente)->get(route('kb.show', $articulo))->assertForbidden();
        $this->actingAs($docente)->get(route('kb.create'))->assertForbidden();
        $this->actingAs($docente)->post(route('kb.store'), $payloadKb)->assertForbidden();
        $this->actingAs($docente)->get(route('kb.importar'))->assertForbidden();
        $this->actingAs($docente)->get(route('kb.documento.download', $articulo))->assertForbidden();

        // Técnico: consulta y descarga artículos activos, pero no gestiona ni importa.
        $this->actingAs($tecnico1)->get(route('kb.index'))->assertOk();
        $this->actingAs($tecnico1)->get(route('kb.show', $articulo))->assertOk();
        $this->actingAs($tecnico1)->get(route('kb.documento.download', $articulo))->assertOk();
        $this->actingAs($tecnico1)->get(route('kb.create'))->assertForbidden();
        $this->actingAs($tecnico1)->post(route('kb.store'), $payloadKb)->assertForbidden();
        $this->actingAs($tecnico1)->get(route('kb.edit', $articulo))->assertForbidden();
        $this->actingAs($tecnico1)->put(route('kb.update', $articulo), $payloadKb)->assertForbidden();
        $this->actingAs($tecnico1)->delete(route('kb.destroy', $articulo))->assertForbidden();
        $this->actingAs($tecnico1)->get(route('kb.importar'))->assertForbidden();

        // Un artículo inactivo queda oculto para el Técnico, pero visible para Supervisor/Administrador.
        $articulo->update(['activo' => false]);

        $this->actingAs($tecnico1)->get(route('kb.show', $articulo))->assertForbidden();
        $this->actingAs($tecnico1)->get(route('kb.documento.download', $articulo))->assertForbidden();
        $this->actingAs($tecnico2)->get(route('kb.show', $articulo))->assertForbidden();
        $this->actingAs($supervisor)->get(route('kb.show', $articulo))->assertOk();
        $this->actingAs($supervisor)->get(route('kb.documento.download', $articulo))->assertOk();
    }

    public function test_post_sin_token_csrf_es_rechazado_con_419_y_no_persiste_cambios(): void
    {
        $ticket = $this->ticket('TKT-2026-0003');
        $docente = $this->usuario('docente.demo@demo.test');
        $comentario = 'Comentario con token CSRF válido en prueba de seguridad.';

        $this->actingAs($docente)->get(route('tickets.show', $ticket))->assertOk();
        $token = (string) session()->token();
        $this->assertNotSame('', $token);

        $entornoOriginal = $this->app['env'];
        $this->app['env'] = 'local';

        try {
            // Simula una petición cross-site sin token: el middleware PreventRequestForgery debe rechazarla.
            $this->withHeader('Sec-Fetch-Site', 'cross-site')
                ->post(route('tickets.comment', $ticket), ['comentario' => 'Intento sin token CSRF'])
                ->assertStatus(419);

            $this->assertDatabaseMissing('ticket_seguimiento', [
                'id_ticket' => $ticket->id_ticket,
                'comentario' => 'Intento sin token CSRF',
            ]);

            // Un token incorrecto también se rechaza.
            $this->withHeader('Sec-Fetch-Site', 'cross-site')
                ->post(route('tickets.comment', $ticket), [
                    'comentario' => 'Intento con token incorrecto',
                    '_token' => 'token-invalido',
                ])
                ->assertStatus(419);

            // Con el token real de la sesión la misma petición se procesa.
            $this->withHeader('Sec-Fetch-Site', 'cross-site')
                ->post(route('tickets.comment', $ticket), [
                    'comentario' => $comentario,
                    '_token' => $token,
                ])
                ->assertRedirect();

            $this->assertDatabaseHas('ticket_seguimiento', [
                'id_ticket' => $ticket->id_ticket,
                'id_usuario' => $docente->id_usuario,
                'comentario' => $comentario,
            ]);
        } finally {
            $this->app['env'] = $entornoOriginal;
        }
    }

    public function test_formularios_principales_incluyen_token_csrf_y_metadato(): void
    {
        $admin = $this->usuario('admin.demo@demo.test');
        $docente = $this->usuario('docente.demo@demo.test');
        $ticket = $this->ticket('TKT-2026-0003');

        $login = $this->get(route('login'))->assertOk();
        $this->assertSame(1, substr_count($login->getContent(), 'name="_token"'));

        $this->actingAs($docente)->get(route('tickets.create'))->assertOk()->assertSee('name="_token"', false);
        $this->actingAs($docente)->get(route('tickets.show', $ticket))->assertOk()->assertSee('meta name="csrf-token"', false);

        $this->actingAs($admin)->get(route('admin.servicios.create'))->assertOk()->assertSee('name="_token"', false);
        $this->actingAs($admin)->get(route('admin.usuarios.create'))->assertOk()->assertSee('name="_token"', false);
    }

    private function usuario(string $email): Usuario
    {
        return Usuario::where('email', $email)->firstOrFail();
    }

    private function ticket(string $codigo): Ticket
    {
        return Ticket::where('codigo_ticket', $codigo)->firstOrFail();
    }

    private function evaluacion(Ticket $ticket): EvaluacionRag
    {
        return EvaluacionRag::create([
            'id_ticket' => $ticket->id_ticket,
            'metodo_ia' => 'Asistente_RAG',
            'proveedor' => 'Google Gemini',
            'modelo_utilizado' => 'gemini-4-hydrogen',
            'estado' => 'exitosa',
            'decision_tecnico' => 'Pendiente',
            'servicio_sugerido' => 'Redes y Conectividad',
            'categoria_sugerida' => 'Caída de Conectividad / Sin Internet',
            'prioridad_sugerida' => 'Alta',
            'solucion_recomendada' => 'Revisar la conectividad del equipo.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payloadKb(BaseConocimiento $articulo): array
    {
        return [
            'id_servicio' => $articulo->id_servicio,
            'id_categoria' => $articulo->id_categoria,
            'tipo_documento' => $articulo->tipo_documento,
            'titulo' => $articulo->titulo,
            'sintomas_problema' => $articulo->sintomas_problema,
            'pasos_solucion' => $articulo->pasos_solucion,
            'palabras_clave' => $articulo->palabras_clave,
            'activo' => 1,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function payloadTicket(Ticket $ticket): array
    {
        return [
            'id_servicio' => $ticket->id_servicio,
            'id_categoria' => $ticket->id_categoria,
            'id_prioridad' => $ticket->id_prioridad,
            'asunto' => 'Asunto modificado sin autorización',
            'descripcion' => 'Descripción suficientemente larga para superar la validación mínima del formulario.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function payloadAsignacion(): array
    {
        return [
            'id_tecnico_asignado' => $this->usuario('tecnico2.demo@demo.test')->id_usuario,
            'id_prioridad' => Prioridad::where('nombre', 'Alta')->value('id_prioridad'),
            'observacion' => 'Intento de asignación no autorizado',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function payloadEstado(string $estado): array
    {
        return [
            'id_estado' => Estado::where('nombre', $estado)->value('id_estado'),
            'observacion' => 'Cambio de estado de prueba de seguridad',
        ];
    }
}
