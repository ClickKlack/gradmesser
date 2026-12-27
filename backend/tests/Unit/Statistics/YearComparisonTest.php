<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Statistics;

use Gradmesser\Statistics\Completeness;
use Gradmesser\Statistics\ReadingSeries;
use Gradmesser\Statistics\ReferencePeriod;
use Gradmesser\Statistics\YearComparison;
use PHPUnit\Framework\TestCase;

/**
 * Erfundene Werte, 2001 gegen 2000, heute ist der 14.03.2001. Referenz ist das
 * Jahr 2000, Jahre sind ab zwei Werten belastbar, Monate wie immer ab drei.
 */
final class YearComparisonTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private static function build(): array
    {
        $r = static fn (string $date, int $slot, int $value)
            => RecordsTest::reading($date, $slot, $value, $value, $value);

        return YearComparison::build([2001, 2000], new ReadingSeries([
            $r('2000-01-05', 1, 10),
            $r('2000-01-10', 2, 20),
            $r('2000-01-15', 3, 30),
            $r('2001-01-05', 1, 50),
            $r('2001-01-10', 2, 40),
            $r('2001-01-15', 3, 60),
            $r('2001-03-05', 1, -10),
        ]), new ReferencePeriod(2000, 2000), new Completeness(2), '2001-03-14');
    }

    public function testMonthMeansInChosenOrderWithDifferenceToTheFirst(): void
    {
        $result = self::build();
        $january = $result['current']['months'][0];

        self::assertSame([2001, 2000], $result['years']);
        self::assertSame(['start_year' => 2000, 'end_year' => 2000], $result['reference_period']);
        self::assertSame(1, $january['month']);
        self::assertSame(20.0, $january['reference_mean_tenths']);
        self::assertSame(
            [
                ['year' => 2001, 'mean_tenths' => 50.0, 'n' => 3, 'reliable' => true, 'running' => false,
                    'difference_tenths' => null],
                ['year' => 2000, 'mean_tenths' => 20.0, 'n' => 3, 'reliable' => true, 'running' => false,
                    'difference_tenths' => -30.0],
            ],
            $january['years'],
        );
    }

    public function testRunningAndIncompleteMonthsAndGaps(): void
    {
        $months = self::build()['min']['months'];
        [$march2001, $march2000] = $months[2]['years'];

        self::assertSame(-10.0, $march2001['mean_tenths']);
        self::assertFalse($march2001['reliable']);
        self::assertTrue($march2001['running']);
        self::assertNull($march2000['mean_tenths']);
        self::assertNull($march2000['difference_tenths']);
        self::assertTrue($months[11]['years'][0]['running']);
        self::assertSame(0, $months[11]['years'][0]['n']);
        self::assertNull($months[11]['reference_mean_tenths']);
    }

    public function testBaseWithoutValueGivesNoDifference(): void
    {
        $december = self::build()['max']['months'][11]['years'];

        self::assertNull($december[1]['difference_tenths']);
    }

    public function testYearRowOverAllValues(): void
    {
        [$first, $second] = self::build()['max']['year'];

        // 2001: 50, 40, 60, −10 → 35; 2000: 10, 20, 30 → 20.
        self::assertSame(35.0, $first['mean_tenths']);
        self::assertSame(4, $first['n']);
        self::assertTrue($first['reliable']);
        self::assertTrue($first['running']);
        self::assertSame(20.0, $second['mean_tenths']);
        self::assertFalse($second['running']);
        self::assertSame(-15.0, $second['difference_tenths']);
    }
}
