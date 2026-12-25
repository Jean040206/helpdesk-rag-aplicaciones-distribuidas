<?php

namespace Tests\Feature;

use App\Models\BaseConocimiento;
use App\Models\Categoria;
use App\Models\EvaluacionRag;
use App\Models\Servicio;
use App\Models\Ticket;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Tests\Concerns\ResetsTruncatedDatabase;
use Tests\TestCase;

class KnowledgeBaseTest extends TestCase
{
    use DatabaseTruncation, ResetsTruncatedDatabase;

    protected $seed = true;

    public function test_guests_are_redirected_from_knowledge_base(): void
    {
        $this->get(route('kb.index'))->assertRedirect(route('login'));
        $this->get(route('kb.create'))->assertRedirect(route('login'));
    }

    public function test_solicitante_cannot_access_knowledge_base(): void
    {
        $solicitante = $this->usuario('docente.demo@demo.test');
        $articulo = $this->articulo('KB-2026-001');

        $this->actingAs($solicitante)
            ->get(route('kb.index'))
            ->assertForbidden();

        $this->actingAs($solicitante)
            ->get(route('kb.show', $articulo))
            ->assertForbidden();
    }

    public function test_technician_can_consult_but_not_manage_articles(): void
    {
        $tecnico = $this->usuario('tecnico1.demo@demo.test');
        $articulo = $this->articulo('KB-2026-001');

        $this->actingAs($tecnico)
            ->get(route('kb.index'))
            ->assertOk()
            ->assertSee('KB-2026-001');

        $this->actingAs($tecnico)
            ->get(route('kb.show', $articulo))
            ->assertOk()
            ->assertSee($articulo->titulo);

        $this->actingAs($tecnico)
            ->get(route('kb.create'))
            ->assertForbidden();

        $this->actingAs($tecnico)
            ->put(route('kb.update', $articulo), $this->datosArticulo())
            ->assertForbidden();

        $this->actingAs($tecnico)
            ->delete(route('kb.destroy', $articulo))
            ->assertForbidden();
    }

    public function test_supervisor_can_create_an_article(): void
    {
        $supervisor = $this->usuario('supervisor.demo@demo.test');

        $response = $this->actingAs($supervisor)->post(route('kb.store'), $this->datosArticulo([
            'titulo' => 'Procedimiento para restablecer la matrícula extemporánea',
            'palabras_clave' => 'matricula extemporanea sistema academico procedimiento',
        ]));

        $articulo = BaseConocimiento::query()->latest('id_articulo')->firstOrFail();

        $response->assertRedirect(route('kb.show', $articulo));
        $this->assertMatchesRegularExpression('/^KB-\d{4}-\d{3}$/', $articulo->codigo_articulo);
        $this->assertSame($supervisor->id_usuario, (int) $articulo->id_autor);
        $this->assertTrue($articulo->activo);
        $this->assertDatabaseHas('auditoria', [
            'accion' => 'CREAR_ARTICULO_KB',
            'id_usuario' => $supervisor->id_usuario,
        ]);
    }

    public function test_article_creation_requires_server_side_validation(): void
    {
        $supervisor = $this->usuario('supervisor.demo@demo.test');

        $response = $this->actingAs($supervisor)->post(route('kb.store'), []);

        $response->assertSessionHasErrors([
            'id_servicio',
            'id_categoria',
            'tipo_documento',
            'titulo',
            'sintomas_problema',
            'pasos_solucion',
            'palabras_clave',
        ]);
        $this->assertDatabaseCount('base_conocimiento', 4);
    }

    public function test_category_must_belong_to_selected_service(): void
    {
        $supervisor = $this->usuario('supervisor.demo@demo.test');
        $servicio = Servicio::where('codigo_servicio', 'SRV-SIS')->firstOrFail();
        $categoriaCorreo = Categoria::where('nombre', 'Sincronización y Bloqueo de Correo')->firstOrFail();

        $response = $this->actingAs($supervisor)->post(route('kb.store'), $this->datosArticulo([
            'id_servicio' => $servicio->id_servicio,
            'id_categoria' => $categoriaCorreo->id_categoria,
        ]));

        $response->assertSessionHasErrors('id_categoria');
        $this->assertDatabaseCount('base_conocimiento', 4);
    }

    public function test_supervisor_can_update_an_article(): void
    {
        $supervisor = $this->usuario('supervisor.demo@demo.test');
        $articulo = $this->articulo('KB-2026-001');

        $response = $this->actingAs($supervisor)->put(route('kb.update', $articulo), $this->datosArticulo([
            'titulo' => 'Desbloqueo de acceso al Sistema Académico actualizado',
            'pasos_solucion' => '1. Verificar bloqueo en el módulo de seguridad. 2. Reiniciar intentos fallidos. 3. Validar acceso con el usuario.',
        ]));

        $response->assertRedirect(route('kb.show', $articulo));

        $articulo->refresh();
        $this->assertSame('Desbloqueo de acceso al Sistema Académico actualizado', $articulo->titulo);
        $this->assertDatabaseHas('auditoria', [
            'accion' => 'ACTUALIZAR_ARTICULO_KB',
            'id_usuario' => $supervisor->id_usuario,
        ]);
    }

    public function test_managers_and_technicians_see_only_active_articles_by_default(): void
    {
        $supervisor = $this->usuario('supervisor.demo@demo.test');
        $tecnico = $this->usuario('tecnico1.demo@demo.test');
        $articulo = $this->articulo('KB-2026-001');
        $articulo->update(['activo' => false]);

        $this->actingAs($supervisor)
            ->get(route('kb.index'))
            ->assertOk()
            ->assertDontSee('KB-2026-001');

        $this->actingAs($supervisor)
            ->get(route('kb.index', ['activo' => '0']))
            ->assertOk()
            ->assertSee('KB-2026-001');

        $this->actingAs($tecnico)
            ->get(route('kb.index', ['activo' => '0']))
            ->assertOk()
            ->assertDontSee('KB-2026-001');

        $this->actingAs($tecnico)
            ->get(route('kb.show', $articulo))
            ->assertForbidden();

        $this->actingAs($supervisor)
            ->get(route('kb.show', $articulo))
            ->assertOk()
            ->assertSee('Inactivo');
    }

    public function test_supervisor_can_deactivate_an_article_when_updating(): void
    {
        $supervisor = $this->usuario('supervisor.demo@demo.test');
        $articulo = $this->articulo('KB-2026-004');

        $this->actingAs($supervisor)
            ->put(route('kb.update', $articulo), $this->datosArticulo([
                'id_servicio' => $articulo->id_servicio,
                'id_categoria' => $articulo->id_categoria,
                'activo' => '0',
            ]))
            ->assertRedirect(route('kb.show', $articulo));

        $this->assertFalse($articulo->fresh()->activo);
    }

    public function test_fulltext_search_finds_articles_by_content_and_keywords(): void
    {
        $tecnico = $this->usuario('tecnico1.demo@demo.test');

        $this->actingAs($tecnico)
            ->get(route('kb.index', ['q' => 'correo']))
            ->assertOk()
            ->assertSee('KB-2026-002')
            ->assertDontSee('KB-2026-003');

        $this->actingAs($tecnico)
            ->get(route('kb.index', ['q' => 'cola impresion']))
            ->assertOk()
            ->assertSee('KB-2026-004')
            ->assertDontSee('KB-2026-001');
    }

    public function test_articles_can_be_filtered_by_service(): void
    {
        $tecnico = $this->usuario('tecnico1.demo@demo.test');
        $servicio = Servicio::where('codigo_servicio', 'SRV-COR')->firstOrFail();

        $this->actingAs($tecnico)
            ->get(route('kb.index', ['id_servicio' => $servicio->id_servicio]))
            ->assertOk()
            ->assertSee('KB-2026-002')
            ->assertDontSee('KB-2026-003');
    }

    public function test_admin_can_delete_an_article(): void
    {
        $admin = $this->usuario('admin.demo@demo.test');
        $articulo = $this->articulo('KB-2026-004');

        $this->actingAs($admin)
            ->delete(route('kb.destroy', $articulo))
            ->assertRedirect(route('kb.index'));

        $this->assertDatabaseMissing('base_conocimiento', [
            'id_articulo' => $articulo->id_articulo,
        ]);
        $this->assertDatabaseHas('auditoria', [
            'accion' => 'ELIMINAR_ARTICULO_KB',
            'id_usuario' => $admin->id_usuario,
        ]);
    }

    public function test_article_with_rag_evaluations_cannot_be_deleted(): void
    {
        $admin = $this->usuario('admin.demo@demo.test');
        $articulo = $this->articulo('KB-2026-001');
        $ticket = Ticket::where('codigo_ticket', 'TKT-2026-0001')->firstOrFail();

        EvaluacionRag::create([
            'id_ticket' => $ticket->id_ticket,
            'id_articulo_recuperado' => $articulo->id_articulo,
            'metodo_ia' => 'Asistente_RAG',
            'estado' => 'pendiente',
        ]);

        $this->actingAs($admin)
            ->delete(route('kb.destroy', $articulo))
            ->assertRedirect(route('kb.show', $articulo))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('base_conocimiento', [
            'id_articulo' => $articulo->id_articulo,
        ]);
    }

    private function usuario(string $email): Usuario
    {
        return Usuario::where('email', $email)->firstOrFail();
    }

    private function articulo(string $codigo): BaseConocimiento
    {
        return BaseConocimiento::where('codigo_articulo', $codigo)->firstOrFail();
    }

    private function datosArticulo(array $overrides = []): array
    {
        $servicio = Servicio::where('codigo_servicio', 'SRV-SIS')->firstOrFail();
        $categoria = Categoria::where('nombre', 'Acceso y Credenciales Incorrectas')->firstOrFail();

        return array_merge([
            'id_servicio' => $servicio->id_servicio,
            'id_categoria' => $categoria->id_categoria,
            'tipo_documento' => 'Procedimiento',
            'titulo' => 'Procedimiento de verificación de acceso al sistema académico',
            'sintomas_problema' => 'El usuario reporta que el sistema académico rechaza sus credenciales después de varios intentos fallidos.',
            'pasos_solucion' => '1. Verificar el estado de la cuenta. 2. Reiniciar el contador de intentos. 3. Solicitar el cambio de contraseña.',
            'palabras_clave' => 'sistema academico acceso credenciales bloqueo',
            'activo' => '1',
        ], $overrides);
    }
}
