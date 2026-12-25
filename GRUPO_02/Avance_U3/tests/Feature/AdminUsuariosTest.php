<?php

namespace Tests\Feature;

use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminUsuariosTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_admin_can_create_a_user_with_hashed_password(): void
    {
        $rolTecnico = Rol::where('nombre', 'Tecnico')->firstOrFail();

        $response = $this->actingAs($this->admin())->post(route('admin.usuarios.store'), [
            'id_rol' => $rolTecnico->id_rol,
            'codigo_institucional' => 'TEC-2026-03',
            'nombre_completo' => 'Técnico Nuevo de Prueba',
            'email' => 'tecnico3.demo@demo.test',
            'dependencia_oficina' => 'Unidad de Soporte',
            'especialidad_ti' => 'Redes',
            'password' => 'Secreta1234',
            'password_confirmation' => 'Secreta1234',
        ]);

        $response->assertRedirect(route('admin.index'))
            ->assertSessionHas('status');

        $usuario = Usuario::where('email', 'tecnico3.demo@demo.test')->firstOrFail();

        $this->assertSame('TEC-2026-03', $usuario->codigo_institucional);
        $this->assertSame('Tecnico', $usuario->rol->nombre);
        $this->assertTrue($usuario->activo);
        $this->assertNotSame('Secreta1234', $usuario->password_hash);
        $this->assertTrue(Hash::check('Secreta1234', $usuario->password_hash));

        $this->assertDatabaseHas('auditoria', [
            'id_usuario' => $this->admin()->id_usuario,
            'modulo' => 'Administración',
            'accion' => 'REGISTRO_USUARIO',
        ]);
    }

    public function test_create_user_validates_required_unique_fields_and_password_confirmation(): void
    {
        $rol = Rol::where('nombre', 'Solicitante')->firstOrFail();

        $response = $this->actingAs($this->admin())->post(route('admin.usuarios.store'), [
            'id_rol' => $rol->id_rol,
            'codigo_institucional' => 'DOC-2026-01',
            'nombre_completo' => 'Usuario Duplicado',
            'email' => 'docente.demo@demo.test',
            'dependencia_oficina' => 'Oficina',
            'password' => 'Secreta1234',
            'password_confirmation' => 'OtraSecreta1234',
        ]);

        $response->assertSessionHasErrors(['codigo_institucional', 'email', 'password']);
        $this->assertSame(6, Usuario::count());
    }

    public function test_admin_can_update_a_user_without_changing_password_when_left_blank(): void
    {
        $usuario = $this->usuario('tecnico2.demo@demo.test');
        $hashAnterior = $usuario->password_hash;
        $rolSupervisor = Rol::where('nombre', 'Supervisor')->firstOrFail();

        $response = $this->actingAs($this->admin())->put(route('admin.usuarios.update', $usuario), [
            'id_rol' => $rolSupervisor->id_rol,
            'codigo_institucional' => $usuario->codigo_institucional,
            'nombre_completo' => 'Técnico Dos Actualizado',
            'email' => $usuario->email,
            'dependencia_oficina' => 'Oficina de TI',
            'especialidad_ti' => 'Redes y Seguridad',
            'password' => '',
            'password_confirmation' => '',
        ]);

        $response->assertRedirect(route('admin.index'));

        $usuario->refresh();
        $this->assertSame('Técnico Dos Actualizado', $usuario->nombre_completo);
        $this->assertSame('Supervisor', $usuario->rol->nombre);
        $this->assertSame('Redes y Seguridad', $usuario->especialidad_ti);
        $this->assertSame($hashAnterior, $usuario->password_hash);

        $this->assertDatabaseHas('auditoria', ['accion' => 'ACTUALIZACION_USUARIO']);
    }

    public function test_admin_can_reset_another_user_password(): void
    {
        $usuario = $this->usuario('tecnico2.demo@demo.test');

        $response = $this->actingAs($this->admin())->put(route('admin.usuarios.update', $usuario), [
            'id_rol' => $usuario->id_rol,
            'codigo_institucional' => $usuario->codigo_institucional,
            'nombre_completo' => $usuario->nombre_completo,
            'email' => $usuario->email,
            'dependencia_oficina' => $usuario->dependencia_oficina,
            'especialidad_ti' => $usuario->especialidad_ti,
            'password' => 'NuevaClave2026',
            'password_confirmation' => 'NuevaClave2026',
        ]);

        $response->assertRedirect(route('admin.index'));
        $this->assertTrue(Hash::check('NuevaClave2026', $usuario->fresh()->password_hash));
    }

    public function test_admin_cannot_change_own_role(): void
    {
        $admin = $this->admin();
        $rolTecnico = Rol::where('nombre', 'Tecnico')->firstOrFail();

        $response = $this->actingAs($admin)->put(route('admin.usuarios.update', $admin), [
            'id_rol' => $rolTecnico->id_rol,
            'codigo_institucional' => $admin->codigo_institucional,
            'nombre_completo' => $admin->nombre_completo,
            'email' => $admin->email,
            'dependencia_oficina' => $admin->dependencia_oficina,
            'especialidad_ti' => $admin->especialidad_ti,
        ]);

        $response->assertSessionHasErrors('id_rol');
        $this->assertSame('Administrador', $admin->fresh()->rol->nombre);
    }

    public function test_admin_can_deactivate_and_reactivate_another_user(): void
    {
        $usuario = $this->usuario('tecnico2.demo@demo.test');

        $this->actingAs($this->admin())
            ->patch(route('admin.usuarios.toggle', $usuario))
            ->assertRedirect(route('admin.index'));

        $this->assertFalse($usuario->fresh()->activo);
        $this->assertDatabaseHas('auditoria', [
            'accion' => 'DESACTIVACION_USUARIO',
            'descripcion_evento' => 'Usuario tecnico2.demo@demo.test (TEC-2026-02) desactivado.',
        ]);

        $this->actingAs($this->admin())
            ->patch(route('admin.usuarios.toggle', $usuario))
            ->assertRedirect(route('admin.index'));

        $this->assertTrue($usuario->fresh()->activo);
        $this->assertDatabaseHas('auditoria', ['accion' => 'ACTIVACION_USUARIO']);
    }

    public function test_admin_cannot_deactivate_own_account(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->patch(route('admin.usuarios.toggle', $admin));

        $response->assertRedirect(route('admin.index'))
            ->assertSessionHas('error');

        $this->assertTrue($admin->fresh()->activo);
    }

    public function test_non_admin_roles_cannot_manage_users(): void
    {
        $usuario = $this->usuario('tecnico2.demo@demo.test');
        $supervisor = $this->usuario('supervisor.demo@demo.test');

        $this->actingAs($supervisor)->get(route('admin.usuarios.create'))->assertForbidden();
        $this->actingAs($supervisor)->post(route('admin.usuarios.store'), [])->assertForbidden();
        $this->actingAs($supervisor)->get(route('admin.usuarios.edit', $usuario))->assertForbidden();
        $this->actingAs($supervisor)->put(route('admin.usuarios.update', $usuario), [])->assertForbidden();
        $this->actingAs($supervisor)->patch(route('admin.usuarios.toggle', $usuario))->assertForbidden();
    }

    private function admin(): Usuario
    {
        return Usuario::where('email', 'admin.demo@demo.test')->firstOrFail();
    }

    private function usuario(string $email): Usuario
    {
        return Usuario::where('email', $email)->firstOrFail();
    }
}
