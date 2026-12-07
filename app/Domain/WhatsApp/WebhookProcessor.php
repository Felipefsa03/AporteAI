<?php

declare(strict_types=1);

namespace App\Domain\WhatsApp;

use App\Domain\ClientCRM\ProspectRegistry;
use App\Domain\Conversation\ConversationOrchestrator;
use App\Models\ActivationRequest;
use App\Models\AuditEvent;
use App\Models\Investor;
use App\Models\WhatsAppConversation;
use App\Models\WhatsAppMessage;
use DateTimeImmutable;
use Illuminate\Support\Str;

/** RB-024/RB-027: entrada autenticada, deduplicada e sem segredos no log. */
final class WebhookProcessor
{
    public function __construct(
        private readonly WebhookDeduplicator $deduplicator,
        private readonly OptInPolicy $optIn,
        private readonly NumberRegistry $numbers,
        private readonly WebhookEventParser $parser,
        private readonly ConversationOrchestrator $orchestrator,
        private readonly WhatsAppOutboundService $outbound,
        private readonly HumanHandoff $handoff,
        private readonly ProspectRegistry $prospects,
        private readonly ProspectConversationHandler $prospectBot,
        private readonly ProspectAiResponder $prospectAi,
    ) {
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{external_id: string, phone: string, body: string, phone_number_id: string}|null
     */
    public function extract(array $payload): ?array
    {
        $events = $this->parser->parse($payload, now()->toDateTimeImmutable());
        $event = $events[0] ?? null;
        if ($event === null || ($event['kind'] ?? '') !== 'message') {
            return null;
        }

        return [
            'external_id' => (string) ($event['external_id'] ?? ''),
            'phone' => (string) ($event['from_number_e164'] ?? ''),
            'body' => (string) ($event['body'] ?? ''),
            'phone_number_id' => (string) ($event['phone_number_id'] ?? ''),
        ];
    }

    /** Compatibilidade com chamadas diretas; o controller usa claim()+ingest(). */
    public function process(string $externalId, array $payload, DateTimeImmutable $receivedAt): string
    {
        $events = $this->parser->parse($payload, $receivedAt);
        $event = null;

        foreach ($events as $candidate) {
            if (($candidate['external_id'] ?? '') === $externalId) {
                $event = $candidate;
                break;
            }
        }

        if ($event === null) {
            $event = $events[0] ?? null;
        }

        if ($event === null) {
            return 'ignored';
        }

        $inboxEventId = $this->deduplicator->claim($event, $receivedAt);
        if ($inboxEventId === null) {
            return 'duplicate';
        }

        $event['inbox_event_id'] = $inboxEventId;
        $result = $this->ingest($event, $receivedAt, false);

        return (string) ($result['status'] ?? 'ignored');
    }

    /**
     * @param array<string, mixed> $event
     * @return array{status: string, reply?: array<string, mixed>}
     */
    public function ingest(array $event, DateTimeImmutable $receivedAt, bool $queueReply = true): array
    {
        if (($event['kind'] ?? '') !== 'message') {
            return ['status' => 'ignored'];
        }

        $expected = $this->numbers->botPhoneNumberId();
        if (($event['phone_number_id'] ?? '') !== $expected) {
            return ['status' => 'ignored'];
        }

        $externalId = (string) ($event['external_id'] ?? '');
        if ($externalId === '') {
            return ['status' => 'ignored'];
        }

        $from = (string) ($event['from_number_e164'] ?? '');
        $body = (string) ($event['body'] ?? '');
        $investor = $from === '' ? null : $this->investorForPhone($from);

        // Ponte de prospecto: desconhecido que iniciou conversa. Caminho isolado,
        // não consultivo e atrás de flag; o fluxo de investidor abaixo é inalterado.
        if ($investor === null && $from !== '' && (bool) config('prospect_bot.enabled', false)) {
            return $this->ingestProspect($event, $expected, $from, $body, $receivedAt, $queueReply);
        }

        $conversation = WhatsAppConversation::query()->firstOrCreate(
            [
                'bot_phone_number_id' => $expected,
                'investor_id' => $investor?->id,
            ],
            [
                'id' => (string) Str::uuid(),
                'state' => 'active',
                'last_message_at' => $receivedAt,
                'last_inbound_at' => $receivedAt,
            ],
        );

        $occurredAt = $event['occurred_at'] instanceof DateTimeImmutable ? $event['occurred_at'] : $receivedAt;
        $inserted = WhatsAppMessage::query()->insertOrIgnore([
            'id' => (string) Str::uuid(),
            'conversation_id' => $conversation->id,
            'external_id' => $externalId,
            'direction' => 'inbound',
            'type' => $this->messageType($event),
            'encrypted_content' => 'sha256:'.hash('sha256', $body),
            'occurred_at' => $occurredAt,
            'created_at' => $receivedAt,
            'updated_at' => $receivedAt,
        ]);

        if (! $inserted) {
            return ['status' => 'duplicate'];
        }

        $conversation->forceFill([
            'state' => 'active',
            'last_message_at' => $receivedAt,
            'last_inbound_at' => $receivedAt,
        ])->save();

        $this->markFirstReply($investor?->id, $receivedAt);

        $keyword = strtoupper(trim($body));
        $optOut = config('whatsapp.keywords.opt_out', []);
        $handoffKeywords = config('whatsapp.keywords.human_handoff', []);

        if ($investor !== null && is_array($optOut) && in_array($keyword, $optOut, true)) {
            $this->optIn->revokeActive($investor, $receivedAt);

            return ['status' => 'opt_out'];
        }

        if (is_array($handoffKeywords) && in_array($keyword, $handoffKeywords, true)) {
            $this->auditHandoff($investor, $event, $receivedAt);
            if ($queueReply && $investor !== null) {
                $instructions = $this->handoff->instructions();
                $this->outbound->queueText(
                    $investor,
                    'Encaminhando para atendimento humano. Fale pelo '.$instructions['number_e164'].'.',
                    $receivedAt,
                    $conversation,
                    $event['inbox_event_id'] ?? null,
                );
            }

            return ['status' => 'human_handoff'];
        }

        if (! $queueReply || $investor === null) {
            return ['status' => 'stored'];
        }

        $reply = $this->orchestrator->handle($investor, $body, $receivedAt, [
            'external_id' => $externalId,
            'inbox_event_id' => $event['inbox_event_id'] ?? null,
            'occurred_at' => $occurredAt,
            'body' => $body,
        ]);
        $text = isset($reply['reply']) && is_string($reply['reply']) ? $reply['reply'] : '';

        if ($text !== '') {
            $this->outbound->queueText(
                $investor,
                $text,
                $receivedAt,
                $conversation,
                $event['inbox_event_id'] ?? null,
            );
        }

        return ['status' => 'stored', 'reply' => $reply];
    }

    /**
     * Conversa com o público (prospecto). Não usa o orquestrador consultivo nem o
     * BillingGate: só catálogo informativo aprovado, sem recomendação (gate C03).
     * A resposta é enfileirada pela saída dedicada a prospecto, válida apenas dentro
     * da janela de 24h aberta pelo inbound dele.
     *
     * @param array<string, mixed> $event
     * @return array{status: string, reply?: array<string, mixed>}
     */
    private function ingestProspect(
        array $event,
        string $botPhoneNumberId,
        string $from,
        string $body,
        DateTimeImmutable $receivedAt,
        bool $queueReply,
    ): array {
        // O bot só conversa com quem já tem número cadastrado e ativo. Desconhecido
        // (ou quem fez opt-out) não recebe resposta nem é persistido — volta ao legado.
        $prospect = $this->prospects->findByPhone($from);
        if ($prospect === null || $prospect->opted_out_at !== null) {
            return ['status' => 'stored'];
        }

        $this->prospects->touch($prospect, $receivedAt);

        $conversation = WhatsAppConversation::query()->firstOrCreate(
            [
                'bot_phone_number_id' => $botPhoneNumberId,
                'prospect_id' => $prospect->id,
            ],
            [
                'id' => (string) Str::uuid(),
                'state' => 'active',
                'last_message_at' => $receivedAt,
                'last_inbound_at' => $receivedAt,
            ],
        );

        $externalId = (string) ($event['external_id'] ?? '');
        $occurredAt = $event['occurred_at'] instanceof DateTimeImmutable ? $event['occurred_at'] : $receivedAt;
        $inserted = WhatsAppMessage::query()->insertOrIgnore([
            'id' => (string) Str::uuid(),
            'conversation_id' => $conversation->id,
            'external_id' => $externalId,
            'direction' => 'inbound',
            'type' => $this->messageType($event),
            'encrypted_content' => 'sha256:'.hash('sha256', $body),
            'occurred_at' => $occurredAt,
            'created_at' => $receivedAt,
            'updated_at' => $receivedAt,
        ]);

        if (! $inserted) {
            return ['status' => 'duplicate'];
        }

        $conversation->forceFill([
            'state' => 'active',
            'last_message_at' => $receivedAt,
            'last_inbound_at' => $receivedAt,
        ])->save();

        $intent = $this->prospectBot->classify($body);

        if ($intent === 'opt_out') {
            $this->prospects->optOut($prospect, $receivedAt);

            return ['status' => 'opt_out'];
        }

        if ($this->prospectBot->funnelAction($intent, (string) $prospect->funnel_status) === 'qualify') {
            $this->prospects->qualify($prospect, $receivedAt);
        }

        // Handoff (subscribe/human) é determinístico: encaminha ao número comercial.
        // Demais intenções podem ser respondidas pelo LLM institucional, com o
        // roteiro como fallback seguro.
        $scripted = $this->prospectBot->reply($intent);
        $text = in_array($intent, ['subscribe', 'human'], true)
            ? $scripted
            : $this->prospectAi->reply($body, $scripted);
        $sent = false;

        if ($queueReply && $text !== '') {
            $this->outbound->queueProspectText(
                $prospect,
                $text,
                $receivedAt,
                $conversation,
                $event['inbox_event_id'] ?? null,
            );
            $sent = true;
        }

        return [
            'status' => 'prospect',
            'reply' => [
                'reply' => $text,
                'intent' => $intent,
                'sent' => $sent,
            ],
        ];
    }

    /** @param array<string, mixed> $event */
    private function auditHandoff(?Investor $investor, array $event, DateTimeImmutable $receivedAt): void
    {
        $inboxId = (string) ($event['inbox_event_id'] ?? '');
        if ($investor === null || $inboxId === '') {
            return;
        }

        if (AuditEvent::query()
            ->where('action', 'journey.command')
            ->where('metadata->inbox_event_id', $inboxId)
            ->exists()) {
            return;
        }

        AuditEvent::query()->create([
            'id' => (string) Str::uuid(),
            'actor_type' => 'investor',
            'actor_id' => (string) $investor->id,
            'action' => 'journey.command',
            'subject_type' => 'investor',
            'subject_id' => (string) $investor->id,
            'trace_id' => (string) Str::uuid(),
            'metadata' => [
                'inbox_event_id' => $inboxId,
                'external_id' => (string) ($event['external_id'] ?? ''),
                'command' => 'handoff',
                'action' => 'human_handoff',
            ],
            'occurred_at' => $receivedAt,
        ]);
    }

    public function investorForPhone(string $phone): ?Investor
    {
        if ($phone === '') {
            return null;
        }

        return Investor::query()
            ->where('phone_e164', $this->normalizePhone($phone))
            ->first();
    }

    /** @param array<string, mixed> $event */
    private function messageType(array $event): string
    {
        $type = (string) ($event['message_type'] ?? 'text');

        return $type === '' ? 'text' : $type;
    }

    private function normalizePhone(string $phone): string
    {
        return str_starts_with($phone, '+') ? $phone : '+'.$phone;
    }

    private function markFirstReply(?string $investorId, DateTimeImmutable $receivedAt): void
    {
        if ($investorId === null) {
            return;
        }

        ActivationRequest::query()
            ->where('investor_id', $investorId)
            ->whereNull('first_reply_at')
            ->update(['first_reply_at' => $receivedAt]);
    }
}
