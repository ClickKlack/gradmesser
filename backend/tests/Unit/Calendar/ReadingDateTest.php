<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Calendar;

use Gradmesser\Calendar\ReadingDate;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReadingDateTest extends TestCase
{
    /**
     * @return iterable<string, array{string, int, int, int}>
     */
    public static function readingDates(): iterable
    {
        yield '5. Januar' => ['2026-01-05', 2026, 1, 1];
        yield '10. Januar' => ['2026-01-10', 2026, 1, 2];
        yield '15. Januar' => ['2026-01-15', 2026, 1, 3];
        yield '20. Dezember' => ['2026-12-20', 2026, 12, 4];
        yield '25. Dezember' => ['2026-12-25', 2026, 12, 5];
        yield '31. Dezember' => ['2026-12-31', 2026, 12, 6];
        yield '30. April' => ['2026-04-30', 2026, 4, 6];
        yield '28. Februar' => ['2027-02-28', 2027, 2, 6];
        yield '29. Februar' => ['2028-02-29', 2028, 2, 6];
        yield '29. Februar 2000' => ['2000-02-29', 2000, 2, 6];
    }

    #[DataProvider('readingDates')]
    public function testDateAndSlotMatch(string $date, int $year, int $month, int $slot): void
    {
        $fromDate = ReadingDate::fromDate($date);
        $fromSlot = ReadingDate::fromSlot($year, $month, $slot);

        self::assertSame([$year, $month, $slot], [$fromDate->year, $fromDate->month, $fromDate->slot]);
        self::assertSame($date, $fromSlot->toDateString());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidDates(): iterable
    {
        yield 'kein Stichtag' => ['2026-12-21', 'Kein Stichtag: 2026-12-21'];
        yield '28. Februar im Schaltjahr' => ['2028-02-28', 'Kein Stichtag: 2028-02-28'];
        yield '30. Dezember' => ['2026-12-30', 'Kein Stichtag: 2026-12-30'];
        yield '29. Februar ohne Schaltjahr' => ['2027-02-29', 'Ungültiges Datum: 2027-02-29'];
        yield '29. Februar 1900' => ['1900-02-29', 'Ungültiges Datum: 1900-02-29'];
        yield 'deutsches Format' => ['20.12.2026', 'Ungültiges Datum: 20.12.2026'];
        yield 'mit Uhrzeit' => ['2026-12-20 17:00', 'Ungültiges Datum: 2026-12-20 17:00'];
        yield 'leer' => ['', 'Ungültiges Datum: '];
        yield 'Monat 13' => ['2026-13-05', 'Ungültiges Datum: 2026-13-05'];
    }

    #[DataProvider('invalidDates')]
    public function testInvalidDatesAreRejected(string $date, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        ReadingDate::fromDate($date);
    }

    /**
     * @return iterable<string, array{int, int, int, string}>
     */
    public static function invalidSlots(): iterable
    {
        yield 'Jahr zu klein' => [999, 1, 1, 'Ungültiges Jahr: 999'];
        yield 'Jahr zu groß' => [10000, 1, 1, 'Ungültiges Jahr: 10000'];
        yield 'Monat 0' => [2026, 0, 1, 'Ungültiger Monat: 0'];
        yield 'Monat 13' => [2026, 13, 1, 'Ungültiger Monat: 13'];
        yield 'Slot 0' => [2026, 1, 0, 'Ungültiger Slot: 0'];
        yield 'Slot 7' => [2026, 1, 7, 'Ungültiger Slot: 7'];
    }

    #[DataProvider('invalidSlots')]
    public function testInvalidSlotsAreRejected(int $year, int $month, int $slot, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        ReadingDate::fromSlot($year, $month, $slot);
    }

    public function testSlotForDayReturnsNullForOtherDays(): void
    {
        self::assertNull(ReadingDate::slotForDay(2026, 12, 1));
        self::assertNull(ReadingDate::slotForDay(2026, 12, 30));
        self::assertSame(6, ReadingDate::slotForDay(2026, 11, 30));
    }

    public function testLastDayOfMonth(): void
    {
        self::assertSame(31, ReadingDate::lastDayOfMonth(2026, 1));
        self::assertSame(30, ReadingDate::lastDayOfMonth(2026, 4));
        self::assertSame(28, ReadingDate::lastDayOfMonth(2027, 2));
        self::assertSame(29, ReadingDate::lastDayOfMonth(2028, 2));
    }

    public function testNextCrossesMonthAndYear(): void
    {
        self::assertSame('2026-11-30', ReadingDate::fromDate('2026-11-25')->next()->toDateString());
        self::assertSame('2026-12-05', ReadingDate::fromDate('2026-11-30')->next()->toDateString());
        self::assertSame('2027-01-05', ReadingDate::fromDate('2026-12-31')->next()->toDateString());
        self::assertSame('2028-02-29', ReadingDate::fromDate('2028-02-25')->next()->toDateString());
    }

    public function testRangeIncludesBothEnds(): void
    {
        $range = ReadingDate::range(ReadingDate::fromDate('2026-12-25'), ReadingDate::fromDate('2027-01-10'));

        self::assertSame(
            ['2026-12-25', '2026-12-31', '2027-01-05', '2027-01-10'],
            array_map(static fn (ReadingDate $date): string => $date->toDateString(), $range)
        );
    }

    public function testRangeOfOneDayAndEmptyRange(): void
    {
        $date = ReadingDate::fromDate('2026-12-20');

        self::assertCount(1, ReadingDate::range($date, $date));
        self::assertSame([], ReadingDate::range($date->next(), $date));
    }

    public function testFullYearHasSeventyTwoReadingDates(): void
    {
        $year = ReadingDate::range(ReadingDate::fromDate('2028-01-05'), ReadingDate::fromDate('2028-12-31'));

        self::assertCount(72, $year);
    }

    public function testCompare(): void
    {
        $earlier = ReadingDate::fromDate('2026-12-20');
        $later = ReadingDate::fromDate('2027-01-05');

        self::assertLessThan(0, $earlier->compare($later));
        self::assertGreaterThan(0, $later->compare($earlier));
        self::assertSame(0, $earlier->compare(ReadingDate::fromSlot(2026, 12, 4)));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function onOrAfterCases(): iterable
    {
        yield 'Stichtag selbst' => ['2026-12-20', '2026-12-20'];
        yield 'Tag danach' => ['2026-12-21', '2026-12-25'];
        yield 'Monatsanfang' => ['2026-03-01', '2026-03-05'];
        yield 'nach dem 25. kommt der Monatsletzte' => ['2026-04-26', '2026-04-30'];
        yield 'Jahreswechsel' => ['2026-12-31', '2026-12-31'];
        yield 'Neujahr' => ['2027-01-01', '2027-01-05'];
        yield 'Februar ohne Schaltjahr' => ['2027-02-26', '2027-02-28'];
        yield 'Februar im Schaltjahr' => ['2028-02-26', '2028-02-29'];
    }

    #[DataProvider('onOrAfterCases')]
    public function testOnOrAfterFindsNextReadingDate(string $date, string $expected): void
    {
        self::assertSame($expected, ReadingDate::onOrAfter($date)->toDateString());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidOnOrAfterDates(): iterable
    {
        yield 'falsches Format' => ['20.12.2026'];
        yield 'kein Kalendertag' => ['2027-02-29'];
    }

    #[DataProvider('invalidOnOrAfterDates')]
    public function testOnOrAfterRejectsInvalidDates(string $date): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Ungültiges Datum: ' . $date);

        ReadingDate::onOrAfter($date);
    }
}
