<?php

declare(strict_types=1);

namespace App\Domain\MarketData\Adapters;

use App\Domain\MarketData\MarketDataException;

/**
 * Tesouro Transparente (CKAN): CSV delimitado por ';' com colunas oficiais
 * "Tipo Titulo;Data Vencimento;Data Base;...;PU Venda Manha".
 * Data Base em dd/mm/yyyy e PU em decimal com virgula. Usa PU (preco), nao Taxa.
 */
final class TesouroCsvAdapter implements SourceAdapter
{
    private const REQUIRED_COLUMNS = ['Tipo Titulo', 'Data Vencimento', 'Data Base', 'PU Venda Manha'];

    public function __construct(
        private readonly string $timezone,
        private readonly PayloadLimits $limits,
    ) {
    }

    public function decode(string $payload): array
    {
        if (strlen($payload) > $this->limits->maxBytes) {
            throw new MarketDataException('CSV excede limite de bytes.');
        }
        $header = null;
        $latest = [];
        $scanned = 0;
        $reference = now()->toDateTimeImmutable();
        foreach (PayloadParsers::csvRows($payload) as $row) {
            if ($header === null) {
                $header = $row;
                foreach (self::REQUIRED_COLUMNS as $column) {
                    if (! in_array($column, $header, true)) {
                        throw new MarketDataException('CSV sem coluna oficial: '.$column);
                    }
                }
                continue;
            }
            if (++$scanned > 500_000) {
                throw new MarketDataException('CSV excede limite de linhas examinadas.');
            }
            if (count($row) !== count($header)) {
                throw new MarketDataException('CSV com colunas inconsistentes.');
            }
            $item = array_combine($header, $row);
            $key = $item['Tipo Titulo'].' '.$item['Data Vencimento'];
            try {
                $asOf = PayloadParsers::date($item['Data Base'], 'd/m/Y', $this->timezone);
                $price = PayloadParsers::decimal($item['PU Venda Manha']);
            } catch (MarketDataException) {
                continue;
            }
            $previous = $latest[$key] ?? null;
            if ($previous === null
                || ($previous->asOf > $reference && $asOf <= $reference)
                || (($previous->asOf > $reference) === ($asOf > $reference) && $asOf >= $previous->asOf)) {
                $latest[$key] = new NormalizedRecord($key, $asOf, $price);
            }
            if (count($latest) > $this->limits->maxRecords) {
                throw new MarketDataException('CSV excede numero maximo de registros.');
            }
        }
        if ($latest === []) {
            throw new MarketDataException('CSV sem registros.');
        }
        return array_values($latest);
    }
}
