<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\WhatsApp\NumberRegistry;
use App\Domain\WhatsApp\ProspectConversationHandler;
use Tests\TestCase;

final class ProspectConversationHandlerTest extends TestCase
{
    private function handler(): ProspectConversationHandler
    {
        return new ProspectConversationHandler(new NumberRegistry());
    }

    public function testClassifyRecognizesIntentsByKeyword(): void
    {
        $handler = $this->handler();

        self::assertSame('greeting', $handler->classify(''));
        self::assertSame('greeting', $handler->classify('   '));
        self::assertSame('pricing', $handler->classify('quanto custa?'));
        self::assertSame('subscribe', $handler->classify('quero assinar'));
        self::assertSame('human', $handler->classify('ATENDENTE'));
        self::assertSame('opt_out', $handler->classify('cancelar'));
        self::assertSame('fallback', $handler->classify('texto aleatorio qualquer'));
    }

    public function testBotOnlyQualifiesFromDraftOnInterest(): void
    {
        $handler = $this->handler();

        self::assertSame('qualify', $handler->funnelAction('pricing', 'draft'));
        self::assertSame('qualify', $handler->funnelAction('subscribe', 'draft'));
        self::assertSame('none', $handler->funnelAction('pricing', 'qualified'));
        self::assertSame('none', $handler->funnelAction('greeting', 'draft'));
        self::assertSame('optout', $handler->funnelAction('opt_out', 'qualified'));
    }

    public function testReplyNeverEmptyExceptOptOutAndSubstitutesCommercialNumber(): void
    {
        $handler = $this->handler();
        $commercial = (new NumberRegistry())->commercialNumberE164();

        self::assertSame('', $handler->reply('opt_out'));
        self::assertStringContainsString($commercial, $handler->reply('subscribe'));
        self::assertStringContainsString($commercial, $handler->reply('human'));
        self::assertNotSame('', $handler->reply('fallback'));
        self::assertNotSame('', $handler->reply('pricing'));
    }

    public function testRepliesContainNoRecommendationLanguage(): void
    {
        $handler = $this->handler();
        $forbidden = ['recomend', 'rendimento', 'rentabilidade', 'invista em', 'compre '];

        foreach (['greeting', 'what_is', 'pricing', 'subscribe', 'human', 'fallback'] as $intent) {
            $text = mb_strtolower($handler->reply($intent));
            foreach ($forbidden as $term) {
                self::assertStringNotContainsString($term, $text, "intent {$intent} contém linguagem vedada: {$term}");
            }
        }
    }
}
