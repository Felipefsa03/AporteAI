<?php

declare(strict_types=1);

namespace App\Domain\ClientCRM;

use App\Models\AuditEvent;
use App\Models\Prospect;
use DateTimeImmutable;
use Illuminate\Support\Str;

/**
 * Trilha do prospecto: lead que iniciou contato pelo WhatsApp. Toda mutação gera
 * audit_events, como no cadastro de investidor. O bot só move draft -> qualified;
 * de qualified em diante é decisão do proprietário (RB-022).
 *
 * Ver docs/product/prospectos-conversa-bot.md.
 */
final class ProspectRegistry
{
    /**
     * Cadastro explícito do prospecto pelo proprietário. O bot NÃO cria prospecto
     * sozinho: só conversa com quem já tem número cadastrado. Idempotente por telefone.
     */
    public function register(string $phone, ?string $displayName, DateTimeImmutable $now): Prospect
    {
        $normalized = $this->normalizePhone($phone);

        $existing = Prospect::query()->where('phone_e164', $normalized)->first();
        if ($existing !== null) {
            return $existing;
        }

        $prospect = Prospect::query()->create([
            'id' => (string) Str::uuid(),
            'phone_e164' => $normalized,
            'display_name' => $displayName,
            'funnel_status' => 'draft',
            'source' => 'owner_registered',
            'first_contact_at' => $now,
            'last_contact_at' => $now,
        ]);

        $this->audit('prospect.created', $prospect->id, []);

        return $prospect;
    }

    /** Localiza um prospecto já cadastrado pelo telefone. Não cria nada. */
    public function findByPhone(string $phone): ?Prospect
    {
        return Prospect::query()
            ->where('phone_e164', $this->normalizePhone($phone))
            ->first();
    }

    /** Registra o contato mais recente sem alterar o funil. */
    public function touch(Prospect $prospect, DateTimeImmutable $now): void
    {
        $prospect->forceFill(['last_contact_at' => $now])->save();
    }

    public function qualify(Prospect $prospect, DateTimeImmutable $now): void
    {
        if ($prospect->funnel_status !== 'draft') {
            return;
        }

        $prospect->forceFill([
            'funnel_status' => 'qualified',
            'last_contact_at' => $now,
        ])->save();

        $this->audit('prospect.qualified', $prospect->id, [
            'funnel_status_from' => 'draft',
            'funnel_status_to' => 'qualified',
        ]);
    }

    public function optOut(Prospect $prospect, DateTimeImmutable $now): void
    {
        if ($prospect->opted_out_at !== null) {
            return;
        }

        $prospect->forceFill([
            'opted_out_at' => $now,
            'funnel_status' => 'archived',
            'last_contact_at' => $now,
        ])->save();

        $this->audit('prospect.opted_out', $prospect->id, []);
    }

    public function isOptedOut(string $phone): bool
    {
        return Prospect::query()
            ->where('phone_e164', $this->normalizePhone($phone))
            ->whereNotNull('opted_out_at')
            ->exists();
    }

    /** @param array<string, mixed> $metadata */
    private function audit(string $action, string $prospectId, array $metadata): void
    {
        AuditEvent::query()->create([
            'id' => (string) Str::uuid(),
            'actor_type' => 'prospect',
            'actor_id' => $prospectId,
            'action' => $action,
            'subject_type' => 'prospect',
            'subject_id' => $prospectId,
            'trace_id' => (string) Str::uuid(),
            'metadata' => $metadata === [] ? null : $metadata,
            'occurred_at' => now(),
        ]);
    }

    private function normalizePhone(string $phone): string
    {
        $trimmed = trim($phone);

        return str_starts_with($trimmed, '+') ? $trimmed : '+'.$trimmed;
    }
}
