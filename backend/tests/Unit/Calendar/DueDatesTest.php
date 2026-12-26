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

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function states(): iterable
    {
        yield 'Stichtag' => ['2026-12-25', '2026-12-25', 'today'];
        yield 'nach dem Stichtag im Fenster' => ['2026-12-27', '2026-12-25', 'late'];
        yield 'Mitte zählt zum früheren' => ['2026-12-28', '2026-12-25', 'late'];
        yield 'ab der Mitte vor dem Stichtag' => ['2026-12-29', '2026-12-31', 'early'];
        yield 'Neujahr gehört zum 31.' => ['2027-01-01', '2026-12-31', 'late'];
    }

    #[DataProvider('states')]
    public function testCurrentReadingDateFollowsTheWindow(string $today, string $current, string $state): void
    {
        $due = DueDates::compute($today, []);

        self::assertSame($current, $due->current->toDateString());
        self::assertSame($state, $due->state());
        self::assertTrue($due->currentOpen);
        self::assertSame($current, $due->next()->toDateString());
    }

    public function testRecordedCurrentPointsToTheFollowingReadingDate(): void
    {
        $due = DueDates::compute('2026-12-26', ['2026-12-25']);

        self::assertFalse($due->currentOpen);
        self::assertSame('2026-12-31', $due->next()->toDateString());
    }

    public function testOlderOpenReadingDatesAreMissedOldestFirst(): void
    {
        $due = DueDates::compute('2026-12-25', ['2026-11-25', '2026-11-30', '2026-12-05', '2026-12-15']);

        self::assertSame(['2026-12-10', '2026-12-20'], self::strings($due->missed));
    }

    public function testMissedReachesBackThirtyDaysInclusive(): void
    {
        // 30 Tage vor dem 25.12. ist der 25.11.: noch drin. Der 20.11. nicht mehr.
        self::assertSame('2026-11-25', DueDates::windowStart('2026-12-25'));

        $due = DueDates::compute('2026-12-25', []);

        self::assertSame(
            ['2026-11-25', '2026-11-30', '2026-12-05', '2026-12-10', '2026-12-15', '2026-12-20'],
            self::strings($due->missed),
        );
    }

    public function testEarlyWindowMakesThePreviousReadingDateMissed(): void
    {
        $due = DueDates::compute('2026-12-23', ['2026-11-25', '2026-11-30', '2026-12-05', '2026-12-10',
            '2026-12-15']);

        self::assertSame('early', $due->state());
        self::assertSame('2026-12-25', $due->current->toDateString());
        self::assertSame(['2026-12-20'], self::strings($due->missed));
    }

    public function testLateCurrentIsNotMissed(): void
    {
        $due = DueDates::compute('2027-01-02', ['2026-12-05', '2026-12-10', '2026-12-15', '2026-12-20',
            '2026-12-25']);

        self::assertSame('late', $due->state());
        self::assertSame('2026-12-31', $due->current->toDateString());
        self::assertSame([], $due->missed);
    }

    public function testLeapDayIsTheCurrentReadingDate(): void
    {
        $due = DueDates::compute('2028-02-29', ['2028-02-25']);

        self::assertSame('today', $due->state());
        self::assertSame(6, $due->current->slot);
        self::assertSame('2028-03-05', DueDates::compute('2028-02-29', ['2028-02-29'])->next()->toDateString());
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
