<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Statistics;

use Gradmesser\Statistics\Completeness;
use Gradmesser\Statistics\MonthOverYears;
use Gradmesser\Statistics\ReadingSeries;
use Gradmesser\Statistics\ReferencePeriod;
use PHPUnit\Framework\TestCase;

/**
 * Erfundene Julis, Referenz 1979 bis 1981. Ein Monat zählt ab drei Werten.
 */
final class MonthOverYearsTest extends TestCase
{
    private static function series(): ReadingSeries
    {
        $r = static fn (string $date, int $slot, int $value)
            => RecordsTest::reading($date, $slot, $value, $value, $value);

        return new ReadingSeries([
            $r('1979-07-05', 1, 200),
            $r('1979-07-10', 2, 220),
            $r('1979-07-15', 3, 240),
            $r('1980-07-05', 1, 300),
            $r('1980-07-10', 2, 260),
            $r('1981-06-05', 1, 100),
            $r('1981-07-05', 1, 180),
            $r('1981-07-10', 2, 180),
            $r('1981-07-15', 3, 180),
            $r('1982-07-05', 1, 220),
            $r('1982-07-10', 2, 220),
            $r('1982-07-15', 3, 220),
            $r('2002-07-05', 1, 250),
            $r('2002-07-10', 2, 250),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function build(string $today = '2002-07-14'): array
    {
        return MonthOverYears::build(7, self::series(), new ReferencePeriod(1979, 1981), new Completeness(), $today);
    }

    public function testOneRowPerYearUpToTheRunningMonth(): void
    {
        $result = self::build();
        $years = $result['current']['years'];

        self::assertSame(7, $result['month']);
        self::assertSame(['start_year' => 1979, 'end_year' => 1981], $result['reference_period']);
        self::assertCount(24, $years);
        self::assertSame(1979, $years[0]['year']);
        self::assertSame(220.0, $years[0]['mean_tenths']);
        self::assertSame(3, $years[0]['n']);
        self::assertTrue($years[0]['reliable']);
        self::assertFalse($years[1]['reliable']);
        self::assertSame(280.0, $years[1]['mean_tenths']);
        self::assertSame(0, $years[5]['n']);
        self::assertNull($years[5]['mean_tenths']);
        self::assertTrue($years[23]['running']);
        self::assertFalse($years[22]['running']);
    }

    public function testMonthThatHasNotStartedIsLeftOut(): void
    {
        $years = self::build('2002-06-30')['current']['years'];

        self::assertCount(23, $years);
        self::assertSame(2001, $years[22]['year']);
    }

    public function testRankingSkipsIncompleteAndRunningMonthsAndSharesTies(): void
    {
        self::assertSame(
            [
                ['rank' => 1, 'year' => 1979, 'mean_tenths' => 220.0],
                ['rank' => 1, 'year' => 1982, 'mean_tenths' => 220.0],
                ['rank' => 3, 'year' => 1981, 'mean_tenths' => 180.0],
            ],
            self::build()['max']['ranking'],
        );
    }

    public function testSummaryOverAllValuesAndReference(): void
    {
        $result = self::build()['min'];

        // Alle 13 Juliwerte ohne den Juni: 660 + 560 + 540 + 660 + 500 = 2920.
        self::assertSame(13, $result['summary']['n']);
        self::assertEqualsWithDelta(2920 / 13, $result['summary']['mean_tenths'], 1e-9);
        self::assertSame(180, $result['summary']['min_tenths']);
        self::assertSame(300, $result['summary']['max_tenths']);
        // Referenz 1979 bis 1981: 660 + 560 + 540 = 1760 aus 8 Werten.
        self::assertSame(8, $result['reference']['n']);
        self::assertSame(220.0, $result['reference']['mean_tenths']);
    }

    public function testEmptySeries(): void
    {
        $result = MonthOverYears::build(
            2,
            new ReadingSeries([]),
            ReferencePeriod::default(),
            new Completeness(),
            '1979-02-01',
        );

        self::assertCount(1, $result['current']['years']);
        self::assertSame([], $result['current']['ranking']);
        self::assertNull($result['current']['summary']['mean_tenths']);
    }
}
