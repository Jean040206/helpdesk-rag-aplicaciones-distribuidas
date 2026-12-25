<?php

namespace Tests\Feature;

use App\Enums\MetodoIa;
use App\Models\BaseConocimiento;
use App\Models\EvaluacionRag;
use App\Models\Ticket;
use App\Models\Usuario;
use App\Services\Rag\AsistenteRagService;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\ResetsTruncatedDatabase;
use Tests\TestCase;

class AsistenteRagMetodosTest extends TestCase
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

    public function test_llm_sin_contexto_generates_a_recommendation_without_retrieval(): void
    {
        $tecnico = $this->usuario('tecnico1.demo@demo.test');
        $ticket = $this->ticket('TKT-2026-0001');

        $this->fakeGeminiSuccess();

        $this->actingAs($tecnico)
            ->post(route('tickets.rag.generate', $ticket), ['metodo_ia' => 'LLM_Sin_Contexto'])
            ->assertRedirect(route('tickets.show', $ticket).'#rag')
            ->assertSessionHas('status');

        $evaluacion = EvaluacionRag::query()->latest('id_evaluacion_rag')->firstOrFail();

        $this->assertSame('LLM_Sin_Contexto', $evaluacion->metodo_ia);
        $this->assertSame('exitosa', $evaluacion->estado);
        $this->assertSame('gemini-4-hydrogen', $evaluacion->modelo_utilizado);
        $this->assertSame(0, $evaluacion->fuentes()->count());
        $this->assertNull($evaluacion->id_articulo_recuperado);
        $this->assertSame(0, $evaluacion->parametros['fuentes_recuperadas']);
        $this->assertNull($evaluacion->parametros['consulta_recuperacion']);
        $this->assertSame('LLM_Sin_Contexto', $evaluacion->parametros['metodo']);
        $this->assertStringContainsString('TKT-2026-0001', $evaluacion->prompt_enviado);
        $this->assertStringContainsString('CATÁLOGO DE REFERENCIA', $evaluacion->prompt_enviado);
        $this->assertStringNotContainsString('ARTÍCULOS RECUPERADOS', $evaluacion->prompt_enviado);
        $this->assertStringNotContainsString('KB-2026-001', $evaluacion->prompt_enviado);

        $this->assertDatabaseHas('auditoria', [
            'accion' => 'GENERAR_RECOMENDACION_IA',
            'id_usuario' => $tecnico->id_usuario,
        ]);

        Http::assertSent(function (ClientRequest $request): bool {
            $prompt = $request['contents'][0]['parts'][0]['text'];
            $sistema = $request['systemInstruction']['parts'][0]['text'];

            return str_contains($prompt, 'SIN CONTEXTO RECUPERADO')
                && str_contains($prompt, 'Sistemas Institucionales > Acceso y Credenciales Incorrectas')
                && ! str_contains($prompt, 'ARTÍCULOS RECUPERADOS')
                && str_contains($sistema, 'no dispones de artículos');
        });
    }

    public function test_invalid_method_is_rejected_without_persisting_an_evaluation(): void
    {
        $tecnico = $this->usuario('tecnico1.demo@demo.test');
        $ticket = $this->ticket('TKT-2026-0001');

        $this->actingAs($tecnico)
            ->post(route('tickets.rag.generate', $ticket), ['metodo_ia' => 'MetodoInexistente'])
            ->assertSessionHasErrors('metodo_ia');

        $this->assertDatabaseCount('asistente_rag_evaluaciones', 0);
    }

    public function test_recuperacion_kb_builds_a_recommendation_from_the_top_article_without_llm(): void
    {
        $tecnico = $this->usuario('tecnico1.demo@demo.test');
        $ticket = $this->ticket('TKT-2026-0001');

        $evaluacion = app(AsistenteRagService::class)->generar(
            $ticket,
            $tecnico,
            MetodoIa::RecuperacionKb,
            true
        );

        Http::assertNothingSent();

        $this->assertSame('Recuperacion_KB', $evaluacion->metodo_ia);
        $this->assertSame('exitosa', $evaluacion->estado);
        $this->assertTrue($evaluacion->es_dato_sintetico);
        $this->assertNull($evaluacion->proveedor);
        $this->assertNull($evaluacion->modelo_utilizado);
        $this->assertNull($evaluacion->prompt_enviado);
        $this->assertNull($evaluacion->respuesta_cruda);
        $this->assertNull($evaluacion->tokens_entrada);
        $this->assertNull($evaluacion->tokens_salida);
        $this->assertNull($evaluacion->confianza);
        $this->assertNull($evaluacion->prioridad_sugerida);
        $this->assertNotNull($evaluacion->servicio_sugerido);
        $this->assertNotNull($evaluacion->categoria_sugerida);
        $this->assertNotNull($evaluacion->solucion_recomendada);
        $this->assertGreaterThanOrEqual(1, $evaluacion->fuentes()->count());
        $this->assertSame($evaluacion->fuentes()->count(), $evaluacion->parametros['fuentes_recuperadas']);
        $this->assertSame('Recuperacion_KB', $evaluacion->parametros['metodo']);
        $this->assertNull($evaluacion->parametros['modelo_configurado']);
        $this->assertNotEmpty($evaluacion->respuesta_estructurada['articulos_relevantes']);
    }

    public function test_recuperacion_kb_registers_an_error_when_no_articles_are_retrieved(): void
    {
        BaseConocimiento::query()->delete();

        $tecnico = $this->usuario('tecnico1.demo@demo.test');
        $ticket = $this->ticket('TKT-2026-0001');

        $evaluacion = app(AsistenteRagService::class)->generar(
            $ticket,
            $tecnico,
            MetodoIa::RecuperacionKb
        );

        $this->assertSame('error', $evaluacion->estado);
        $this->assertStringContainsString('No se recuperaron artículos', (string) $evaluacion->error_mensaje);
        $this->assertNull($evaluacion->solucion_recomendada);
        $this->assertSame(0, $evaluacion->fuentes()->count());
    }

    public function test_service_keeps_rag_as_default_method_and_persists_the_synthetic_flag(): void
    {
        $tecnico = $this->usuario('tecnico1.demo@demo.test');
        $ticket = $this->ticket('TKT-2026-0001');

        $this->fakeGeminiSuccess();

        $evaluacion = app(AsistenteRagService::class)->generar($ticket, $tecnico, esDatoSintetico: true);

        $this->assertSame('Asistente_RAG', $evaluacion->metodo_ia);
        $this->assertTrue($evaluacion->es_dato_sintetico);
        $this->assertGreaterThanOrEqual(1, $evaluacion->fuentes()->count());
        $this->assertStringContainsString('ARTÍCULOS RECUPERADOS', $evaluacion->prompt_enviado);
        $this->assertStringContainsString('CATÁLOGO DE REFERENCIA', $evaluacion->prompt_enviado);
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
                            'text' => json_encode([
                                'categoria_sugerida' => 'Acceso y Credenciales Incorrectas',
                                'prioridad_sugerida' => 'Alta',
                                'servicio_sugerido' => 'Sistemas Institucionales',
                                'posible_causa' => 'Reiniciar el bloqueo de la cuenta',
                                'solucion_recomendada' => '1. Verificar el estado de la cuenta. 2. Reiniciar el contador de intentos.',
                                'confianza' => 87.5,
                                'articulos_relevantes' => [],
                            ], JSON_UNESCAPED_UNICODE),
                        ]],
                    ],
                    'finishReason' => 'STOP',
                ]],
                'usageMetadata' => [
                    'promptTokenCount' => 120,
                    'candidatesTokenCount' => 60,
                ],
                'modelVersion' => 'gemini-4-hydrogen',
            ], 200),
        ]);
    }
}
