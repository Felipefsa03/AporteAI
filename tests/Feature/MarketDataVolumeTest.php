<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\MarketData\Adapters\TesouroCsvAdapter;
use App\Domain\MarketData\Adapters\PayloadLimits;
use App\Domain\MarketData\MarketDataException;
use Tests\TestCase;

final class MarketDataVolumeTest extends TestCase
{
    public function testHistoricalVolumeIsReducedWithoutHidingCurrentPriceBehindFutureRow(): void
    {
        $this->travelTo(new \DateTimeImmutable('2026-12-08T12:00:00-03:00'));
        $csv = "Tipo Titulo;Data Vencimento;Data Base;PU Venda Manha\n";
        $csv .= str_repeat("Tesouro Selic;01/03/2031;01/01/2020;100,00\n", 180000);
        $csv .= "Tesouro Selic;01/03/2031;08/12/2026;101,00\n";
        $csv .= "Tesouro Selic;01/03/2031;09/12/2026;102,00\n";
        $adapter = new TesouroCsvAdapter('America/Sao_Paulo', new PayloadLimits(20000000, 33000000, 4, 2, 100));
        $records = $adapter->decode($csv);
        self::assertCount(1, $records);
        self::assertSame('101', $records[0]->price);
        self::assertSame('2026-12-08', $records[0]->asOf->format('Y-m-d'));
    }

    public function testScanLimitCannotBeBypassedByRepeatedInstrument(): void
    {
        $csv = "Tipo Titulo;Data Vencimento;Data Base;PU Venda Manha\n";
        $csv .= str_repeat("A;01/03/2031;01/01/2020;1\n", 500001);
        $adapter = new TesouroCsvAdapter('America/Sao_Paulo', new PayloadLimits(20000000, 33000000, 4, 2, 100));
        $this->expectException(MarketDataException::class);
        $adapter->decode($csv);
    }
}
