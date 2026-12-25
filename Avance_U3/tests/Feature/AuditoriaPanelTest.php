<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditoriaPanelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_admin_can_view_audit_events(): void
    {
        $response = $this->actingAs($this->usuario('admin.demo@demo.test'))
            ->get(route('admin.auditoria.index'));

        $response->assertOk()
            ->assertSee('Auditoría del sistema')
            ->assertSee('REGISTRO_TICKET')
            ->assertSee('ASIGNAR_TECNICO');

        $this->assertGreaterThanOrEqual(2, $response->viewData('auditorias')->total());
    }

    public function test_audit_view_filters_by_text_module_action_and_user(): void
    {
        $admin = $this->usuario('admin.demo@demo.test');

        Auditoria::create([
            'id_usuario' => $admin->id_usuario,
            'modulo' => 'Seguridad',
            'accion' => 'ACCESO_DENEGADO',
            'descripcion_evento' => 'Intento de acceso sin autorización a "admin/auditoria".',
            'ip_origen' => '10.0.0.5',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.auditoria.index', [
            'q' => 'intento',
            'modulo' => 'Seguridad',
            'accion' => 'ACCESO_DENEGADO',
            'id_usuario' => $admin->id_usuario,
        ]));

        $response->assertSee('Intento de acceso sin autorización');

        $this->assertSame(1, $response->viewData('auditorias')->total());
        $this->assertSame('ACCESO_DENEGADO', $response->viewData('auditorias')->first()->accion);
    }

    public function test_audit_view_filters_by_date_range(): void
    {
        $admin = $this->usuario('admin.demo@demo.test');

        Auditoria::create([
            'id_usuario' => $admin->id_usuario,
            'modulo' => 'Tickets',
            'accion' => 'EVENTO_ANTIGUO',
            'descripcion_evento' => 'Evento histórico para prueba de fechas.',
        ])->forceFill(['fecha_evento' => now()->subDays(10)])->save();

        $response = $this->actingAs($admin)->get(route('admin.auditoria.index', [
            'desde' => now()->subDays(2)->format('Y-m-d'),
            'hasta' => now()->format('Y-m-d'),
        ]));

        $response->assertOk();

        $acciones = collect($response->viewData('auditorias')->items())->pluck('accion')->all();

        $this->assertNotContains('EVENTO_ANTIGUO', $acciones);
        $this->assertContains('REGISTRO_TICKET', $acciones);
    }

    public function test_non_admin_roles_cannot_access_the_audit_panel(): void
    {
        foreach ([
            'docente.demo@demo.test',
            'supervisor.demo@demo.test',
            'tecnico1.demo@demo.test',
        ] as $email) {
            $this->actingAs($this->usuario($email))
                ->get(route('admin.auditoria.index'))
                ->assertForbidden();
        }

        $this->assertDatabaseHas('auditoria', [
            'modulo' => 'Seguridad',
            'accion' => 'ACCESO_DENEGADO',
        ]);
    }

    private function usuario(string $email): Usuario
    {
        return Usuario::where('email', $email)->firstOrFail();
    }
}
