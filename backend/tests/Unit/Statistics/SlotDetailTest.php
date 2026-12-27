<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Statistics;

use Gradmesser\Capture\ReadingValues;
use Gradmesser\Statistics\ReadingSeries;
use Gradmesser\Statistics\ReferencePeriod;
use Gradmesser\Statistics\SlotDetail;
use Gradmesser\Statistics\SlotReading;
use PHPUnit\Framework\TestCase;

final class SlotDetailTest extends TestCase
{
    /**
     * Der 20. Dezember in fünf erfundenen Jahren; 1995 liegt vor dem Referenzzeitraum.
     */
    private static function slot(): ReadingSeries
    {
        $reading = static fn (int $year, ?int $current, ?int $min, ?int $max): SlotReading =>
            new SlotReading($year . '-12-20', $year, 12, 4, new ReadingValues($current, $min, $max));

        return new ReadingSeries([
            $reading(1995, 80, -30, 90),
            $reading(1996, 20, -50, null),
            $reading(2000, 50, 0, 70),
            $reading(2024, 50, -50, 60),
            $reading(2025, -10, null, 40),
        ]);
    }

    public function testFiguresForAYearWithValues(): void
    {
        $current = SlotDetail::figures(2025, self::slot(), new ReferencePeriod(1996, 2024))['current'];

        self::assertSame(-10, $current['value']);
        self::assertSame(50, $current['previous_year']);
        // Referenz 1996 bis 2024: 20, 50, 50. P10 liegt an Position 0,2: 20 + 0,2 · 30 = 26.
        $reference = $current['reference'];
        $deviation = $reference['standard_deviation_tenths'];
        unset($reference['standard_deviation_tenths']);
        self::assertSame(
            [
                'start_year' => 1996,
                'end_year' => 2024,
                'mean_tenths' => 40.0,
                'median_tenths' => 50.0,
                'p10_tenths' => 26.0,
                'p25_tenths' => 35.0,
                'p75_tenths' => 50.0,
                'p90_tenths' => 50.0,
                'n' => 3,
            ],
            $reference,
        );
        // Abweichungen −20, 10, 10: (400 + 100 + 100) / 2 = 300.
        self::assertEqualsWithDelta(sqrt(300), $deviation, 1e-9);
        self::assertSame(['warm' => 5, 'n' => 5], $current['rank']);
        self::assertSame(['tenths' => 80, 'years' => [1995]], $current['warmest']);
        self::assertSame(['tenths' => -10, 'years' => [2025]], $current['coldest']);
    }

    public function testTiedRecordsNameAllYearsAndShareTheRank(): void
    {
        $figures = SlotDetail::figures(2024, self::slot(), ReferencePeriod::default());

        self::assertSame(['tenths' => -50, 'years' => [1996, 2024]], $figures['min']['coldest']);
        self::assertSame(['warm' => 2, 'n' => 5], $figures['current']['rank']);
        self::assertSame(['warm' => 3, 'n' => 4], $figures['min']['rank']);
    }

    public function testMissingValueHasNoRankAndZeroIsAValue(): void
    {
        $figures = SlotDetail::figures(2025, self::slot(), ReferencePeriod::default());

        self::assertNull($figures['min']['value']);
        self::assertNull($figures['min']['rank']);
        self::assertSame(-50, $figures['min']['previous_year']);
        self::assertSame(0, SlotDetail::figures(2000, self::slot(), ReferencePeriod::default())['min']['value']);
    }

    public function testYearWithoutReadingAndEmptySlot(): void
    {
        $figures = SlotDetail::figures(2026, self::slot(), ReferencePeriod::default());
        self::assertNull($figures['current']['value']);
        self::assertSame(-10, $figures['current']['previous_year']);

        $empty = SlotDetail::figures(2026, new ReadingSeries([]), ReferencePeriod::default())['max'];
        self::assertNull($empty['previous_year']);
        self::assertSame(0, $empty['reference']['n']);
        self::assertNull($empty['reference']['mean_tenths']);
        self::assertNull($empty['warmest']);
        self::assertNull($empty['coldest']);
    }

    public function testYearsListsTheCourseOverAllYears(): void
    {
        $years = SlotDetail::years(self::slot());

        self::assertCount(5, $years);
        self::assertSame(
            ['year' => 1996, 'reading_date' => '1996-12-20', 'current_tenths' => 20, 'min_tenths' => -50,
                'max_tenths' => null],
            $years[1],
        );
    }
}
