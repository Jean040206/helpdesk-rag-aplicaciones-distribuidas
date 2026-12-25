<?php

namespace Tests\Feature;

use App\Models\BaseConocimiento;
use App\Models\Categoria;
use App\Models\Estado;
use App\Models\Prioridad;
use App\Models\Rol;
use App\Models\Servicio;
use App\Models\Ticket;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\ResetsTruncatedDatabase;
use Tests\TestCase;

class SeederIntegrityTest extends TestCase
{
    use DatabaseTruncation, ResetsTruncatedDatabase;

    protected $seed = true;

    public function test_seeders_create_the_expected_synthetic_dataset(): void
    {
        $this->assertSame(4, Rol::count());
        $this->assertSame(6, Usuario::count());
        $this->assertSame(6, Servicio::count());
        $this->assertSame(6, Categoria::count());
        $this->assertSame(4, Prioridad::count());
        $this->assertSame(5, Estado::count());
        $this->assertSame(4, BaseConocimiento::count());
        $this->assertSame(3, Ticket::count());
        $this->assertDatabaseCount('asistente_rag_evaluaciones', 0);
        $this->assertDatabaseCount('asistente_rag_fuentes', 0);
        $this->assertDatabaseCount('auditoria', 2);
        $this->assertDatabaseCount('ticket_seguimiento', 2);
        $this->assertDatabaseCount('ticket_historial', 5);
    }

    public function test_seeded_roles_keep_the_expected_distribution(): void
    {
        $distribucion = Rol::query()
            ->withCount('usuarios')
            ->orderBy('nombre')
            ->pluck('usuarios_count', 'nombre')
            ->all();

        $this->assertSame([
            'Administrador' => 1,
            'Solicitante' => 2,
            'Supervisor' => 1,
            'Tecnico' => 2,
        ], $distribucion);
    }

    public function test_seeded_tickets_match_the_demo_workflow(): void
    {
        $asignado = $this->ticket('TKT-2026-0001');
        $enProceso = $this->ticket('TKT-2026-0002');
        $abierto = $this->ticket('TKT-2026-0003');

        $this->assertSame(Ticket::ESTADO_ASIGNADO, (int) $asignado->id_estado);
        $this->assertSame('tecnico1.demo@demo.test', $asignado->tecnicoAsignado?->email);
        $this->assertSame('supervisor.demo@demo.test', $asignado->supervisorAsignador?->email);

        $this->assertSame(Ticket::ESTADO_EN_PROCESO, (int) $enProceso->id_estado);
        $this->assertSame('tecnico1.demo@demo.test', $enProceso->tecnicoAsignado?->email);

        $this->assertSame(Ticket::ESTADO_ABIERTO, (int) $abierto->id_estado);
        $this->assertNull($abierto->id_tecnico_asignado);
        $this->assertNull($abierto->id_supervisor_asignador);
    }

    public function test_all_demo_users_are_marked_as_synthetic_and_share_the_demo_password(): void
    {
        $usuarios = Usuario::query()->with('rol')->get();

        $this->assertCount(6, $usuarios);
        $this->assertTrue(
            $usuarios->every(fn (Usuario $usuario): bool => str_contains(
                $usuario->nombre_completo,
                'dato sintético'
            ))
        );

        foreach ($usuarios as $usuario) {
            $this->assertNotSame('123456', $usuario->password_hash);
            $this->assertTrue(Hash::check('123456', $usuario->password_hash));
            $this->assertNotNull($usuario->rol);
        }
    }

    public function test_running_the_seeders_twice_does_not_duplicate_records(): void
    {
        $this->seed();

        $this->assertSame(4, Rol::count());
        $this->assertSame(6, Usuario::count());
        $this->assertSame(6, Servicio::count());
        $this->assertSame(6, Categoria::count());
        $this->assertSame(4, Prioridad::count());
        $this->assertSame(5, Estado::count());
        $this->assertSame(4, BaseConocimiento::count());
        $this->assertSame(3, Ticket::count());
        $this->assertDatabaseCount('auditoria', 2);
        $this->assertDatabaseCount('ticket_seguimiento', 2);
        $this->assertDatabaseCount('ticket_historial', 5);
    }

    private function ticket(string $codigo): Ticket
    {
        return Ticket::where('codigo_ticket', $codigo)->firstOrFail();
    }
}
