<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Reminders;

use DateTimeImmutable;
use Gradmesser\Calendar\TargetTime;
use Gradmesser\Reminders\DueReminder;
use Gradmesser\Reminders\ReminderPlanner;
use Gradmesser\Settings\ReminderPreferences;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReminderPlannerTest extends TestCase
{
    /**
     * @return list<array{string, string, string}> Kurzform: Art, Datum, Ablauf in UTC
     */
    private static function due(
        string $now,
        string $target = '17:00',
        ?ReminderPreferences $preferences = null,
    ): array {
        $due = (new ReminderPlanner())->due(
            new DateTimeImmutable($now),
            TargetTime::fromString($target),
            $preferences ?? new ReminderPreferences(true, true, 15, '19:00'),
        );

        return array_map(static fn (DueReminder $r): array => [
            $r->kind,
            $r->readingDate,
            $r->expiresAt->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i\Z'),
        ], $due);
    }

    /**
     * Server in UTC, Ablesung nach Berliner Zeit: 16:45 Uhr ist im Winter 15:45 Z,
     * im Sommer 14:45 Z. Auch die Tage der Zeitumstellung zählen richtig.
     *
     * @return array<string, array{string, list<array{string, string, string}>}>
     */
    public static function moments(): array
    {
        $winterBefore = [['before', '2027-01-15', '2027-01-15T16:00Z']];
        $summerBefore = [['before', '2027-07-15', '2027-07-15T15:00Z']];

        return [
            'Winter, kurz vor dem Fenster' => ['2027-01-15T15:44:59Z', []],
            'Winter, 16:45 Uhr' => ['2027-01-15T15:45:00Z', $winterBefore],
            'Winter, 16:59 Uhr' => ['2027-01-15T15:59:59Z', $winterBefore],
            'Winter, 17:00 Uhr' => ['2027-01-15T16:00:00Z', []],
            'Sommer, 16:45 Uhr' => ['2027-07-15T14:45:00Z', $summerBefore],
            'Sommer, 15:45 Z ist schon 17:45 Uhr' => ['2027-07-15T15:45:00Z', []],
            'Ende der Sommerzeit am Monatsletzten' => [
                '2027-10-31T15:45:00Z',
                [['before', '2027-10-31', '2027-10-31T16:00Z']],
            ],
            'Winter, 19:00 Uhr' => ['2027-01-15T18:00:00Z', [['after', '2027-01-15', '2027-01-15T20:00Z']]],
            'Winter, 20:59 Uhr' => ['2027-01-15T19:59:59Z', [['after', '2027-01-15', '2027-01-15T20:00Z']]],
            'Winter, 21:00 Uhr' => ['2027-01-15T20:00:00Z', []],
            'Sommer, 19:00 Uhr' => ['2027-07-15T17:00:00Z', [['after', '2027-07-15', '2027-07-15T19:00Z']]],
            'Kein Stichtag' => ['2027-01-16T15:50:00Z', []],
            '29. Februar' => ['2028-02-29T15:50:00Z', [['before', '2028-02-29', '2028-02-29T16:00Z']]],
            '28. Februar im Schaltjahr' => ['2028-02-28T15:50:00Z', []],
            'Kurz nach Mitternacht UTC ist in Berlin schon der Stichtag' => ['2027-01-14T23:30:00Z', []],
        ];
    }

    /**
     * @param list<array{string, string, string}> $expected
     */
    #[DataProvider('moments')]
    public function testWindows(string $now, array $expected): void
    {
        self::assertSame($expected, self::due($now));
    }

    public function testUsesLeadAndChangedTargetTime(): void
    {
        $preferences = new ReminderPreferences(true, true, 60, '19:00');
        $due = (new ReminderPlanner())->due(
            new DateTimeImmutable('2027-01-15T17:00:00Z'),
            TargetTime::fromString('18:30'),
            $preferences,
        );

        self::assertCount(1, $due);
        self::assertSame(30, $due[0]->leadMinutes);
        self::assertSame([], self::due('2027-01-15T16:29:59Z', '18:30', $preferences));
        self::assertSame(
            [['before', '2027-01-15', '2027-01-15T17:30Z']],
            self::due('2027-01-15T16:30:00Z', '18:30', $preferences),
        );
    }

    public function testAfterNeverStartsBeforeTargetTime(): void
    {
        $preferences = new ReminderPreferences(true, true, 15, '12:00');

        self::assertSame(
            [['before', '2027-01-15', '2027-01-15T16:00Z']],
            self::due('2027-01-15T15:50:00Z', '17:00', $preferences),
        );
        self::assertSame(
            [['after', '2027-01-15', '2027-01-15T20:00Z']],
            self::due('2027-01-15T16:00:00Z', '17:00', $preferences),
        );
        self::assertSame(
            [['after', '2027-01-15', '2027-01-15T20:00Z']],
            self::due('2027-01-15T11:00:00Z', '09:00', $preferences),
        );
    }

    public function testLateTargetTimeLeavesNoAfterWindow(): void
    {
        self::assertSame([], self::due('2027-01-15T20:30:00Z', '22:00'));
    }

    public function testSwitchedOffKindsAreNeverDue(): void
    {
        $none = new ReminderPreferences(false, false, 15, '19:00');

        self::assertSame([], self::due('2027-01-15T15:50:00Z', '17:00', $none));
        self::assertSame([], self::due('2027-01-15T18:30:00Z', '17:00', $none));
        self::assertSame(
            [['after', '2027-01-15', '2027-01-15T20:00Z']],
            self::due('2027-01-15T18:30:00Z', '17:00', new ReminderPreferences(false, true, 15, '19:00')),
        );
        self::assertSame(
            [],
            self::due('2027-01-15T18:30:00Z', '17:00', new ReminderPreferences(true, false, 15, '19:00')),
        );
    }

    public function testTextUsesRemainingMinutesWhenTargetIsOffTheCronGrid(): void
    {
        $due = (new ReminderPlanner())->due(
            new DateTimeImmutable('2027-01-15T16:00:00Z'),
            TargetTime::fromString('17:10'),
            new ReminderPreferences(true, true, 15, '19:00'),
        );

        self::assertSame(10, $due[0]->leadMinutes);
        self::assertSame(1, (new ReminderPlanner())->due(
            new DateTimeImmutable('2027-01-15T15:59:59Z'),
            TargetTime::fromString('17:00'),
            new ReminderPreferences(true, true, 15, '19:00'),
        )[0]->leadMinutes);
    }

    public function testBeforeCarriesRemainingMinutesAndAfterNone(): void
    {
        $planner = new ReminderPlanner();
        $preferences = new ReminderPreferences(true, true, 15, '19:00');
        $target = TargetTime::fromString('17:00');

        $before = $planner->due(new DateTimeImmutable('2027-01-15T15:50:00Z'), $target, $preferences);
        $after = $planner->due(new DateTimeImmutable('2027-01-15T18:30:00Z'), $target, $preferences);

        self::assertSame(10, $before[0]->leadMinutes);
        self::assertNull($after[0]->leadMinutes);
    }
}
