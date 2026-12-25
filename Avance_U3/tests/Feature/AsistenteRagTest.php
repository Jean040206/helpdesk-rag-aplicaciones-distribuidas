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

class AsistenteRagTest extends TestCase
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

    public function test_technician_can_generate_a_rag_recommendation(): void
    {
        $tecnico = $this->usuario('tecnico1.demo@demo.test');
        $ticket = $this->ticket('TKT-2026-0001');

        $this->fakeGeminiSuccess();

        $this->actingAs($tecnico)
            ->post(route('tickets.rag.generate', $ticket))
            ->assertRedirect(route('tickets.show', $ticket).'#rag')
            ->assertSessionHas('status');

        $evaluacion = EvaluacionRag::query()->latest('id_evaluacion_rag')->firstOrFail();

        $this->assertSame('exitosa', $evaluacion->estado);
        $this->assertSame('Asistente_RAG', $evaluacion->metodo_ia);
        $this->assertSame('Google', $evaluacion->proveedor);
        $this->assertSame('gemini-4-hydrogen', $evaluacion->modelo_utilizado);
        $this->assertFalse($evaluacion->es_dato_sintetico);
        $this->assertSame('Pendiente', $evaluacion->decision_tecnico);
        $this->assertSame(321, $evaluacion->tokens_entrada);
        $this->assertSame(123, $evaluacion->tokens_salida);
        $this->assertSame(87.5, $evaluacion->confianza);
        $this->assertStringContainsString('base de conocimiento', $evaluacion->prompt_enviado);
        $this->assertNotNull($evaluacion->respuesta_cruda);
        $this->assertSame('Reiniciar el bloqueo de la cuenta', $evaluacion->posible_causa);
        $this->assertStringContainsString('Verificar el estado de la cuenta', $evaluacion->solucion_recomendada);
        $this->assertSame($tecnico->id_usuario, (int) $evaluacion->id_tecnico_evaluador);
        $this->assertGreaterThanOrEqual(1, $evaluacion->fuentes()->count());
        $this->assertSame(
            'KB-2026-001',
            $evaluacion->fuentes()->with('articulo')->first()?->articulo?->codigo_articulo
        );

        $this->assertDatabaseHas('auditoria', [
            'accion' => 'GENERAR_RECOMENDACION_RAG',
            'id_usuario' => $tecnico->id_usuario,
        ]);

        Http::assertSent(function (ClientRequest $request): bool {
            return str_contains($request->url(), '/models/gemini-4-hydrogen:generateContent')
                && $request->hasHeader('x-goog-api-key', 'clave-de-prueba')
                && $request['generationConfig']['responseMimeType'] === 'application/json'
                && str_contains($request['systemInstruction']['parts'][0]['text'], 'información no confiable')
                && str_contains($request['contents'][0]['parts'][0]['text'], 'TKT-2026-0001')
                && str_contains($request['contents'][0]['parts'][0]['text'], 'KB-2026-001');
        });
    }

    public function test_solicitante_cannot_generate_a_rag_recommendation(): void
    {
        $solicitante = $this->usuario('docente.demo@demo.test');
        $ticket = $this->ticket('TKT-2026-0001');

        $this->actingAs($solicitante)
            ->post(route('tickets.rag.generate', $ticket))
            ->assertForbidden();

        $this->assertDatabaseCount('asistente_rag_evaluaciones', 0);
    }

    public function test_technician_cannot_generate_for_an_unassigned_ticket(): void
    {
        $tecnico = $this->usuario('tecnico2.demo@demo.test');
        $ticket = $this->ticket('TKT-2026-0001');

        $this->actingAs($tecnico)
            ->post(route('tickets.rag.generate', $ticket))
            ->assertForbidden();

        $this->assertDatabaseCount('asistente_rag_evaluaciones', 0);
    }

    public function test_closed_ticket_cannot_generate_a_rag_recommendation(): void
    {
        $tecnico = $this->usuario('tecnico1.demo@demo.test');
        $ticket = $this->ticket('TKT-2026-0001');

        $ticket->update([
            'id_estado' => Ticket::ESTADO_CERRADO,
            'solucion_aplicada' => 'Solución previa registrada.',
        ]);

        $this->actingAs($tecnico)
            ->post(route('tickets.rag.generate', $ticket))
            ->assertForbidden();

        $this->assertDatabaseCount('asistente_rag_evaluaciones', 0);
    }

    public function test_missing_gemini_key_is_logged_as_error_without_a_fake_recommendation(): void
    {
        config(['services.gemini.key' => null]);

        $tecnico = $this->usuario('tecnico1.demo@demo.test');
        $ticket = $this->ticket('TKT-2026-0001');

        $this->actingAs($tecnico)
            ->post(route('tickets.rag.generate', $ticket))
            ->assertRedirect(route('tickets.show', $ticket).'#rag')
            ->assertSessionHas('error');

        $evaluacion = EvaluacionRag::query()->latest('id_evaluacion_rag')->firstOrFail();

        $this->assertSame('error', $evaluacion->estado);
        $this->assertNull($evaluacion->solucion_recomendada);
        $this->assertNull($evaluacion->respuesta_estructurada);
        $this->assertStringContainsString('GEMINI_API_KEY', (string) $evaluacion->error_mensaje);
        $this->assertFalse($evaluacion->es_dato_sintetico);

        $this->assertDatabaseHas('auditoria', [
            'accion' => 'ERROR_RECOMENDACION_RAG',
            'id_usuario' => $tecnico->id_usuario,
        ]);
    }

    public function test_gemini_http_error_is_logged_as_error(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'error' => ['message' => 'Cuota agotada para la clave clave-de-prueba.'],
            ], 429),
        ]);

        $tecnico = $this->usuario('tecnico1.demo@demo.test');
        $ticket = $this->ticket('TKT-2026-0001');

        $this->actingAs($tecnico)
            ->post(route('tickets.rag.generate', $ticket))
            ->assertRedirect(route('tickets.show', $ticket).'#rag')
            ->assertSessionHas('error');

        $evaluacion = EvaluacionRag::query()->latest('id_evaluacion_rag')->firstOrFail();

        $this->assertSame('error', $evaluacion->estado);
        $this->assertStringContainsString('HTTP 429', (string) $evaluacion->error_mensaje);
        $this->assertStringNotContainsString('clave-de-prueba', (string) $evaluacion->error_mensaje);
    }

    public function test_invalid_json_from_gemini_is_logged_as_error(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => 'No puedo responder a esta solicitud.']]],
                    'finishReason' => 'STOP',
                ]],
                'usageMetadata' => ['promptTokenCount' => 10, 'candidatesTokenCount' => 5],
                'modelVersion' => 'gemini-4-hydrogen',
            ], 200),
        ]);

        $tecnico = $this->usuario('tecnico1.demo@demo.test');
        $ticket = $this->ticket('TKT-2026-0001');

        $this->actingAs($tecnico)
            ->post(route('tickets.rag.generate', $ticket))
            ->assertSessionHas('error');

        $evaluacion = EvaluacionRag::query()->latest('id_evaluacion_rag')->firstOrFail();

        $this->assertSame('error', $evaluacion->estado);
        $this->assertStringContainsString('JSON', (string) $evaluacion->error_mensaje);
        $this->assertNull($evaluacion->solucion_recomendada);
    }

    public function test_technician_can_accept_the_recommendation(): void
    {
        $tecnico = $this->usuario('tecnico1.demo@demo.test');
        $ticket = $this->ticket('TKT-2026-0001');
        $evaluacion = $this->generarRecomendacion($ticket, $tecnico);

        $this->actingAs($tecnico)
            ->post(route('tickets.rag.decision', [$ticket, $evaluacion]), [
                'decision_tecnico' => 'Aceptada',
            ])
            ->assertRedirect(route('tickets.show', $ticket).'#rag')
            ->assertSessionHas('status');

        $evaluacion->refresh();

        $this->assertSame('Aceptada', $evaluacion->decision_tecnico);
        $this->assertSame($evaluacion->solucion_recomendada, $evaluacion->solucion_final_tecnico);
        $this->assertNotNull($evaluacion->fecha_decision);
        $this->assertSame($tecnico->id_usuario, (int) $evaluacion->id_tecnico_evaluador);

        $this->assertDatabaseHas('auditoria', [
            'accion' => 'DECISION_RAG',
            'id_usuario' => $tecnico->id_usuario,
        ]);
    }

    public function test_modified_decision_requires_a_final_solution(): void
    {
        $tecnico = $this->usuario('tecnico1.demo@demo.test');
        $ticket = $this->ticket('TKT-2026-0001');
        $evaluacion = $this->generarRecomendacion($ticket, $tecnico);

        $this->actingAs($tecnico)
            ->post(route('tickets.rag.decision', [$ticket, $evaluacion]), [
                'decision_tecnico' => 'Modificada',
                'solucion_final_tecnico' => '',
            ])
            ->assertSessionHasErrors('solucion_final_tecnico');

        $this->assertSame('Pendiente', $evaluacion->fresh()->decision_tecnico);
    }

    public function test_discarded_decision_requires_a_comment(): void
    {
        $tecnico = $this->usuario('tecnico1.demo@demo.test');
        $ticket = $this->ticket('TKT-2026-0001');
        $evaluacion = $this->generarRecomendacion($ticket, $tecnico);

        $this->actingAs($tecnico)
            ->post(route('tickets.rag.decision', [$ticket, $evaluacion]), [
                'decision_tecnico' => 'Descartada',
                'comentario_tecnico' => '',
            ])
            ->assertSessionHasErrors('comentario_tecnico');

        $this->assertSame('Pendiente', $evaluacion->fresh()->decision_tecnico);
    }

    public function test_technician_can_modify_the_recommendation(): void
    {
        $tecnico = $this->usuario('tecnico1.demo@demo.test');
        $ticket = $this->ticket('TKT-2026-0001');
        $evaluacion = $this->generarRecomendacion($ticket, $tecnico);

        $this->actingAs($tecnico)
            ->post(route('tickets.rag.decision', [$ticket, $evaluacion]), [
                'decision_tecnico' => 'Modificada',
                'solucion_final_tecnico' => 'Se aplicó el procedimiento con un ajuste adicional.',
                'comentario_tecnico' => 'Se validó el cambio con el solicitante.',
            ])
            ->assertRedirect(route('tickets.show', $ticket).'#rag');

        $evaluacion->refresh();

        $this->assertSame('Modificada', $evaluacion->decision_tecnico);
        $this->assertSame('Se aplicó el procedimiento con un ajuste adicional.', $evaluacion->solucion_final_tecnico);
        $this->assertSame('Se validó el cambio con el solicitante.', $evaluacion->comentario_tecnico);
    }

    public function test_a_recorded_decision_cannot_be_changed(): void
    {
        $tecnico = $this->usuario('tecnico1.demo@demo.test');
        $ticket = $this->ticket('TKT-2026-0001');
        $evaluacion = $this->generarRecomendacion($ticket, $tecnico);

        $this->actingAs($tecnico)
            ->post(route('tickets.rag.decision', [$ticket, $evaluacion]), [
                'decision_tecnico' => 'Aceptada',
            ]);

        $this->actingAs($tecnico)
            ->post(route('tickets.rag.decision', [$ticket, $evaluacion]), [
                'decision_tecnico' => 'Descartada',
                'comentario_tecnico' => 'Cambio de opinión.',
            ])
            ->assertSessionHas('error');

        $this->assertSame('Aceptada', $evaluacion->fresh()->decision_tecnico);
    }

    public function test_only_authorized_roles_see_the_rag_panel(): void
    {
        $ticket = $this->ticket('TKT-2026-0001');

        $this->actingAs($this->usuario('docente.demo@demo.test'))
            ->get(route('tickets.show', $ticket))
            ->assertOk()
            ->assertDontSee('Asistente RAG');

        $this->actingAs($this->usuario('tecnico1.demo@demo.test'))
            ->get(route('tickets.show', $ticket))
            ->assertOk()
            ->assertSee('Asistente RAG')
            ->assertSee('Generar recomendación');

        $this->actingAs($this->usuario('supervisor.demo@demo.test'))
            ->get(route('tickets.show', $ticket))
            ->assertOk()
            ->assertSee('Asistente RAG');
    }

    public function test_admin_can_view_the_rag_log_and_evaluation_detail(): void
    {
        $tecnico = $this->usuario('tecnico1.demo@demo.test');
        $admin = $this->usuario('admin.demo@demo.test');
        $ticket = $this->ticket('TKT-2026-0001');
        $evaluacion = $this->generarRecomendacion($ticket, $tecnico);

        $this->actingAs($admin)
            ->get(route('rag.index'))
            ->assertOk()
            ->assertSee('TKT-2026-0001')
            ->assertSee('Evaluaciones RAG');

        $this->actingAs($admin)
            ->get(route('rag.show', $evaluacion))
            ->assertOk()
            ->assertSee('Prompt enviado')
            ->assertSee('Respuesta cruda del proveedor')
            ->assertSee('Reiniciar el bloqueo de la cuenta');

        $this->actingAs($tecnico)
            ->get(route('rag.index'))
            ->assertForbidden();

        $this->actingAs($this->usuario('docente.demo@demo.test'))
            ->get(route('rag.index'))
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

    private function fakeGeminiSuccess(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => json_encode($this->recomendacion(), JSON_UNESCAPED_UNICODE),
                        ]],
                    ],
                    'finishReason' => 'STOP',
                ]],
                'usageMetadata' => [
                    'promptTokenCount' => 321,
                    'candidatesTokenCount' => 123,
                ],
                'modelVersion' => 'gemini-4-hydrogen',
            ], 200),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function recomendacion(): array
    {
        return [
            'categoria_sugerida' => 'Acceso y Credenciales Incorrectas',
            'prioridad_sugerida' => 'Alta',
            'servicio_sugerido' => 'Sistemas Institucionales',
            'posible_causa' => 'Reiniciar el bloqueo de la cuenta',
            'solucion_recomendada' => '1. Verificar el estado de la cuenta. 2. Reiniciar el contador de intentos. 3. Validar el acceso.',
            'confianza' => 87.5,
            'articulos_relevantes' => [1],
        ];
    }

    private function generarRecomendacion(Ticket $ticket, Usuario $tecnico): EvaluacionRag
    {
        $this->fakeGeminiSuccess();

        $this->actingAs($tecnico)
            ->post(route('tickets.rag.generate', $ticket))
            ->assertRedirect(route('tickets.show', $ticket).'#rag')
            ->assertSessionHas('status');

        return EvaluacionRag::query()->latest('id_evaluacion_rag')->firstOrFail();
    }
}
