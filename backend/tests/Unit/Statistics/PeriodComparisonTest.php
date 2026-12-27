<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Statistics;

use Gradmesser\Statistics\PeriodComparison;
use Gradmesser\Statistics\ReadingSeries;
use Gradmesser\Statistics\ReferencePeriod;
use PHPUnit\Framework\TestCase;

/**
 * Erfundene Werte, Spanne A 1979 bis 1980 gegen Spanne B 1981.
 */
final class PeriodComparisonTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private static function build(): array
    {
        $r = static fn (string $date, int $slot, int $value)
            => RecordsTest::reading($date, $slot, $value, $value, $value);

        $first = new ReferencePeriod(1979, 1980);

        return PeriodComparison::build($first, new ReferencePeriod(1981, 1981), new ReadingSeries([
            $r('1979-01-05', 1, 10),
            $r('1980-01-05', 1, 30),
            $r('1981-01-05', 1, 50),
            $r('1981-01-10', 2, 70),
            $r('1981-07-05', 1, 200),
            $r('1982-01-05', 1, 999),
        ]));
    }

    public function testNamesBothSpans(): void
    {
        $result = self::build();

        self::assertSame(['start_year' => 1979, 'end_year' => 1980], $result['a']);
        self::assertSame(['start_year' => 1981, 'end_year' => 1981], $result['b']);
        self::assertCount(12, $result['current']['months']);
    }

    public function testMonthFiguresAndDifferenceBMinusA(): void
    {
        $january = self::build()['current']['months'][0];

        self::assertSame(1, $january['month']);
        self::assertSame(2, $january['a']['n']);
        self::assertSame(20.0, $january['a']['mean_tenths']);
        self::assertSame(20.0, $january['a']['median_tenths']);
        self::assertEqualsWithDelta(sqrt(200), $january['a']['standard_deviation_tenths'], 1e-9);
        self::assertSame(60.0, $january['b']['mean_tenths']);
        self::assertSame(40.0, $january['difference_mean_tenths']);
        self::assertSame(40.0, $january['difference_median_tenths']);
    }

    public function testMonthWithoutValuesInOneSpanHasNoDifference(): void
    {
        $july = self::build()['min']['months'][6];

        self::assertSame(0, $july['a']['n']);
        self::assertNull($july['a']['mean_tenths']);
        self::assertNull($july['a']['standard_deviation_tenths']);
        self::assertSame(200.0, $july['b']['mean_tenths']);
        self::assertNull($july['b']['standard_deviation_tenths']);
        self::assertNull($july['difference_mean_tenths']);
        self::assertNull($july['difference_median_tenths']);
    }

    public function testYearOverAllValuesOfTheSpan(): void
    {
        $year = self::build()['max']['year'];

        // B: 50, 70, 200; der Wert von 1982 liegt außerhalb beider Spannen.
        self::assertSame(3, $year['b']['n']);
        self::assertEqualsWithDelta(320 / 3, $year['b']['mean_tenths'], 1e-9);
        self::assertSame(70.0, $year['b']['median_tenths']);
        self::assertEqualsWithDelta(260 / 3, $year['difference_mean_tenths'], 1e-9);
        self::assertSame(50.0, $year['difference_median_tenths']);
    }
}
