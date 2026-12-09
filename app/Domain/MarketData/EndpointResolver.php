<?php

declare(strict_types=1);

namespace App\Domain\MarketData;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Resolve endpoints dinamicos de fontes cuja URL depende da data de referencia.
 */
final class EndpointResolver
{
    /** @return list<string> */
    public function resolve(string $sourceKey, array $source, DateTimeImmutable $now): array
    {
        if ($sourceKey === 'bcb_selic') {
            return [$this->bcbSelicUrl($now)];
        }

        if ($sourceKey === 'cvm_funds') {
            return $this->cvmCandidates($now);
        }

        $endpoint = $source['endpoint'] ?? null;
        if (! is_string($endpoint) || $endpoint === '') {
            return [];
        }

        return [$endpoint];
    }

    private function bcbSelicUrl(DateTimeImmutable $now): string
    {
        $local = $now->setTimezone(new DateTimeZone('America/Sao_Paulo'));
        $end = $local->format('d/m/Y');
        $start = $local->modify('-10 days')->format('d/m/Y');

        return 'https://api.bcb.gov.br/dados/serie/bcdata.sgs.432/dados'
            .'?formato=json'
            .'&dataInicial='.urlencode($start)
            .'&dataFinal='.urlencode($end);
    }

    /** @return list<string> */
    private function cvmCandidates(DateTimeImmutable $now): array
    {
        $local = $now->setTimezone(new DateTimeZone('America/Sao_Paulo'));
        $months = [];
        for ($i = 0; $i < 2; $i++) {
            $date = $i === 0 ? $local : $local->modify('first day of last month');
            $months[] = $date->format('Ym');
        }
        $months = array_values(array_unique($months));

        $urls = [];
        foreach ($months as $month) {
            $urls[] = 'https://dados.cvm.gov.br/dados/FI/DOC/INF_DIARIO/DADOS/inf_diario_fi_'.$month.'.zip';
        }

        return $urls;
    }
}
