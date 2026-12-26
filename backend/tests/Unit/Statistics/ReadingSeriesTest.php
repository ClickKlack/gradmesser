<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Statistics;

use Gradmesser\Capture\ReadingValues;
use Gradmesser\Statistics\ReadingSeries;
use Gradmesser\Statistics\ReferencePeriod;
use Gradmesser\Statistics\SlotReading;
use PHPUnit\Framework\TestCase;

final class ReadingSeriesTest extends TestCase
{
    private static function series(): ReadingSeries
    {
        $reading = static fn (string $date, int $slot, ?int $current, ?int $min, ?int $max): SlotReading =>
            new SlotReading(
                $date,
                (int) substr($date, 0, 4),
                (int) substr($date, 5, 2),
                $slot,
                new ReadingValues($current, $min, $max),
            );

        return new ReadingSeries([
            $reading('1995-12-20', 4, 30, -10, 50),
            $reading('1996-02-29', 6, 0, -40, null),
            $reading('1996-12-20', 4, -20, null, 10),
            $reading('1996-12-25', 5, null, -50, 20),
            $reading('2025-12-20', 4, 50, 10, 80),
            $reading('2026-01-05', 1, 10, 0, 20),
        ]);
    }

    public function testSameSlotAcrossYears(): void
    {
        $slot = self::series()->forSlot(12, 4);

        self::assertSame(['1995-12-20', '1996-12-20', '2025-12-20'], self::dates($slot));
        self::assertSame([30, -20, 50], $slot->values('current'));
        self::assertSame([-10, 10], $slot->values('min'));
    }

    public function testMonthAndYearSelections(): void
    {
        self::assertSame(['1996-12-20', '1996-12-25'], self::dates(self::series()->forMonth(1996, 12)));
        self::assertSame(['1996-02-29', '1996-12-20', '1996-12-25'], self::dates(self::series()->forYear(1996)));
        self::assertSame([], self::dates(self::series()->forYear(2000)));
    }

    public function testReferencePeriodIncludesBothEnds(): void
    {
        $reference = self::series()->forReferencePeriod(ReferencePeriod::default());

        self::assertSame(['1996-02-29', '1996-12-20', '1996-12-25', '2025-12-20'], self::dates($reference));
        self::assertSame(['1995-12-20'], self::dates(self::series()->forYears(1990, 1995)));
    }

    public function testMissingValuesDoNotCountButZeroDoes(): void
    {
        $year = self::series()->forYear(1996);

        self::assertSame([0, -20], $year->values('current'));
        self::assertSame(['n' => 2, 'mean_tenths' => -10.0, 'median_tenths' => -10.0, 'min_tenths' => -20,
            'max_tenths' => 0], $year->summary('current')->toArray());
        self::assertSame(2, $year->summary('max')->n);
    }

    /**
     * @return list<string>
     */
    private static function dates(ReadingSeries $series): array
    {
        return array_map(static fn (SlotReading $reading): string => $reading->readingDate, $series->readings);
    }
}
