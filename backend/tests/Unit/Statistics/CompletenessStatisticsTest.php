<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Statistics;

use Gradmesser\Statistics\Completeness;
use Gradmesser\Statistics\CompletenessStatistics;
use Gradmesser\Statistics\ReadingSeries;
use PHPUnit\Framework\TestCase;

/**
 * Erfundene Werte, heute ist der 29.02.1980 (Schaltjahr), belastbar ab zwei Werten.
 */
final class CompletenessStatisticsTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private static function build(): array
    {
        $r = RecordsTest::reading(...);

        return CompletenessStatistics::build(new ReadingSeries([
            $r('1979-01-05', 1, 10, 0, 20),
            $r('1979-12-31', 6, null, -10, null),
            $r('1980-01-05', 1, 0, null, null),
            $r('1980-02-29', 6, -5, -50, 0),
        ]), new Completeness(2), '1980-02-29');
    }

    public function testNewestYearFirstWithThreshold(): void
    {
        $result = self::build();

        self::assertSame(2, $result['year_threshold']);
        self::assertSame(1980, $result['running_year']);
        self::assertSame([1980, 1979], array_column($result['years'], 'year'));
    }

    public function testRunningYearExpectsReadingDatesUpToTodayIncludingLeapDay(): void
    {
        $year = self::build()['years'][0];

        self::assertTrue($year['running']);
        self::assertSame(12, $year['expected']);
        self::assertSame(2, $year['readings']);
        self::assertSame(['n' => 2, 'reliable' => true], $year['current']);
        self::assertSame(['n' => 1, 'reliable' => false], $year['min']);
        self::assertSame(['n' => 1, 'reliable' => false], $year['max']);
        self::assertSame(
            ['1980-01-10', '1980-01-15', '1980-01-20', '1980-01-25', '1980-01-31',
                '1980-02-05', '1980-02-10', '1980-02-15', '1980-02-20', '1980-02-25'],
            $year['missing'],
        );
    }

    public function testPastYearExpectsAllSeventyTwo(): void
    {
        $year = self::build()['years'][1];

        self::assertFalse($year['running']);
        self::assertSame(72, $year['expected']);
        self::assertSame(2, $year['readings']);
        self::assertSame(['n' => 2, 'reliable' => true], $year['min']);
        self::assertCount(70, $year['missing']);
        self::assertSame('1979-01-10', $year['missing'][0]);
        self::assertSame('1979-12-25', $year['missing'][69]);
        self::assertContains('1979-02-28', $year['missing']);
    }
}
