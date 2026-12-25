<?php

namespace Tests\Feature;

use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_all_authenticated_roles_can_access_the_dashboard(): void
    {
        $emails = [
            'docente.demo@demo.test',
            'supervisor.demo@demo.test',
            'tecnico1.demo@demo.test',
            'admin.demo@demo.test',
        ];

        foreach ($emails as $email) {
            $usuario = Usuario::where('email', $email)->firstOrFail();

            $this->actingAs($usuario)
                ->get(route('dashboard'))
                ->assertOk()
                ->assertSee($usuario->rol->nombre);
        }
    }

    public function test_only_administrators_can_access_the_admin_panel(): void
    {
        $noAutorizados = [
            'docente.demo@demo.test',
            'registro.demo@demo.test',
            'supervisor.demo@demo.test',
            'tecnico1.demo@demo.test',
            'tecnico2.demo@demo.test',
        ];

        foreach ($noAutorizados as $email) {
            $usuario = Usuario::where('email', $email)->firstOrFail();

            $this->actingAs($usuario)
                ->get(route('admin.index'))
                ->assertForbidden();
        }

        $admin = Usuario::where('email', 'admin.demo@demo.test')->firstOrFail();

        $this->actingAs($admin)
            ->get(route('admin.index'))
            ->assertOk()
            ->assertSee('Usuarios y Roles');
    }

    public function test_denied_access_is_registered_in_audit_log(): void
    {
        $usuario = Usuario::where('email', 'tecnico1.demo@demo.test')->firstOrFail();

        $this->actingAs($usuario)
            ->get(route('admin.index'))
            ->assertForbidden();

        $this->assertDatabaseHas('auditoria', [
            'id_usuario' => $usuario->id_usuario,
            'modulo' => 'Seguridad',
            'accion' => 'ACCESO_DENEGADO',
        ]);
    }

    public function test_session_is_closed_when_user_is_deactivated(): void
    {
        $usuario = Usuario::where('email', 'tecnico1.demo@demo.test')->firstOrFail();

        $this->actingAs($usuario);
        $usuario->update(['activo' => false]);

        $response = $this->get(route('dashboard'));

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }
}
