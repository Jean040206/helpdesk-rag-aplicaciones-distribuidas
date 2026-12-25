<?php

namespace Tests\Feature;

use App\Models\EvaluacionRag;
use App\Models\Ticket;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\ResetsTruncatedDatabase;
use Tests\TestCase;

class RagFlowsTest extends TestCase
{
    use DatabaseTruncation, ResetsTruncatedDatabase;

    protected $seed = true;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.gemini.key' => 'clave-de-prueba',
            'services.gemini.model' => 'gemini-4-hydrogen',
            'services.gemini.temperature' => 0.2,
            'services.gemini.max_output_tokens' => 2048,
        ]);

        Http::preventStrayRequests();
    }

    public function test_supervisor_and_admin_can_generate_recommendations(): void
    {
        $casos = [
            'supervisor.demo@demo.test' => 'TKT-2026-0001',
            'admin.demo@demo.test' => 'TKT-2026-0002',
        ];

        foreach ($casos as $email => $codigoTicket) {
            $usuario = $this->usuario($email);
            $ticket = $this->ticket($codigoTicket);

            $this->fakeGeminiSuccess();

            $this->actingAs($usuario)
                ->post(route('tickets.rag.generate', $ticket))
                ->assertRedirect(route('tickets.show', $ticket).'#rag')
                ->assertSessionHas('status');

            $evaluacion = EvaluacionRag::query()->latest('id_evaluacion_rag')->firstOrFail();

            $this->assertSame('exitosa', $evaluacion->estado);
            $this->assertSame($usuario->id_usuario, (int) $evaluacion->id_tecnico_evaluador);
            $this->assertSame('Asistente_RAG', $evaluacion->metodo_ia);
            $this->assertGreaterThanOrEqual(1, $evaluacion->fuentes()->count());
        }

        Http::assertSent(fn (ClientRequest $request): bool => str_contains(
            $request['contents'][0]['parts'][0]['text'],
            'TKT-2026-0002'
        ));
    }

    public function test_closed_ticket_blocks_rag_decisions(): void
    {
        $tecnico = $this->usuario('tecnico1.demo@demo.test');
        $ticket = $this->ticket('TKT-2026-0001');
        $evaluacion = $this->generarRecomendacion($ticket, $tecnico);

        $ticket->update(['id_estado' => Ticket::ESTADO_CERRADO]);

        $this->actingAs($tecnico)
            ->post(route('tickets.rag.decision', [$ticket, $evaluacion]), [
                'decision_tecnico' => 'Aceptada',
            ])
            ->assertForbidden();

        $evaluacion->refresh();
        $this->assertSame('Pendiente', $evaluacion->decision_tecnico);
        $this->assertNull($evaluacion->fecha_decision);
    }

    public function test_evaluation_from_another_ticket_cannot_be_decided(): void
    {
        $tecnico = $this->usuario('tecnico1.demo@demo.test');
        $ticket = $this->ticket('TKT-2026-0001');
        $otroTicket = $this->ticket('TKT-2026-0002');
        $evaluacion = $this->generarRecomendacion($ticket, $tecnico);

        $this->actingAs($tecnico)
            ->post(route('tickets.rag.decision', [$otroTicket, $evaluacion]), [
                'decision_tecnico' => 'Aceptada',
            ])
            ->assertNotFound();

        $this->assertSame('Pendiente', $evaluacion->fresh()->decision_tecnico);
    }

    public function test_error_evaluations_cannot_be_decided(): void
    {
        $tecnico = $this->usuario('tecnico1.demo@demo.test');
        $ticket = $this->ticket('TKT-2026-0001');
        $evaluacion = $this->evaluacion($ticket, 'error', 'Pendiente');

        $this->actingAs($tecnico)
            ->post(route('tickets.rag.decision', [$ticket, $evaluacion]), [
                'decision_tecnico' => 'Aceptada',
            ])
            ->assertRedirect(route('tickets.show', $ticket).'#rag')
            ->assertSessionHas('error');

        $evaluacion->refresh();
        $this->assertSame('Pendiente', $evaluacion->decision_tecnico);
        $this->assertNull($evaluacion->solucion_final_tecnico);
    }

    public function test_rag_log_filters_by_state_decision_and_text(): void
    {
        $admin = $this->usuario('admin.demo@demo.test');
        $evaluacionAceptada = $this->evaluacion(
            $this->ticket('TKT-2026-0001'),
            'exitosa',
            'Aceptada',
            'gemini-4-hydrogen'
        );
        $evaluacionError = $this->evaluacion(
            $this->ticket('TKT-2026-0002'),
            'error',
            'Pendiente',
            'gemini-4-hydrogen'
        );
        $evaluacionDescartada = $this->evaluacion(
            $this->ticket('TKT-2026-0001'),
            'exitosa',
            'Descartada',
            'modelo-experimental'
        );

        $this->assertSame(
            $this->ids($evaluacionAceptada, $evaluacionError, $evaluacionDescartada),
            $this->idsDe($this->actingAs($admin)->get(route('rag.index')))
        );

        $this->assertSame(
            [$evaluacionError->id_evaluacion_rag],
            $this->idsDe($this->actingAs($admin)->get(route('rag.index', ['estado' => 'error'])))
        );

        $this->assertSame(
            [$evaluacionAceptada->id_evaluacion_rag],
            $this->idsDe($this->actingAs($admin)->get(route('rag.index', ['decision' => 'Aceptada'])))
        );

        $this->assertSame(
            [$evaluacionError->id_evaluacion_rag],
            $this->idsDe($this->actingAs($admin)->get(route('rag.index', ['q' => 'TKT-2026-0002'])))
        );

        $this->assertSame(
            [$evaluacionDescartada->id_evaluacion_rag],
            $this->idsDe($this->actingAs($admin)->get(route('rag.index', ['q' => 'modelo-experimental'])))
        );

        $this->assertSame(
            $this->ids($evaluacionAceptada, $evaluacionDescartada),
            $this->idsDe($this->actingAs($admin)->get(route('rag.index', ['q' => 'No puedo acceder'])))
        );

        $this->assertSame(
            $this->ids($evaluacionAceptada, $evaluacionError, $evaluacionDescartada),
            $this->idsDe($this->actingAs($admin)->get(route('rag.index', [
                'estado' => 'invalido',
                'decision' => 'invalida',
            ])))
        );
    }

    public function test_rag_log_search_treats_like_wildcards_as_literal_text(): void
    {
        $admin = $this->usuario('admin.demo@demo.test');
        $evaluacion = $this->evaluacion(
            $this->ticket('TKT-2026-0001'),
            'exitosa',
            'Aceptada',
            'modelo-100%'
        );

        $this->assertSame(
            [$evaluacion->id_evaluacion_rag],
            $this->idsDe($this->actingAs($admin)->get(route('rag.index', ['q' => '100%'])))
        );

        $this->assertSame(
            [$evaluacion->id_evaluacion_rag],
            $this->idsDe($this->actingAs($admin)->get(route('rag.index', ['q' => '%'])))
        );

        $this->assertSame(
            [],
            $this->idsDe($this->actingAs($admin)->get(route('rag.index', ['q' => '_'])))
        );
    }

    public function test_rag_log_pagination_preserves_filters(): void
    {
        $admin = $this->usuario('admin.demo@demo.test');
        $ticket = $this->ticket('TKT-2026-0001');

        foreach (range(1, 17) as $indice) {
            $this->evaluacion($ticket, 'exitosa', 'Pendiente', 'modelo-paginado-'.$indice);
        }

        $primeraPagina = $this->actingAs($admin)
            ->get(route('rag.index', ['estado' => 'exitosa']));

        $primeraPagina->assertOk();
        $paginador = $primeraPagina->viewData('evaluaciones');
        $this->assertSame(17, $paginador->total());
        $this->assertCount(15, $paginador->items());
        $this->assertStringContainsString('estado=exitosa', $paginador->url(2));

        $segundaPagina = $this->actingAs($admin)
            ->get(route('rag.index', ['estado' => 'exitosa', 'page' => 2]));

        $segundaPagina->assertOk();
        $this->assertSame(17, $segundaPagina->viewData('evaluaciones')->total());
        $this->assertCount(2, $segundaPagina->viewData('evaluaciones')->items());
    }

    public function test_evaluation_detail_is_restricted_to_the_assigned_technician_and_supervisors(): void
    {
        $tecnico = $this->usuario('tecnico1.demo@demo.test');
        $otroTecnico = $this->usuario('tecnico2.demo@demo.test');
        $supervisor = $this->usuario('supervisor.demo@demo.test');
        $ticket = $this->ticket('TKT-2026-0001');
        $evaluacion = $this->generarRecomendacion($ticket, $tecnico);

        $this->actingAs($tecnico)
            ->get(route('rag.show', $evaluacion))
            ->assertOk()
            ->assertSee('Prompt enviado');

        $this->actingAs($supervisor)
            ->get(route('rag.show', $evaluacion))
            ->assertOk();

        $this->actingAs($otroTecnico)
            ->get(route('rag.show', $evaluacion))
            ->assertForbidden();
    }

    private function usuario(string $email): Usuario
    {
        return Usuario::where('email', $email)->firstOrFail();
    }

    private function ticket(string $codigo): Ticket
    {
        return Ticket::where('codigo_ticket', $codigo)->firstOrFail();
    }

    private function evaluacion(
        Ticket $ticket,
        string $estado,
        string $decision,
        string $modelo = 'gemini-4-hydrogen'
    ): EvaluacionRag {
        return EvaluacionRag::create([
            'id_ticket' => $ticket->id_ticket,
            'id_tecnico_evaluador' => $this->usuario('tecnico1.demo@demo.test')->id_usuario,
            'metodo_ia' => 'Asistente_RAG',
            'proveedor' => 'Google',
            'modelo_utilizado' => $modelo,
            'posible_causa' => 'Causa sintética de prueba.',
            'solucion_recomendada' => 'Solución sintética de prueba.',
            'decision_tecnico' => $decision,
            'estado' => $estado,
            'error_mensaje' => $estado === 'error' ? 'Error sintético de prueba.' : null,
        ]);
    }

    private function generarRecomendacion(Ticket $ticket, Usuario $usuario): EvaluacionRag
    {
        $this->fakeGeminiSuccess();

        $this->actingAs($usuario)
            ->post(route('tickets.rag.generate', $ticket))
            ->assertRedirect(route('tickets.show', $ticket).'#rag')
            ->assertSessionHas('status');

        return EvaluacionRag::query()->latest('id_evaluacion_rag')->firstOrFail();
    }

    private function fakeGeminiSuccess(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => json_encode([
                                'categoria_sugerida' => 'Acceso y Credenciales Incorrectas',
                                'prioridad_sugerida' => 'Alta',
                                'servicio_sugerido' => 'Sistemas Institucionales',
                                'posible_causa' => 'Cuenta bloqueada por intentos fallidos.',
                                'solucion_recomendada' => '1. Verificar la cuenta. 2. Reiniciar intentos. 3. Validar el acceso.',
                                'confianza' => 90,
                                'articulos_relevantes' => [1],
                            ], JSON_UNESCAPED_UNICODE),
                        ]],
                    ],
                    'finishReason' => 'STOP',
                ]],
                'usageMetadata' => [
                    'promptTokenCount' => 100,
                    'candidatesTokenCount' => 50,
                ],
                'modelVersion' => 'gemini-4-hydrogen',
            ], 200),
        ]);
    }

    /**
     * @return list<int>
     */
    private function ids(EvaluacionRag ...$evaluaciones): array
    {
        $ids = array_map(
            fn (EvaluacionRag $evaluacion): int => (int) $evaluacion->id_evaluacion_rag,
            $evaluaciones
        );
        sort($ids);

        return $ids;
    }

    /**
     * @return list<int>
     */
    private function idsDe($response): array
    {
        $response->assertOk();

        $ids = collect($response->viewData('evaluaciones')->items())
            ->pluck('id_evaluacion_rag')
            ->map(fn ($id): int => (int) $id)
            ->sort()
            ->values()
            ->all();

        return $ids;
    }
}
