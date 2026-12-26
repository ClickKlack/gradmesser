<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Statistics;

use Gradmesser\Capture\ReadingValues;
use Gradmesser\Statistics\ReferencePeriod;
use Gradmesser\Statistics\SlotComparison;
use PHPUnit\Framework\TestCase;

final class SlotComparisonTest extends TestCase
{
    public function testDefaultReferencePeriodIsNinetySixToTwentyTwentyFive(): void
    {
        $period = ReferencePeriod::default();

        self::assertSame([1996, 2025], [$period->startYear, $period->endYear]);
        self::assertFalse($period->contains(1995));
        self::assertTrue($period->contains(1996));
        self::assertTrue($period->contains(2025));
        self::assertFalse($period->contains(2026));
    }

    public function testPreviousYearAndReferenceMeanOfCurrentValue(): void
    {
        $byYear = [
            1990 => new ReadingValues(500, null, null),
            1996 => new ReadingValues(10, null, null),
            2000 => new ReadingValues(-5, null, null),
            2010 => new ReadingValues(null, 3, 8),
            2025 => new ReadingValues(30, null, null),
            2026 => new ReadingValues(12, null, null),
        ];

        $result = SlotComparison::compute(2026, $byYear, ReferencePeriod::default());

        self::assertSame(['year' => 2025, 'current_tenths' => 30], $result['previous_year']);
        // Von Hand: (10 − 5 + 30) / 3 = 11,666…; 1990 und 2026 liegen außerhalb, 2010 ohne Stichtagswert.
        self::assertSame(1996, $result['reference_mean']['start_year']);
        self::assertSame(2025, $result['reference_mean']['end_year']);
        self::assertSame(3, $result['reference_mean']['n']);
        self::assertEqualsWithDelta(35 / 3, $result['reference_mean']['mean_tenths'], 1e-9);
    }

    public function testMissingPreviousYearAndEmptyReference(): void
    {
        $byYear = [2026 => new ReadingValues(12, null, null)];

        $result = SlotComparison::compute(2026, $byYear, ReferencePeriod::default());

        self::assertSame(['year' => 2025, 'current_tenths' => null], $result['previous_year']);
        self::assertNull($result['reference_mean']['mean_tenths']);
        self::assertSame(0, $result['reference_mean']['n']);
        self::assertSame([], $result['records']);
    }

    public function testRecordsInBothDirectionsSinceTheFirstYear(): void
    {
        $byYear = [
            1981 => new ReadingValues(50, -20, 90),
            1999 => new ReadingValues(60, -40, 110),
            2026 => new ReadingValues(61, -41, 100),
        ];

        self::assertSame(
            [
                ['field' => 'current', 'kind' => 'warm', 'since' => 1981],
                ['field' => 'min', 'kind' => 'cold', 'since' => 1981],
            ],
            SlotComparison::compute(2026, $byYear, ReferencePeriod::default())['records'],
        );
    }

    public function testTiesAndGapsAreNoRecords(): void
    {
        $byYear = [
            2000 => new ReadingValues(60, null, 110),
            2026 => new ReadingValues(60, -50, null),
        ];

        self::assertSame([], SlotComparison::compute(2026, $byYear, ReferencePeriod::default())['records']);
    }

    public function testEditingAnOldYearCountsLaterYearsAndUsesEarliestYear(): void
    {
        $byYear = [
            1985 => new ReadingValues(-90, null, null),
            2001 => new ReadingValues(10, null, null),
        ];

        self::assertSame(
            [['field' => 'current', 'kind' => 'cold', 'since' => 1985]],
            SlotComparison::compute(1985, $byYear, ReferencePeriod::default())['records'],
        );
    }
}
