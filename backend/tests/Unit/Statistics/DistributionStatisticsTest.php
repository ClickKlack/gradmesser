<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Statistics;

use Gradmesser\Statistics\DistributionStatistics;
use Gradmesser\Statistics\ReadingSeries;
use PHPUnit\Framework\TestCase;

/**
 * Erfundene Werte über mehrere Jahre.
 */
final class DistributionStatisticsTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private static function build(): array
    {
        $r = static fn (string $date, int $slot, ?int $value)
            => RecordsTest::reading($date, $slot, $value, $value, null);

        return DistributionStatistics::build(new ReadingSeries([
            $r('1979-01-05', 1, -25),
            $r('1980-01-05', 1, -5),
            $r('1980-01-10', 2, 0),
            $r('1981-01-05', 1, 12),
            $r('1982-01-31', 6, 31),
            $r('1983-01-05', 1, null),
            $r('1980-07-05', 1, 250),
        ]));
    }

    public function testTwelveMonthsPerField(): void
    {
        $result = self::build();

        self::assertSame(10, $result['bin_tenths']);
        self::assertSame(range(1, 12), array_column($result['current']['months'], 'month'));
    }

    public function testBoxFiguresOverAllYears(): void
    {
        $january = self::build()['current']['months'][0];

        // Sortiert: −25, −5, 0, 12, 31; der fehlende Wert zählt nicht.
        self::assertSame(5, $january['n']);
        self::assertSame(-25, $january['min_tenths']);
        self::assertEquals(-5, $january['p25_tenths']);
        self::assertEquals(0, $january['median_tenths']);
        self::assertEquals(12, $january['p75_tenths']);
        self::assertSame(31, $january['max_tenths']);
    }

    public function testHistogramKeepsEmptyBinsBetween(): void
    {
        $histogram = self::build()['current']['months'][0]['histogram'];

        self::assertSame([
            ['from_tenths' => -30, 'count' => 1],
            ['from_tenths' => -20, 'count' => 0],
            ['from_tenths' => -10, 'count' => 1],
            ['from_tenths' => 0, 'count' => 1],
            ['from_tenths' => 10, 'count' => 1],
            ['from_tenths' => 20, 'count' => 0],
            ['from_tenths' => 30, 'count' => 1],
        ], $histogram);
    }

    public function testSingleValue(): void
    {
        $july = self::build()['current']['months'][6];

        self::assertSame(1, $july['n']);
        self::assertEquals(250, $july['p25_tenths']);
        self::assertSame([['from_tenths' => 250, 'count' => 1]], $july['histogram']);
    }

    public function testMonthWithoutValues(): void
    {
        $result = self::build();

        self::assertSame(
            [
                'month' => 2,
                'n' => 0,
                'min_tenths' => null,
                'p25_tenths' => null,
                'median_tenths' => null,
                'p75_tenths' => null,
                'max_tenths' => null,
                'histogram' => [],
            ],
            $result['current']['months'][1],
        );
        self::assertSame(0, $result['max']['months'][0]['n']);
    }
}
