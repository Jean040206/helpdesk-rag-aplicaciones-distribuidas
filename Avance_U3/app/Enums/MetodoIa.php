<?php

namespace App\Enums;

enum MetodoIa: string
{
    case AsistenteRag = 'Asistente_RAG';
    case LlmSinContexto = 'LLM_Sin_Contexto';
    case RecuperacionKb = 'Recuperacion_KB';

    public function etiqueta(): string
    {
        return match ($this) {
            self::AsistenteRag => 'Asistente RAG',
            self::LlmSinContexto => 'LLM sin contexto',
            self::RecuperacionKb => 'Recuperación en base de conocimiento',
        };
    }

    public function descripcion(): string
    {
        return match ($this) {
            self::AsistenteRag => 'Recupera artículos de la base de conocimiento y genera una recomendación con el modelo.',
            self::LlmSinContexto => 'Genera una recomendación con el modelo sin recuperar artículos de la base de conocimiento.',
            self::RecuperacionKb => 'Solo recupera artículos de la base de conocimiento, sin invocar al modelo.',
        };
    }

    public function usaRecuperacion(): bool
    {
        return $this !== self::LlmSinContexto;
    }

    public function usaLlm(): bool
    {
        return $this !== self::RecuperacionKb;
    }
}
