<?php

declare(strict_types=1);

namespace App\Domain\WhatsApp;

/**
 * Conversa com o público (prospecto) que inicia contato no WhatsApp.
 * Isolado do ConversationOrchestrator consultivo: NUNCA recomenda, projeta ou
 * opina sobre investimento (CVM / gate C03). Lógica pura, sem efeitos colaterais
 * nem LLM na Fase 1 — classifica a intenção e devolve a resposta do catálogo
 * aprovado em config/prospect_bot.php.
 *
 * Ver docs/product/prospectos-conversa-bot.md.
 */
final class ProspectConversationHandler
{
    public function __construct(private readonly NumberRegistry $numbers)
    {
    }

    /** Intenção reconhecida a partir do texto livre, por palavra-chave. */
    public function classify(string $body): string
    {
        $normalized = $this->normalize($body);

        if ($normalized === '') {
            return 'greeting';
        }

        /** @var array<string, array<int, string>> $intents */
        $intents = (array) config('prospect_bot.intents', []);

        foreach ($intents as $intent => $keywords) {
            foreach ((array) $keywords as $keyword) {
                if (str_contains($normalized, $this->normalize((string) $keyword))) {
                    return (string) $intent;
                }
            }
        }

        return 'fallback';
    }

    /** Resposta do catálogo aprovado para a intenção; '' significa não responder. */
    public function reply(string $intent): string
    {
        /** @var array<string, string> $replies */
        $replies = (array) config('prospect_bot.replies', []);
        $text = (string) ($replies[$intent] ?? $replies['fallback'] ?? '');

        return str_replace('{commercial}', $this->numbers->commercialNumberE164(), $text);
    }

    /**
     * Transição de funil que o bot pode aplicar sozinho.
     * draft -> qualified (sinal de interesse), qualquer -> opt-out. Nada além disso:
     * de qualified em diante é decisão do proprietário no painel (RB-022).
     *
     * @return 'optout'|'qualify'|'none'
     */
    public function funnelAction(string $intent, string $currentStatus): string
    {
        if ($intent === 'opt_out') {
            return 'optout';
        }

        $interested = in_array($intent, ['pricing', 'subscribe', 'human'], true);

        if ($interested && $currentStatus === 'draft') {
            return 'qualify';
        }

        return 'none';
    }

    private function normalize(string $body): string
    {
        return mb_strtoupper(trim($body));
    }
}
