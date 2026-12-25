<?php

namespace Tests\Feature;

use App\Contracts\LlmClient;
use App\Services\Llm\LlmException;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GeminiClientTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.gemini.key' => 'clave-secreta-de-prueba',
            'services.gemini.model' => 'gemini-4-hydrogen',
            'services.gemini.fallback_model' => 'gemini-helium',
            'services.gemini.timeout' => 10,
            'services.gemini.temperature' => 0.2,
            'services.gemini.max_output_tokens' => 2048,
        ]);

        Http::preventStrayRequests();
    }

    public function test_gemini_client_sends_system_instruction_and_parses_the_response(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => '{"resultado":"ok"}']]],
                    'finishReason' => 'STOP',
                ]],
                'usageMetadata' => [
                    'promptTokenCount' => 45,
                    'candidatesTokenCount' => 12,
                ],
                'modelVersion' => 'gemini-4-hydrogen',
            ], 200),
        ]);

        $respuesta = app(LlmClient::class)->generate('Analiza el ticket', [
            'system' => 'Eres un asistente técnico.',
            'temperature' => 0.1,
            'response_json' => true,
        ]);

        $this->assertSame('{"resultado":"ok"}', $respuesta->content);
        $this->assertSame('gemini-4-hydrogen', $respuesta->model);
        $this->assertSame(45, $respuesta->promptTokens);
        $this->assertSame(12, $respuesta->completionTokens);

        Http::assertSent(function (ClientRequest $request): bool {
            return str_contains($request->url(), '/models/gemini-4-hydrogen:generateContent')
                && $request->hasHeader('x-goog-api-key', 'clave-secreta-de-prueba')
                && $request['systemInstruction']['parts'][0]['text'] === 'Eres un asistente técnico.'
                && $request['generationConfig']['temperature'] === 0.1
                && $request['generationConfig']['responseMimeType'] === 'application/json';
        });
    }

    public function test_gemini_client_requires_an_api_key(): void
    {
        config(['services.gemini.key' => null]);

        $this->expectException(LlmException::class);
        $this->expectExceptionMessage('GEMINI_API_KEY');

        app(LlmClient::class)->generate('Consulta');
    }

    public function test_gemini_client_reports_http_errors_without_exposing_the_key(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'error' => ['message' => 'La clave clave-secreta-de-prueba no es válida.'],
            ], 401),
        ]);

        try {
            app(LlmClient::class)->generate('Consulta');
            $this->fail('Se esperaba una LlmException.');
        } catch (LlmException $exception) {
            $this->assertStringContainsString('HTTP 401', $exception->getMessage());
            $this->assertStringContainsString('[API_KEY_OCULTA]', $exception->getMessage());
            $this->assertStringNotContainsString('clave-secreta-de-prueba', $exception->getMessage());
        }
    }

    public function test_gemini_client_rejects_responses_without_content(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [],
                'promptFeedback' => ['blockReason' => 'SAFETY'],
            ], 200),
        ]);

        $this->expectException(LlmException::class);
        $this->expectExceptionMessage('SAFETY');

        app(LlmClient::class)->generate('Consulta');
    }

    public function test_gemini_client_uses_the_fallback_model_when_the_primary_is_not_available(): void
    {
        Http::fake([
            '*models/gemini-4-hydrogen:generateContent*' => Http::response([
                'error' => ['message' => 'models/gemini-4-hydrogen is not found for API version v1beta'],
            ], 404),
            '*models/gemini-helium:generateContent*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => '{"resultado":"respaldo"}']]],
                    'finishReason' => 'STOP',
                ]],
                'usageMetadata' => [
                    'promptTokenCount' => 10,
                    'candidatesTokenCount' => 5,
                ],
                'modelVersion' => 'gemini-helium',
            ], 200),
        ]);

        $respuesta = app(LlmClient::class)->generate('Consulta');

        $this->assertSame('gemini-helium', $respuesta->model);
        $this->assertSame('{"resultado":"respaldo"}', $respuesta->content);
        $this->assertSame(10, $respuesta->promptTokens);
        $this->assertSame(5, $respuesta->completionTokens);
        Http::assertSentCount(2);
    }

    public function test_gemini_client_uses_the_fallback_model_on_a_temporary_503_from_the_primary(): void
    {
        Http::fake([
            '*models/gemini-4-hydrogen:generateContent*' => Http::response([
                'error' => ['message' => 'This model is currently experiencing high demand.'],
            ], 503),
            '*models/gemini-helium:generateContent*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => '{"resultado":"ok"}']]],
                    'finishReason' => 'STOP',
                ]],
                'modelVersion' => 'gemini-helium',
            ], 200),
        ]);

        $respuesta = app(LlmClient::class)->generate('Consulta');

        $this->assertSame('gemini-helium', $respuesta->model);
        Http::assertSentCount(2);
    }

    public function test_gemini_client_ignores_thought_parts_before_the_visible_answer(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [
                        ['thought' => true, 'text' => 'Razonamiento interno'],
                        ['text' => '{"resultado":"visible"}', 'thoughtSignature' => 'firma'],
                    ]],
                    'finishReason' => 'STOP',
                ]],
                'modelVersion' => 'gemini-helium',
            ], 200),
        ]);

        $respuesta = app(LlmClient::class)->generate('Consulta');

        $this->assertSame('{"resultado":"visible"}', $respuesta->content);
        $this->assertSame('gemini-helium', $respuesta->model);
    }

    public function test_gemini_client_does_not_use_the_fallback_model_on_authentication_errors(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'error' => ['message' => 'API key not valid.'],
            ], 400),
        ]);

        try {
            app(LlmClient::class)->generate('Consulta');
            $this->fail('Se esperaba una LlmException.');
        } catch (LlmException $exception) {
            $this->assertStringContainsString('HTTP 400', $exception->getMessage());
            $this->assertStringContainsString('API key not valid.', $exception->getMessage());
        }

        Http::assertSentCount(1);
    }

    public function test_gemini_client_reports_both_models_when_the_fallback_also_fails(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'error' => ['message' => 'model is not found'],
            ], 404),
        ]);

        try {
            app(LlmClient::class)->generate('Consulta');
            $this->fail('Se esperaba una LlmException.');
        } catch (LlmException $exception) {
            $this->assertStringContainsString('gemini-4-hydrogen', $exception->getMessage());
            $this->assertStringContainsString('gemini-helium', $exception->getMessage());
            $this->assertStringContainsString('HTTP 404', $exception->getMessage());
        }

        Http::assertSentCount(2);
    }

    public function test_ia_verify_command_lists_models_and_makes_a_controlled_call(): void
    {
        Http::fake([
            '*generateContent*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => '{"ok":true,"proposito":"verificacion"}']]],
                    'finishReason' => 'STOP',
                ]],
                'usageMetadata' => [
                    'promptTokenCount' => 12,
                    'candidatesTokenCount' => 9,
                ],
                'modelVersion' => 'gemini-4-hydrogen',
            ], 200),
            '*/models?*' => Http::response([
                'models' => [[
                    'name' => 'models/gemini-4-hydrogen',
                    'supportedGenerationMethods' => ['generateContent'],
                ]],
            ], 200),
        ]);

        $this->artisan('ia:verificar-modelo')
            ->expectsOutputToContain('Lista de modelos: HTTP 200 — 1 compatible(s) con generateContent.')
            ->expectsOutputToContain('Modelo reportado (modelVersion): gemini-4-hydrogen')
            ->expectsOutputToContain('Llamada de generación correcta.')
            ->assertExitCode(0);
    }
}
