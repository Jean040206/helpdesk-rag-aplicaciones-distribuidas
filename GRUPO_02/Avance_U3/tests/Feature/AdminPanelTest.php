<?php

namespace Tests\Feature;

use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminPanelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_admin_panel_lists_roles_with_their_user_counts(): void
    {
        $response = $this->actingAs($this->usuario('admin.demo@demo.test'))
            ->get(route('admin.index'));

        $response->assertOk();

        $roles = collect($response->viewData('roles'))->keyBy('nombre');

        $this->assertCount(4, $roles);
        $this->assertSame(2, $roles['Solicitante']->usuarios_count);
        $this->assertSame(1, $roles['Supervisor']->usuarios_count);
        $this->assertSame(2, $roles['Tecnico']->usuarios_count);
        $this->assertSame(1, $roles['Administrador']->usuarios_count);
    }

    public function test_admin_panel_lists_all_users_and_shows_inactive_status(): void
    {
        $tecnico = $this->usuario('tecnico2.demo@demo.test');
        $tecnico->update(['activo' => false]);

        $response = $this->actingAs($this->usuario('admin.demo@demo.test'))
            ->get(route('admin.index'));

        $response->assertOk()
            ->assertSee('tecnico2.demo@demo.test')
            ->assertSee('Inactivo')
            ->assertSee('6 usuarios');

        $usuarios = collect($response->viewData('usuarios'));

        $this->assertCount(6, $usuarios);
        $this->assertFalse((bool) $usuarios->firstWhere('email', 'tecnico2.demo@demo.test')->activo);
    }

    public function test_admin_panel_does_not_expose_password_hashes(): void
    {
        $admin = $this->usuario('admin.demo@demo.test');

        $response = $this->actingAs($admin)->get(route('admin.index'));

        $response->assertOk()
            ->assertDontSee('$2y$')
            ->assertDontSee($admin->getAuthPassword());
    }

    public function test_admin_panel_role_cards_reflect_seeded_role_descriptions(): void
    {
        $response = $this->actingAs($this->usuario('admin.demo@demo.test'))
            ->get(route('admin.index'));

        $response->assertOk()
            ->assertSee('Acceso exclusivo de Administración')
            ->assertSee('Revisa las incidencias entrantes')
            ->assertSee('Administración de Plataforma');
    }

    private function usuario(string $email): Usuario
    {
        return Usuario::where('email', $email)->firstOrFail();
    }

    private function rol(string $nombre): Rol
    {
        return Rol::where('nombre', $nombre)->firstOrFail();
    }
}
