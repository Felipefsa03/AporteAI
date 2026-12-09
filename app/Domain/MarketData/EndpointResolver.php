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

        if ($sourceKey === 'bcb_focus') {
            $endpoint = $source['endpoint'] ?? '';
            if (! is_string($endpoint) || $endpoint === '') {
                return [];
            }
            $parts = explode('?', $endpoint, 2);
            parse_str($parts[1] ?? '', $query);
            $local = $now->setTimezone(new DateTimeZone('America/Sao_Paulo'));
            $query['$filter'] = "Data ge '".$local->modify('-7 days')->format('Y-m-d')."' and Data le '".$local->format('Y-m-d')."'";
            $query['$orderby'] = 'Data desc,Reuniao asc,baseCalculo asc';
            $query['$top'] = 5000;
            $query['$format'] = 'json';
            return [$parts[0].'?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986)];
        }

        if ($sourceKey === 'cvm_funds') {
            return $this->cvmCandidates($now, $source['endpoint'] ?? 'https://dados.cvm.gov.br/dados/FI/DOC/INF_DIARIO/DADOS/inf_diario_fi_{YYYYMM}.zip');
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
    private function cvmCandidates(DateTimeImmutable $now, string $template): array
    {
        if ($template === '') {
            return [];
        }
        if (! str_contains($template, '{YYYYMM}')) {
            return [$template];
        }
        $local = $now->setTimezone(new DateTimeZone('America/Sao_Paulo'));
        $months = [];
        for ($i = 0; $i < 2; $i++) {
            $date = $i === 0 ? $local : $local->modify('first day of last month');
            $months[] = $date->format('Ym');
        }
        $months = array_values(array_unique($months));

        $urls = [];
        foreach ($months as $month) {
            $urls[] = str_replace('{YYYYMM}', $month, $template);
        }

        return $urls;
    }
}
