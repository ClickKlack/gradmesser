<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Calendar;

use Gradmesser\Calendar\DueDates;
use Gradmesser\Calendar\ReadingDate;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DueDatesTest extends TestCase
{
    /**
     * @param list<ReadingDate> $dates
     * @return list<string>
     */
    private static function strings(array $dates): array
    {
        return array_map(static fn (ReadingDate $date): string => $date->toDateString(), $dates);
    }

    public function testTodayOpenComesFirstAndOlderGapsFollowOldestFirst(): void
    {
        $due = DueDates::compute('2026-12-25', ['2026-11-25', '2026-11-30', '2026-12-05', '2026-12-15']);

        self::assertSame('2026-12-25', $due->dueToday?->toDateString());
        self::assertSame(['2026-12-10', '2026-12-20'], self::strings($due->overdue));
        self::assertSame('2026-12-31', $due->next->toDateString());
    }

    public function testNothingDueBetweenReadingDays(): void
    {
        $due = DueDates::compute('2026-12-26', ['2026-11-30', '2026-12-05', '2026-12-10', '2026-12-15',
            '2026-12-20', '2026-12-25']);

        self::assertNull($due->dueToday);
        self::assertSame([], $due->overdue);
        self::assertSame('2026-12-31', $due->next->toDateString());
    }

    public function testRecordedTodayPointsToTheFollowingReadingDay(): void
    {
        $due = DueDates::compute('2026-12-31', ['2026-12-05', '2026-12-10', '2026-12-15', '2026-12-20',
            '2026-12-25', '2026-12-31']);

        self::assertNull($due->dueToday);
        self::assertSame('2027-01-05', $due->next->toDateString());
    }

    public function testOverdueWindowIsThirtyDaysInclusive(): void
    {
        // 30 Tage vor dem 25.12. ist der 25.11.: noch drin. Der 20.11. nicht mehr.
        self::assertSame('2026-11-25', DueDates::windowStart('2026-12-25'));

        $due = DueDates::compute('2026-12-25', []);

        self::assertSame(
            ['2026-11-25', '2026-11-30', '2026-12-05', '2026-12-10', '2026-12-15', '2026-12-20'],
            self::strings($due->overdue),
        );
    }

    public function testOverdueAcrossTheYearBoundary(): void
    {
        $due = DueDates::compute('2027-01-03', ['2026-12-05', '2026-12-10', '2026-12-15', '2026-12-20']);

        self::assertNull($due->dueToday);
        self::assertSame(['2026-12-25', '2026-12-31'], self::strings($due->overdue));
        self::assertSame('2027-01-05', $due->next->toDateString());
    }

    public function testLeapDayIsDue(): void
    {
        $due = DueDates::compute('2028-02-29', ['2028-02-05', '2028-02-10', '2028-02-15', '2028-02-20',
            '2028-02-25', '2028-01-31']);

        self::assertSame(6, $due->dueToday?->slot);
        self::assertSame([], $due->overdue);
        self::assertSame('2028-03-05', $due->next->toDateString());
    }

    public function testFebruaryTwentyEighthIsNoReadingDayInALeapYear(): void
    {
        $due = DueDates::compute('2028-02-28', []);

        self::assertNull($due->dueToday);
        self::assertSame('2028-02-29', $due->next->toDateString());
    }

    public function testRecordsOutsideTheWindowAreIgnored(): void
    {
        $due = DueDates::compute('2026-12-06', ['2026-01-05', '2026-11-10', '2026-11-15', '2026-11-20',
            '2026-11-25', '2026-11-30', '2026-12-05']);

        self::assertSame([], $due->overdue);
        self::assertSame('2026-12-06', $due->today);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidDays(): iterable
    {
        yield 'Format' => ['26.12.2026'];
        yield 'kein Kalendertag' => ['2026-02-30'];
    }

    #[DataProvider('invalidDays')]
    public function testInvalidTodayIsRejected(string $today): void
    {
        $this->expectException(InvalidArgumentException::class);

        DueDates::compute($today, []);
    }
}
