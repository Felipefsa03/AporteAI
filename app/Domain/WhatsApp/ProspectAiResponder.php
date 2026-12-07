<?php

declare(strict_types=1);

namespace App\Domain\WhatsApp;

use App\Domain\Conversation\LlmGateway;
use Throwable;

/**
 * Resposta institucional do bot de prospecto via LLM (Fase 3). Reusa o LlmGateway
 * guardado (circuit breaker, orçamento e validação de saída). O prompt é
 * institucional e proíbe recomendação; qualquer falha (provedor indisponível,
 * orçamento, saída rejeitada) cai no catálogo de roteiro.
 *
 * Ver docs/product/prospectos-conversa-bot.md §6 (Fase 3).
 */
final class ProspectAiResponder
{
    public function __construct(private readonly NumberRegistry $numbers)
    {
    }

    /** Devolve a resposta do LLM, ou $fallback (roteiro) quando indisponível/falho. */
    public function reply(string $message, string $fallback): string
    {
        if ((bool) config('prospect_bot.llm_enabled', false) !== true) {
            return $fallback;
        }

        $gateway = app(LlmGateway::class);
        if (! $gateway instanceof LlmGateway) {
            return $fallback; // llm.enabled off: binding resolve para null.
        }

        try {
            $output = trim($gateway->complete($this->prompt($message)));
        } catch (Throwable) {
            return $fallback;
        }

        return $output === '' ? $fallback : $output;
    }

    private function prompt(string $message): string
    {
        $facts = str_replace(
            '{commercial}',
            $this->numbers->commercialNumberE164(),
            (string) config('prospect_bot.ai_prompt', ''),
        );

        return $facts."\n\nMensagem do interessado: ".$message
            ."\n\nResponda em português, de forma breve, cordial e sem recomendar investimentos.";
    }
}
