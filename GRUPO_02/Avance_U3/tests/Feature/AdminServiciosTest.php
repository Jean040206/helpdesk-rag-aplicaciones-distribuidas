<?php

namespace Tests\Feature;

use App\Models\Servicio;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminServiciosTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_admin_can_list_services_with_usage_counts(): void
    {
        $response = $this->actingAs($this->admin())->get(route('admin.servicios.index'));

        $response->assertOk()
            ->assertSee('Catálogo de servicios')
            ->assertSee('SRV-SIS')
            ->assertSee('Sistemas Institucionales')
            ->assertSee('6 servicios');

        $servicio = collect($response->viewData('servicios')->items())
            ->firstWhere('codigo_servicio', 'SRV-SIS');

        $this->assertSame(1, $servicio->tickets_count);
        $this->assertSame(1, $servicio->categorias_count);
    }

    public function test_admin_can_create_a_service(): void
    {
        $response = $this->actingAs($this->admin())->post(route('admin.servicios.store'), [
            'codigo_servicio' => 'srv-lab',
            'nombre' => 'Laboratorios de Cómputo',
            'descripcion' => 'Equipos y software de laboratorios académicos.',
            'activo' => '1',
        ]);

        $response->assertRedirect(route('admin.servicios.index'))
            ->assertSessionHas('status');

        $this->assertDatabaseHas('servicios', [
            'codigo_servicio' => 'SRV-LAB',
            'nombre' => 'Laboratorios de Cómputo',
            'activo' => 1,
        ]);

        $this->assertDatabaseHas('auditoria', [
            'modulo' => 'Administración',
            'accion' => 'REGISTRO_SERVICIO',
        ]);
    }

    public function test_create_service_validates_duplicates_and_code_format(): void
    {
        $response = $this->actingAs($this->admin())->post(route('admin.servicios.store'), [
            'codigo_servicio' => 'srv sis!',
            'nombre' => 'Sistemas Institucionales',
            'descripcion' => 'Duplicado',
        ]);

        $response->assertSessionHasErrors(['codigo_servicio', 'nombre']);
        $this->assertSame(6, Servicio::count());
    }

    public function test_admin_can_update_a_service(): void
    {
        $servicio = Servicio::where('codigo_servicio', 'SRV-RED')->firstOrFail();

        $response = $this->actingAs($this->admin())->put(route('admin.servicios.update', $servicio), [
            'codigo_servicio' => 'SRV-RED',
            'nombre' => 'Redes y Conectividad',
            'descripcion' => 'Red cableada, Wi-Fi de campus y VPN actualizado.',
            'activo' => '1',
        ]);

        $response->assertRedirect(route('admin.servicios.index'));

        $servicio->refresh();
        $this->assertSame('Red cableada, Wi-Fi de campus y VPN actualizado.', $servicio->descripcion);
        $this->assertTrue($servicio->activo);
        $this->assertDatabaseHas('auditoria', ['accion' => 'ACTUALIZACION_SERVICIO']);
    }

    public function test_admin_can_deactivate_and_reactivate_a_service(): void
    {
        $servicio = Servicio::where('codigo_servicio', 'SRV-IMP')->firstOrFail();

        $this->actingAs($this->admin())
            ->patch(route('admin.servicios.toggle', $servicio))
            ->assertRedirect(route('admin.servicios.index'));

        $this->assertFalse($servicio->fresh()->activo);
        $this->assertDatabaseHas('auditoria', ['accion' => 'DESACTIVACION_SERVICIO']);

        $this->actingAs($this->admin())
            ->patch(route('admin.servicios.toggle', $servicio))
            ->assertRedirect(route('admin.servicios.index'));

        $this->assertTrue($servicio->fresh()->activo);
        $this->assertDatabaseHas('auditoria', ['accion' => 'ACTIVACION_SERVICIO']);
    }

    public function test_inactive_service_is_hidden_from_new_ticket_form(): void
    {
        $servicio = Servicio::where('codigo_servicio', 'SRV-IMP')->firstOrFail();
        $servicio->update(['activo' => false]);

        $this->actingAs($this->usuario('docente.demo@demo.test'))
            ->get(route('tickets.create'))
            ->assertOk()
            ->assertDontSee('Impresoras y Periféricos');
    }

    public function test_non_admin_roles_cannot_manage_services(): void
    {
        $servicio = Servicio::where('codigo_servicio', 'SRV-IMP')->firstOrFail();

        foreach (['docente.demo@demo.test', 'supervisor.demo@demo.test', 'tecnico1.demo@demo.test'] as $email) {
            $usuario = $this->usuario($email);

            $this->actingAs($usuario)->get(route('admin.servicios.index'))->assertForbidden();
            $this->actingAs($usuario)->get(route('admin.servicios.create'))->assertForbidden();
            $this->actingAs($usuario)->post(route('admin.servicios.store'), [])->assertForbidden();
            $this->actingAs($usuario)->get(route('admin.servicios.edit', $servicio))->assertForbidden();
            $this->actingAs($usuario)->put(route('admin.servicios.update', $servicio), [])->assertForbidden();
            $this->actingAs($usuario)->patch(route('admin.servicios.toggle', $servicio))->assertForbidden();
        }

        $this->assertTrue($servicio->fresh()->activo);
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
