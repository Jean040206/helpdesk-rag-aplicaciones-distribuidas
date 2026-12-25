<?php

namespace App\Console\Commands;

use App\Contracts\LlmClient;
use App\Services\Llm\LlmException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class VerificarModeloIa extends Command
{
    protected $signature = 'ia:verificar-modelo
        {--solo-listar : Consulta la lista de modelos habilitados sin hacer una llamada de generación}';

    protected $description = 'Verifica la clave, los modelos habilitados y una llamada controlada al modelo Gemini configurado';

    public function handle(LlmClient $llm): int
    {
        $clave = trim((string) config('services.gemini.key'));
        $modelo = trim((string) config('services.gemini.model', 'gemini-4-hydrogen'));
        $respaldo = trim((string) config('services.gemini.fallback_model', 'gemini-helium'));
        $baseUrl = rtrim((string) config('services.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta'), '/');

        $this->line("Modelo configurado: {$modelo}");
        $this->line('Modelo de respaldo: '.($respaldo !== '' ? $respaldo : '(no configurado)'));

        if ($clave === '') {
            $this->error('GEMINI_API_KEY no está configurada; la verificación no aplica en este entorno.');

            return self::FAILURE;
        }

        $listadoOk = $this->listarModelos($clave, $baseUrl);

        if ($this->option('solo-listar')) {
            return $listadoOk ? self::SUCCESS : self::FAILURE;
        }

        $inicio = hrtime(true);

        try {
            $respuesta = $llm->generate(
                'Devuelve únicamente este objeto JSON: {"ok": true, "proposito": "verificacion"}',
                [
                    'system' => 'Eres un verificador. Responde solo con el objeto JSON solicitado.',
                    'temperature' => 0.0,
                    'max_output_tokens' => 256,
                    'response_json' => true,
                ]
            );
        } catch (LlmException|Throwable $exception) {
            $this->error('Fallo la llamada de generación: '.$this->ocultarClave($exception->getMessage(), $clave));

            return self::FAILURE;
        }

        $duracionMs = (int) round((hrtime(true) - $inicio) / 1_000_000);

        $this->info('Llamada de generación correcta.');
        $this->line('Modelo solicitado: '.$modelo);
        $this->line('Modelo reportado (modelVersion): '.($respuesta->model ?? '(no informado)'));
        $this->line('¿Se usó el respaldo?: '.(($respuesta->model !== null && $respuesta->model !== $modelo && str_contains((string) $respuesta->model, $respaldo)) ? 'sí' : 'no'));
        $this->line('Tokens de entrada: '.($respuesta->promptTokens ?? 'n/d'));
        $this->line('Tokens de salida: '.($respuesta->completionTokens ?? 'n/d'));
        $this->line("Latencia: {$duracionMs} ms");
        $this->line('Contenido: '.Str::limit(preg_replace('/\s+/', ' ', $respuesta->content) ?? $respuesta->content, 200, ''));

        return self::SUCCESS;
    }

    private function listarModelos(string $clave, string $baseUrl): bool
    {
        try {
            $respuesta = Http::withOptions(['force_ip_resolve' => 'v4'])
                ->withHeaders([
                    'x-goog-api-key' => $clave,
                    'Accept' => 'application/json',
                ])
                ->connectTimeout(10)
                ->timeout(30)
                ->get("{$baseUrl}/models", ['pageSize' => 1000]);
        } catch (Throwable $exception) {
            $this->warn('No se pudo consultar la lista de modelos: '.$this->ocultarClave($exception->getMessage(), $clave));

            return false;
        }

        if ($respuesta->failed()) {
            $detalle = (string) (data_get($respuesta->json(), 'error.message') ?: Str::limit($respuesta->body(), 500, ''));
            $this->warn("Lista de modelos: HTTP {$respuesta->status()} — ".$this->ocultarClave($detalle, $clave));

            return false;
        }

        $modelos = collect($respuesta->json('models', []))
            ->filter(fn (array $m): bool => in_array('generateContent', (array) ($m['supportedGenerationMethods'] ?? []), true))
            ->map(fn (array $m): string => (string) ($m['name'] ?? ''))
            ->filter()
            ->values();

        $this->info('Lista de modelos: HTTP '.$respuesta->status().' — '.$modelos->count().' compatible(s) con generateContent.');

        foreach ($modelos as $nombre) {
            $this->line(' - '.$nombre);
        }

        return true;
    }

    private function ocultarClave(string $mensaje, string $clave): string
    {
        return $clave !== '' ? str_replace($clave, '[API_KEY_OCULTA]', $mensaje) : $mensaje;
    }
}
