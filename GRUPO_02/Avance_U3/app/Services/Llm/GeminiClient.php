<?php

namespace App\Services\Llm;

use App\Contracts\LlmClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class GeminiClient implements LlmClient
{
    public function generate(string $prompt, array $options = []): LlmResponse
    {
        $clave = trim((string) config('services.gemini.key'));

        if ($clave === '') {
            throw new LlmException('No se configuró la API key de Gemini (GEMINI_API_KEY).');
        }

        $modelo = trim((string) config('services.gemini.model', 'gemini-4-hydrogen'));
        $respaldo = trim((string) config('services.gemini.fallback_model', 'gemini-helium'));
        $payload = $this->construirPayload($prompt, $options);

        $intento = $this->enviar($clave, $modelo, $payload);

        if ($intento['respuesta']->failed()
            && $respaldo !== ''
            && $respaldo !== $modelo
            && $this->debeUsarRespaldo($intento['respuesta'])) {
            $alternativo = $this->enviar($clave, $respaldo, $payload);

            if ($alternativo['respuesta']->failed()) {
                throw new LlmException(
                    "Gemini no aceptó el modelo configurado ({$modelo}) [HTTP {$intento['respuesta']->status()}] "
                    ."ni el de respaldo ({$respaldo}) [HTTP {$alternativo['respuesta']->status()}]. "
                    .$this->detalleError($intento['respuesta'], $clave)
                    .' | Respaldo: '.$this->detalleError($alternativo['respuesta'], $clave)
                );
            }

            $intento = $alternativo;
        }

        $respuesta = $intento['respuesta'];
        $modeloUsado = $intento['modelo'];

        if ($respuesta->failed()) {
            throw new LlmException(
                "Gemini respondió HTTP {$respuesta->status()}: ".$this->detalleError($respuesta, $clave)
            );
        }

        $datos = $respuesta->json();
        $contenido = $this->extraerTexto($datos);

        if ($contenido === null || trim($contenido) === '') {
            $bloqueo = data_get($datos, 'promptFeedback.blockReason');

            throw new LlmException(
                $bloqueo
                    ? "La respuesta fue bloqueada por Gemini ({$bloqueo})."
                    : 'Gemini no devolvió contenido utilizable.'
            );
        }

        $tokensEntrada = data_get($datos, 'usageMetadata.promptTokenCount');
        $tokensSalida = data_get($datos, 'usageMetadata.candidatesTokenCount');
        $modeloReportado = data_get($datos, 'modelVersion');

        return new LlmResponse(
            content: trim($contenido),
            model: is_string($modeloReportado) && $modeloReportado !== '' ? $modeloReportado : $modeloUsado,
            promptTokens: is_numeric($tokensEntrada) ? (int) $tokensEntrada : null,
            completionTokens: is_numeric($tokensSalida) ? (int) $tokensSalida : null,
            raw: is_array($datos) ? $datos : [],
        );
    }

    /**
     * @param  array{system?: string, temperature?: float, max_output_tokens?: int, response_json?: bool}  $options
     * @return array<string, mixed>
     */
    private function construirPayload(string $prompt, array $options): array
    {
        $payload = [
            'contents' => [
                [
                    'role' => 'user',
                    'parts' => [
                        ['text' => $prompt],
                    ],
                ],
            ],
            'generationConfig' => array_filter([
                'temperature' => $options['temperature'] ?? config('services.gemini.temperature'),
                'maxOutputTokens' => $options['max_output_tokens'] ?? config('services.gemini.max_output_tokens'),
                'responseMimeType' => ($options['response_json'] ?? true) ? 'application/json' : null,
            ], fn (mixed $valor): bool => $valor !== null),
        ];

        $instruccionesSistema = trim((string) ($options['system'] ?? ''));

        if ($instruccionesSistema !== '') {
            $payload['systemInstruction'] = [
                'parts' => [
                    ['text' => $instruccionesSistema],
                ],
            ];
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{respuesta: Response, modelo: string}
     */
    private function enviar(string $clave, string $modelo, array $payload): array
    {
        $baseUrl = rtrim((string) config('services.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta'), '/');
        $timeout = max(5, (int) config('services.gemini.timeout', 45));

        try {
            $respuesta = Http::withOptions([
                'force_ip_resolve' => 'v4',
            ])
                ->withHeaders([
                    'x-goog-api-key' => $clave,
                    'Accept' => 'application/json',
                ])
                ->connectTimeout(10)
                ->timeout($timeout)
                ->post("{$baseUrl}/models/{$modelo}:generateContent", $payload);
        } catch (ConnectionException $exception) {
            throw new LlmException(
                'No se pudo conectar con Gemini: '.$this->ocultarClave($exception->getMessage(), $clave),
                0,
                $exception
            );
        }

        return ['respuesta' => $respuesta, 'modelo' => $modelo];
    }

    /**
     * Toma la primera parte de texto visible; ignora las partes marcadas como
     * "thought" que algunos modelos devuelven antes de la respuesta.
     *
     * @param  array<string, mixed>  $datos
     */
    private function extraerTexto(array $datos): ?string
    {
        $partes = data_get($datos, 'candidates.0.content.parts');

        if (! is_array($partes)) {
            return null;
        }

        foreach ($partes as $parte) {
            if (! is_array($parte) || ($parte['thought'] ?? false) === true) {
                continue;
            }

            $texto = $parte['text'] ?? null;

            if (is_string($texto) && trim($texto) !== '') {
                return $texto;
            }
        }

        return null;
    }

    /**
     * Usa el modelo de respaldo cuando el principal no está disponible
     * (404 o mensaje de modelo inexistente) o cuando el proveedor informa
     * saturación temporal (503).
     */
    private function debeUsarRespaldo(Response $respuesta): bool
    {
        if (in_array($respuesta->status(), [404, 503], true)) {
            return true;
        }

        if ($respuesta->status() !== 400) {
            return false;
        }

        $detalle = Str::lower($this->detalleError($respuesta, ''));

        foreach (['not found', 'is not found', 'not supported', 'no longer available', 'not available', 'unsupported model'] as $marca) {
            if (str_contains($detalle, $marca)) {
                return true;
            }
        }

        return false;
    }

    private function detalleError(Response $respuesta, string $clave): string
    {
        $detalle = (string) (
            data_get($respuesta->json(), 'error.message')
            ?: Str::limit($respuesta->body(), 500, '')
        );

        return $this->ocultarClave($detalle, $clave);
    }

    private function ocultarClave(string $mensaje, string $clave): string
    {
        return $clave !== '' ? str_replace($clave, '[API_KEY_OCULTA]', $mensaje) : $mensaje;
    }
}
