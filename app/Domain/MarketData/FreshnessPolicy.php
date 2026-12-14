<?php

declare(strict_types=1);

namespace App\Domain\MarketData;

use DateTimeImmutable;

/** A5: dado vencido ou futuro nunca e considerado valido para recomendacao. */
final class FreshnessPolicy
{
    public function status(DateTimeImmutable $asOf, int $maxAgeSeconds, DateTimeImmutable $now): string
    {
        if ($asOf > $now) {
            return 'stale';
        }

        $businessDays = $this->businessDaysBetween($asOf, $now);

        if ($businessDays === 0) {
            $age = $now->getTimestamp() - $asOf->getTimestamp();

            return $age > $maxAgeSeconds ? 'stale' : 'valid';
        }

        $maxBusinessDays = max(1, (int) ceil($maxAgeSeconds / 86400));

        return $businessDays > $maxBusinessDays ? 'stale' : 'valid';
    }

    private function businessDaysBetween(DateTimeImmutable $from, DateTimeImmutable $to): int
    {
        $from = $from->setTimezone(new \DateTimeZone('UTC'));
        $to = $to->setTimezone(new \DateTimeZone('UTC'));

        if ($from >= $to) {
            return 0;
        }

        $days = 0;
        $cursor = $from->modify('+1 day')->setTime(0, 0, 0);
        $end = $to->setTime(0, 0, 0);

        while ($cursor <= $end) {
            if ((int) $cursor->format('N') <= 5) {
                $days++;
            }
            $cursor = $cursor->modify('+1 day');
        }

        return $days;
    }

    /** Dados com data futura sao rejeitados na ingestao, nao apenas marcados como vencidos. */
    public function isFuture(DateTimeImmutable $asOf, DateTimeImmutable $now): bool
    {
        return $asOf > $now;
    }
}
