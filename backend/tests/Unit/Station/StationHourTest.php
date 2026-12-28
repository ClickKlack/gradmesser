<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Station;

use Gradmesser\Station\StationHour;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class StationHourTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function moments(): iterable
    {
        yield 'Winter' => ['2026-12-20', '17:00', '2026-12-20T16:00:00Z'];
        yield 'Sommer' => ['2026-07-20', '17:00', '2026-07-20T15:00:00Z'];
        yield 'knapp vor der halben Stunde' => ['2026-12-20', '17:29', '2026-12-20T16:00:00Z'];
        yield 'halbe Stunde rundet auf' => ['2026-12-20', '17:30', '2026-12-20T17:00:00Z'];
        yield 'Tag der Umstellung auf Sommerzeit' => ['2026-03-29', '17:00', '2026-03-29T15:00:00Z'];
        yield 'Tag der Umstellung auf Winterzeit' => ['2026-10-25', '17:00', '2026-10-25T16:00:00Z'];
        yield 'Jahreswechsel kurz nach Mitternacht' => ['2027-01-01', '00:40', '2027-01-01T00:00:00Z'];
        yield 'Silvester kurz vor Mitternacht' => ['2026-12-31', '23:50', '2026-12-31T23:00:00Z'];
        yield '29. Februar' => ['2024-02-29', '16:59', '2024-02-29T16:00:00Z'];
    }

    #[DataProvider('moments')]
    public function testNearestFullHourInUtc(string $readOn, string $time, string $expected): void
    {
        self::assertSame($expected, StationHour::format(StationHour::nearest($readOn, $time)));
    }
}
