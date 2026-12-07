<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\ClientCRM\ProspectRegistry;
use App\Domain\Conversation\LlmGateway;
use App\Domain\WhatsApp\WebhookDeduplicator;
use App\Domain\WhatsApp\WebhookEventParser;
use App\Domain\WhatsApp\WebhookProcessor;
use App\Models\AuditEvent;
use App\Models\Prospect;
use App\Models\WhatsAppOutboxMessage;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

final class ProspectConversationTest extends TestCase
{
    use RefreshDatabase;

    private int $clock;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('whatsapp.cloud_api.mock', true);
        config()->set('prospect_bot.enabled', true);
        config()->set('prospect_bot.llm_enabled', false);
        $this->clock = (new DateTimeImmutable('2026-12-06T12:00:00+00:00'))->getTimestamp();
    }

    public function testUnregisteredSenderIsIgnoredEvenWhenFlagOn(): void
    {
        // Ninguém cadastrado: número desconhecido não vira prospecto nem recebe resposta.
        $result = $this->send('+5599000000001', 'quanto custa?');

        self::assertSame('stored', $result['status']);
        self::assertSame(0, Prospect::query()->count());
    }

    public function testFlagOffIgnoresEvenRegisteredProspect(): void
    {
        config()->set('prospect_bot.enabled', false);
        $prospect = $this->register('+5599000000006');

        $result = $this->send('+5599000000006', 'quanto custa?');

        self::assertSame('stored', $result['status']);
        self::assertSame(0, WhatsAppOutboxMessage::query()->where('prospect_id', $prospect->id)->count());
    }

    public function testRegisteredProspectGetsReplyAndIsQualified(): void
    {
        $prospect = $this->register('+5599000000002');

        $result = $this->send('+5599000000002', 'quanto custa?');

        self::assertSame('prospect', $result['status']);
        self::assertSame('pricing', $result['intent']);
        self::assertNotSame('', $result['reply']);
        self::assertTrue($result['sent']);

        self::assertSame('qualified', $prospect->fresh()->funnel_status);
        self::assertTrue(AuditEvent::query()->where('action', 'prospect.qualified')->exists());

        $outbox = WhatsAppOutboxMessage::query()
            ->where('prospect_id', $prospect->id)
            ->where('type', 'text')
            ->firstOrFail();
        self::assertSame('+5599000000002', $outbox->to_number_e164);
        self::assertNull($outbox->investor_id);
        self::assertSame('queued', $outbox->status);
    }

    public function testGreetingKeepsProspectInDraft(): void
    {
        $this->register('+5599000000003');

        $result = $this->send('+5599000000003', 'oi');

        self::assertSame('prospect', $result['status']);
        self::assertSame('greeting', $result['intent']);
        self::assertSame('draft', Prospect::query()->where('phone_e164', '+5599000000003')->firstOrFail()->funnel_status);
    }

    public function testOptOutArchivesProspectAndSilencesFollowUps(): void
    {
        $this->register('+5599000000004');

        $result = $this->send('+5599000000004', 'SAIR');
        self::assertSame('opt_out', $result['status']);

        $prospect = Prospect::query()->where('phone_e164', '+5599000000004')->firstOrFail();
        self::assertNotNull($prospect->opted_out_at);
        self::assertSame('archived', $prospect->funnel_status);

        // Após opt-out, mensagens seguintes são silenciadas.
        $after = $this->send('+5599000000004', 'quanto custa?');
        self::assertSame('stored', $after['status']);
    }

    public function testDuplicateExternalIdIsNotReprocessed(): void
    {
        $this->register('+5599000000005');
        $externalId = 'dup-'.Str::uuid();

        $first = $this->send('+5599000000005', 'oi', $externalId);
        $second = $this->send('+5599000000005', 'oi', $externalId);

        self::assertSame('prospect', $first['status']);
        self::assertSame('duplicate', $second['status']);
    }

    public function testLlmReplyIsUsedWhenGatewayAvailable(): void
    {
        config()->set('prospect_bot.llm_enabled', true);
        $canned = 'O AporteAI acompanha suas finanças com IA e revisão humana. Posso explicar os planos!';
        $this->app->instance(LlmGateway::class, new class($canned) implements LlmGateway {
            public function __construct(private readonly string $text)
            {
            }

            public function complete(string $prompt): string
            {
                return $this->text;
            }
        });

        $this->register('+5599000000007');
        $result = $this->send('+5599000000007', 'o que é isso?');

        self::assertSame('prospect', $result['status']);
        self::assertSame($canned, $result['reply']);
    }

    public function testFallsBackToScriptWhenLlmUnavailable(): void
    {
        // llm_enabled on, mas provedor global desligado -> binding resolve null -> roteiro.
        config()->set('prospect_bot.llm_enabled', true);
        config()->set('llm.enabled', false);

        $this->register('+5599000000008');
        $result = $this->send('+5599000000008', 'o que é isso?');

        self::assertSame('prospect', $result['status']);
        self::assertSame((string) config('prospect_bot.replies.what_is'), $result['reply']);
    }

    private function register(string $phoneE164): Prospect
    {
        return app(ProspectRegistry::class)->register(
            $phoneE164,
            null,
            (new DateTimeImmutable('@'.$this->clock))->setTimezone(new \DateTimeZone('UTC')),
        );
    }

    /** @return array<string, mixed> */
    private function send(string $phoneE164, string $body, ?string $externalId = null): array
    {
        $receivedAt = (new DateTimeImmutable('@'.$this->clock))->setTimezone(new \DateTimeZone('UTC'));
        $this->clock += 60;
        $id = $externalId ?? 'pros-'.Str::uuid();

        $payload = [
            'entry' => [[
                'changes' => [[
                    'value' => [
                        'metadata' => ['phone_number_id' => (string) config('whatsapp.bot.phone_number_id')],
                        'messages' => [[
                            'id' => $id,
                            'from' => ltrim($phoneE164, '+'),
                            'timestamp' => (string) $receivedAt->getTimestamp(),
                            'type' => 'text',
                            'text' => ['body' => $body],
                        ]],
                    ],
                ]],
            ]],
        ];

        $event = app(WebhookEventParser::class)->parse($payload, $receivedAt)[0];
        $inboxEventId = app(WebhookDeduplicator::class)->claim($event, $receivedAt);
        if ($inboxEventId === null) {
            return ['status' => 'duplicate'];
        }
        $event['inbox_event_id'] = $inboxEventId;

        $result = app(WebhookProcessor::class)->ingest($event, $receivedAt, true);
        $reply = $result['reply'] ?? null;

        return is_array($reply) ? array_replace($result, $reply) : $result;
    }
}
