<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Scheduling;

use DateTimeImmutable;
use Gradmesser\Scheduling\DailySchedule;
use Gradmesser\Scheduling\TaskState;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DailyScheduleTest extends TestCase
{
    private static function state(
        ?string $success = null,
        ?string $failure = null,
        int $failures = 0,
    ): TaskState {
        $time = static fn (?string $v): ?DateTimeImmutable => $v === null ? null : new DateTimeImmutable($v);

        return new TaskState('backup', null, $time($success), $time($failure), $failures, null);
    }

    private static function due(TaskState $state, string $now): bool
    {
        return (new DailySchedule('03:00'))->isDue($state, new DateTimeImmutable($now));
    }

    public function testNotDueBeforeStartTimeInBerlin(): void
    {
        // 01:59 UTC ist im Winter 02:59 in Berlin.
        self::assertFalse(self::due(self::state(), '2027-01-10T01:59:00Z'));
        self::assertTrue(self::due(self::state(), '2027-01-10T02:00:00Z'));
    }

    public function testStartTimeFollowsSummerTime(): void
    {
        // Im Sommer ist 03:00 in Berlin schon 01:00 UTC.
        self::assertTrue(self::due(self::state(), '2027-07-10T01:00:00Z'));
        self::assertFalse(self::due(self::state(), '2027-07-10T00:59:00Z'));
    }

    public function testDayOfClockChangeStillRunsOnce(): void
    {
        // 28.03.2027: Um 02:00 springt die Uhr auf 03:00.
        self::assertTrue(self::due(self::state(), '2027-03-28T01:00:00Z'));
        self::assertFalse(self::due(self::state('2027-03-28T01:00:00Z'), '2027-03-28T05:00:00Z'));
    }

    public function testNotDueAfterSuccessToday(): void
    {
        self::assertFalse(self::due(self::state('2027-01-10T02:05:00Z'), '2027-01-10T20:00:00Z'));
    }

    public function testSuccessYesterdayMakesItDueAgain(): void
    {
        self::assertTrue(self::due(self::state('2027-01-09T02:05:00Z'), '2027-01-10T02:00:00Z'));
    }

    public function testSuccessJustBeforeLocalMidnightCountsForThatDay(): void
    {
        // 22:30 UTC am 31.12. ist in Berlin schon der 1.1.
        self::assertFalse(self::due(self::state('2026-12-31T23:30:00Z'), '2027-01-01T10:00:00Z'));
        self::assertTrue(self::due(self::state('2026-12-31T22:30:00Z'), '2027-01-01T10:00:00Z'));
    }

    /**
     * @return iterable<string, array{string, int, bool}>
     */
    public static function retries(): iterable
    {
        yield 'eben fehlgeschlagen' => ['2027-01-10T02:30:00Z', 1, false];
        yield 'knapp 55 Minuten her' => ['2027-01-10T02:05:01Z', 1, false];
        yield 'stündlicher Cron, Fehler nach Laufzeit' => ['2027-01-10T02:00:20Z', 1, true];
        yield 'genau eine Stunde später' => ['2027-01-10T02:00:00Z', 1, true];
        yield 'dritter Fehlschlag heute' => ['2027-01-10T01:00:00Z', 3, false];
        yield 'zwei Fehlschläge heute' => ['2027-01-10T01:00:00Z', 2, true];
        yield 'drei Fehlschläge gestern' => ['2027-01-09T20:00:00Z', 3, true];
    }

    #[DataProvider('retries')]
    public function testRetriesAfterAnHourAtMostThreeTimesADay(string $failure, int $failures, bool $expected): void
    {
        self::assertSame($expected, self::due(self::state(null, $failure, $failures), '2027-01-10T03:00:00Z'));
    }

    public function testFailuresOnCountsOnlyTheGivenDay(): void
    {
        $state = self::state(null, '2027-01-10T05:00:00Z', 2);

        self::assertSame(2, DailySchedule::failuresOn($state, '2027-01-10'));
        self::assertSame(0, DailySchedule::failuresOn($state, '2027-01-11'));
        self::assertSame(0, DailySchedule::failuresOn(self::state(), '2027-01-10'));
    }

    public function testAttemptOutsideTheScheduleFollowsTheRetryRules(): void
    {
        $schedule = new DailySchedule('05:00');
        $night = new DateTimeImmutable('2027-01-10T01:00:00Z');

        self::assertTrue($schedule->allowsAttempt(self::state(), $night));
        self::assertTrue($schedule->allowsAttempt(self::state('2027-01-10T00:30:00Z'), $night));
        self::assertFalse($schedule->allowsAttempt(self::state(null, '2027-01-10T00:30:00Z', 1), $night));
        self::assertTrue($schedule->allowsAttempt(self::state(null, '2027-01-09T23:00:00Z', 1), $night));
        self::assertFalse($schedule->allowsAttempt(
            self::state(null, '2027-01-09T23:00:00Z', 3),
            new DateTimeImmutable('2027-01-09T23:59:00Z'),
        ));
    }
}
