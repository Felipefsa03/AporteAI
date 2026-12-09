<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\MarketData\EndpointResolver;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class MarketEndpointResolverTest extends TestCase
{
    public function testCvmUsesBrazilianMonthAtUtcBoundary(): void
    {
        $urls = (new EndpointResolver())->resolve('cvm_funds', [], new DateTimeImmutable('2027-01-01T01:00:00Z'));
        self::assertStringContainsString('202612.zip', $urls[0]);
        self::assertStringContainsString('202611.zip', $urls[1]);
    }

    public function testFocusHasBoundedWindowAndDeterministicOrdering(): void
    {
        $urls = (new EndpointResolver())->resolve('bcb_focus', ['endpoint' => 'https://example.test/feed?$top=50'], new DateTimeImmutable('2026-12-08T12:00:00-03:00'));
        parse_str(parse_url($urls[0], PHP_URL_QUERY), $query);
        self::assertSame("Data ge '2026-12-01' and Data le '2026-12-08'", $query['$filter']);
        self::assertSame('Data desc,Reuniao asc,baseCalculo asc', $query['$orderby']);
        self::assertStringNotContainsString('+', $urls[0]);
    }
}
