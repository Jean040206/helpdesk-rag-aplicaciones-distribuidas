<?php

namespace Tests\Feature;

use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_login_screen_can_be_rendered(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Ingresar al Sistema');
    }

    public function test_authenticated_users_are_redirected_from_login(): void
    {
        $usuario = Usuario::where('email', 'docente.demo@demo.test')->firstOrFail();

        $this->actingAs($usuario)
            ->get(route('login'))
            ->assertRedirect(route('dashboard'));
    }

    public function test_users_can_authenticate_with_valid_credentials(): void
    {
        $usuario = Usuario::where('email', 'docente.demo@demo.test')->firstOrFail();

        $response = $this->post(route('login.store'), [
            'email' => $usuario->email,
            'password' => '123456',
        ]);

        $response->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($usuario);
    }

    public function test_users_cannot_authenticate_with_invalid_password(): void
    {
        $usuario = Usuario::where('email', 'docente.demo@demo.test')->firstOrFail();

        $response = $this->from(route('login'))->post(route('login.store'), [
            'email' => $usuario->email,
            'password' => 'incorrecta',
        ]);

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_inactive_users_cannot_authenticate(): void
    {
        $usuario = Usuario::where('email', 'tecnico1.demo@demo.test')->firstOrFail();
        $usuario->update(['activo' => false]);

        $response = $this->from(route('login'))->post(route('login.store'), [
            'email' => $usuario->email,
            'password' => '123456',
        ]);

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_login_is_rate_limited_after_five_failed_attempts(): void
    {
        $usuario = Usuario::where('email', 'docente.demo@demo.test')->firstOrFail();

        for ($intento = 0; $intento < 5; $intento++) {
            $this->from(route('login'))
                ->post(route('login.store'), [
                    'email' => $usuario->email,
                    'password' => 'incorrecta',
                ])
                ->assertSessionHasErrors('email');
        }

        $response = $this->from(route('login'))->post(route('login.store'), [
            'email' => $usuario->email,
            'password' => '123456',
        ]);

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors('email');
        $this->assertStringContainsString('Demasiados intentos fallidos', session('errors')->first('email'));
        $this->assertGuest();
    }

    public function test_successful_login_is_registered_in_audit_log(): void
    {
        $usuario = Usuario::where('email', 'supervisor.demo@demo.test')->firstOrFail();

        $this->post(route('login.store'), [
            'email' => $usuario->email,
            'password' => '123456',
        ])->assertRedirect(route('dashboard'));

        $this->assertDatabaseHas('auditoria', [
            'id_usuario' => $usuario->id_usuario,
            'modulo' => 'Autenticación',
            'accion' => 'LOGIN_EXITOSO',
        ]);
    }

    public function test_failed_login_is_registered_in_audit_log(): void
    {
        $usuario = Usuario::where('email', 'docente.demo@demo.test')->firstOrFail();

        $this->post(route('login.store'), [
            'email' => $usuario->email,
            'password' => 'incorrecta',
        ]);

        $this->assertDatabaseHas('auditoria', [
            'modulo' => 'Autenticación',
            'accion' => 'LOGIN_FALLIDO',
        ]);
    }

    public function test_users_can_logout(): void
    {
        $usuario = Usuario::where('email', 'docente.demo@demo.test')->firstOrFail();

        $response = $this->actingAs($usuario)->post(route('logout'));

        $response->assertRedirect(route('login'));
        $response->assertSessionHas('status', 'Sesión cerrada correctamente.');
        $this->assertGuest();
    }

    public function test_logout_is_registered_in_audit_log(): void
    {
        $usuario = Usuario::where('email', 'docente.demo@demo.test')->firstOrFail();

        $this->actingAs($usuario)->post(route('logout'));

        $this->assertDatabaseHas('auditoria', [
            'id_usuario' => $usuario->id_usuario,
            'accion' => 'LOGOUT',
        ]);
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->get(route('admin.index'))->assertRedirect(route('login'));
    }

    public function test_root_redirects_guests_to_login(): void
    {
        $this->get('/')->assertRedirect(route('login'));
    }
}
