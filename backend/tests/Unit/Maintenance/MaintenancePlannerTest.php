<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Maintenance;

use Gradmesser\Calendar\ReadingDate;
use Gradmesser\Maintenance\MaintenanceException;
use Gradmesser\Maintenance\MaintenancePlanner;
use Gradmesser\Repository\MaintenancePlanRepository;
use Gradmesser\Repository\ReadingRepository;
use Gradmesser\Repository\SettingsRepository;
use Gradmesser\Tests\Support\FixedClock;
use Gradmesser\Tests\Support\Sql;
use Gradmesser\Tests\Support\TestDatabase;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MaintenancePlannerTest extends TestCase
{
    private const T = '2026-12-01T10:00:00Z';

    private PDO $pdo;
    private FixedClock $clock;
    private MaintenancePlanRepository $plans;

    protected function setUp(): void
    {
        $this->pdo = TestDatabase::create();
        $this->clock = FixedClock::at('2026-12-28T10:00:00Z');
        $this->plans = new MaintenancePlanRepository($this->pdo);
    }

    private function planner(): MaintenancePlanner
    {
        return new MaintenancePlanner(
            new ReadingRepository($this->pdo, $this->clock),
            new SettingsRepository($this->pdo, $this->clock),
            $this->plans,
            $this->clock,
        );
    }

    public static function reading(
        PDO $pdo,
        string $date,
        ?int $current,
        ?int $min = null,
        ?int $max = null,
        ?string $note = null,
    ): void {
        $pdo->prepare(
            "INSERT INTO readings (reading_date, year, month, slot, current_tenths, min_tenths, max_tenths, note,
                source, created_at, updated_at)
             SELECT ?, ?, ?, ?, ?, ?, ?, ?, 'import', ?, ?"
        )->execute([
            $date,
            (int) substr($date, 0, 4),
            (int) substr($date, 5, 2),
            self::slot($date),
            $current,
            $min,
            $max,
            $note,
            self::T,
            self::T,
        ]);
    }

    private static function slot(string $date): int
    {
        return ReadingDate::fromDate($date)->slot;
    }

    /**
     * @param list<array<string, mixed>> $changes
     * @return array<string, mixed>
     */
    private function plan(array $changes, string $reason = 'Tippfehler beim Ablesen'): array
    {
        return $this->planner()->plan(['reason' => $reason, 'changes' => $changes]);
    }

    public function testUpdateShowsBeforeAndAfterAndStoresThePlan(): void
    {
        self::reading($this->pdo, '2026-12-25', 15, -12, 48, 'Nebel');

        $plan = $this->plan([['reading' => '2026-12-25', 'set' => ['current_tenths' => 18]]]);

        self::assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $plan['hash']);
        self::assertSame('Tippfehler beim Ablesen', $plan['reason']);
        self::assertSame('2026-12-28 12:00', $plan['expires_at']);
        $before = ['current_tenths' => 15, 'min_tenths' => -12, 'max_tenths' => 48, 'read_on' => null,
            'reading_time' => null, 'note' => 'Nebel'];
        self::assertSame([[
            'kind' => 'reading',
            'target' => '2026-12-25',
            'action' => 'update',
            'version' => 1,
            'before' => $before,
            'after' => ['current_tenths' => 18] + $before,
        ]], $plan['changes']);
        self::assertSame([], $plan['warnings']);
        $stored = $this->plans->find($plan['hash']);
        self::assertNotNull($stored);
        self::assertSame($plan['changes'], $stored['changes']);
        self::assertSame('2026-12-28T11:00:00Z', $stored['expires_at']);
        self::assertNull($stored['applied_at']);
        self::assertSame(
            ['current_tenths' => 15],
            Sql::query($this->pdo, 'SELECT current_tenths FROM readings')->fetch(PDO::FETCH_ASSOC),
        );
    }

    public function testCreateStartsFromEmptyFieldsAndAcceptsZeroAndReadMoment(): void
    {
        $plan = $this->plan([['reading' => '2024-02-29', 'set' => [
            'current_tenths' => 0,
            'read_on' => '2024-03-01',
            'reading_time' => '17:05',
            'note' => '',
        ]]]);

        self::assertSame('create', $plan['changes'][0]['action']);
        self::assertNull($plan['changes'][0]['version']);
        self::assertNull($plan['changes'][0]['before']);
        self::assertSame(
            ['current_tenths' => 0, 'min_tenths' => null, 'max_tenths' => null, 'read_on' => '2024-03-01',
                'reading_time' => '17:05', 'note' => null],
            $plan['changes'][0]['after'],
        );
    }

    public function testDeleteKeepsTheValuesBefore(): void
    {
        self::reading($this->pdo, '2026-12-20', -5);

        $plan = $this->plan([['reading' => '2026-12-20', 'delete' => true]]);

        self::assertSame('delete', $plan['changes'][0]['action']);
        self::assertSame(-5, $plan['changes'][0]['before']['current_tenths']);
        self::assertNull($plan['changes'][0]['after']);
    }

    public function testSettingsChangeOrFallBackToDefault(): void
    {
        $this->pdo->exec("INSERT INTO settings (key, value, updated_at) VALUES ('target_time', '17:00', 'x')");

        $plan = $this->plan([
            ['setting' => 'target_time', 'value' => ' 07:30 '],
            ['setting' => 'report_recipient', 'value' => 'admin@example.org'],
        ]);
        $reset = $this->plan([['setting' => 'target_time', 'value' => null]]);

        self::assertSame(
            [
                ['kind' => 'setting', 'target' => 'target_time', 'action' => 'set', 'version' => null,
                    'before' => '17:00', 'after' => '07:30'],
                ['kind' => 'setting', 'target' => 'report_recipient', 'action' => 'set', 'version' => null,
                    'before' => null, 'after' => 'admin@example.org'],
            ],
            $plan['changes'],
        );
        self::assertNull($reset['changes'][0]['after']);
    }

    public function testWarnsAboutImplausibleValuesAndReadDayOutsideWindow(): void
    {
        foreach ([2020, 2021, 2022] as $year) {
            self::reading($this->pdo, "{$year}-12-25", 10, 0, 50);
        }

        $plan = $this->plan([['reading' => '2026-12-25', 'set' => [
            'current_tenths' => 350,
            'read_on' => '2026-12-22',
            'reading_time' => '17:00',
        ]]]);

        $codes = array_column($plan['warnings'], 'code');
        self::assertContains('read_on_outside_window', $codes);
        self::assertGreaterThan(1, count($codes));
        self::assertSame('2026-12-25', $plan['warnings'][0]['target']);
    }

    public function testEveryPlanGetsItsOwnHash(): void
    {
        $change = [['reading' => '2026-12-25', 'set' => ['current_tenths' => 1]]];

        $first = $this->plan($change)['hash'];
        $this->clock->advance('+1 second');

        self::assertNotSame($first, $this->plan($change)['hash']);
    }

    public function testWindowThatStartsTodayInBerlinIsAllowed(): void
    {
        $this->clock = FixedClock::at('2026-12-28T23:30:00Z');

        $plan = $this->plan([['reading' => '2026-12-31', 'set' => ['min_tenths' => -40]]]);

        self::assertSame('create', $plan['changes'][0]['action']);
    }

    public function testFiftyChangesAreAllowed(): void
    {
        $changes = [];
        for ($slot = 0; $slot < 50; $slot++) {
            $date = ReadingDate::fromSlot(2000 + intdiv($slot, 6), 1, $slot % 6 + 1);
            $changes[] = ['reading' => $date->toDateString(), 'set' => ['current_tenths' => $slot]];
        }

        self::assertCount(50, $this->plan($changes)['changes']);
    }

    /**
     * @return iterable<string, array{array<mixed>, string}>
     */
    public static function invalidPlans(): iterable
    {
        $set = static fn (array $fields, string $date = '2026-12-25'): array
            => ['reason' => 'x', 'changes' => [['reading' => $date, 'set' => $fields]]];

        yield 'ohne Begründung' => [['changes' => [['setting' => 'target_time', 'value' => '18:00']]], 'Begründung'];
        yield 'leere Begründung' => [['reason' => '  ', 'changes' => []], 'Begründung'];
        yield 'zu lange Begründung' => [['reason' => str_repeat('x', 501), 'changes' => []], 'Begründung'];
        yield 'ohne Änderungen' => [['reason' => 'x', 'changes' => []], 'Liste von Änderungen'];
        yield 'Änderungen als Objekt' => [['reason' => 'x', 'changes' => ['a' => 1]], 'Liste von Änderungen'];
        yield 'unbekannte Art' => [['reason' => 'x', 'changes' => [['user' => 1]]], 'Änderung 1:'];
        yield 'keine Liste' => [['reason' => 'x', 'changes' => ['kaputt']], 'Änderung 1:'];
        yield 'kein Stichtag' => [$set(['current_tenths' => 1], '2026-12-24'), 'kein Stichtag'];
        yield 'Zukunft' => [$set(['current_tenths' => 1], '2026-12-31'), 'noch nicht begonnen'];
        yield 'set leer' => [$set([]), '"set" braucht Felder'];
        yield 'set als Liste' => [$set([5]), '"set" braucht Felder'];
        yield 'unbekanntes Feld' => [$set(['version' => 3]), 'unbekanntes Feld version'];
        yield 'Float' => [$set(['current_tenths' => 1.5]), 'ungültiger Wert für current_tenths'];
        yield 'zu kalt' => [$set(['min_tenths' => -401]), 'ungültiger Wert für min_tenths'];
        yield 'zu warm' => [$set(['max_tenths' => 601]), 'ungültiger Wert für max_tenths'];
        yield 'Zahl als Datum' => [$set(['read_on' => 5]), 'ungültiger Wert für read_on'];
        yield 'lange Bemerkung' => [$set(['current_tenths' => 1, 'note' => str_repeat('ä', 1001)]), 'note'];
        yield 'alle Werte leer' => [$set(['current_tenths' => null]), 'löschen statt ändern'];
        yield 'nur Uhrzeit' => [$set(['current_tenths' => 1, 'reading_time' => '17:00']), 'gehören zusammen'];
        yield 'falsche Uhrzeit' => [
            $set(['current_tenths' => 1, 'read_on' => '2026-12-25', 'reading_time' => '24:00']),
            'gehören zusammen',
        ];
        yield 'Löschen ohne Ablesung' => [
            ['reason' => 'x', 'changes' => [['reading' => '2026-12-20', 'delete' => true]]],
            'keine Ablesung zum Löschen',
        ];
        yield 'Löschen nicht wahr' => [
            ['reason' => 'x', 'changes' => [['reading' => '2026-12-20', 'delete' => 1]]],
            '"set" braucht Felder',
        ];
        yield 'gesperrte Einstellung' => [
            ['reason' => 'x', 'changes' => [['setting' => 'reference_period', 'value' => '1991-2020']]],
            'nicht änderbar',
        ];
        yield 'falsche Ablesezeit' => [
            ['reason' => 'x', 'changes' => [['setting' => 'target_time', 'value' => '25:00']]],
            'ungültiger Wert',
        ];
        yield 'falsche Mailadresse' => [
            ['reason' => 'x', 'changes' => [['setting' => 'report_recipient', 'value' => 'kein-mail']]],
            'ungültiger Wert',
        ];
        yield 'Mailadresse als Zahl' => [
            ['reason' => 'x', 'changes' => [['setting' => 'report_recipient', 'value' => 5]]],
            'ungültiger Wert',
        ];
        yield 'Einstellung unverändert' => [
            ['reason' => 'x', 'changes' => [['setting' => 'report_recipient', 'value' => null]]],
            'ändert nichts',
        ];
        yield 'doppelt' => [
            ['reason' => 'x', 'changes' => [
                ['reading' => '2026-12-25', 'set' => ['current_tenths' => 1]],
                ['reading' => '2026-12-25', 'set' => ['current_tenths' => 2]],
            ]],
            'Doppelt im Plan: 2026-12-25',
        ];
    }

    /**
     * @param array<mixed> $request
     */
    #[DataProvider('invalidPlans')]
    public function testInvalidPlansAreRejectedAndNotStored(array $request, string $message): void
    {
        try {
            $this->planner()->plan($request);
            self::fail('Ausnahme erwartet');
        } catch (MaintenanceException $exception) {
            self::assertStringContainsString($message, $exception->getMessage());
        }
        self::assertSame(0, (int) Sql::query($this->pdo, 'SELECT COUNT(*) FROM maintenance_plans')->fetchColumn());
    }

    public function testUnchangedReadingIsRejected(): void
    {
        self::reading($this->pdo, '2026-12-25', 15);

        $this->expectExceptionMessage('2026-12-25: Die Änderung ändert nichts.');

        $this->plan([['reading' => '2026-12-25', 'set' => ['current_tenths' => 15]]]);
    }

    public function testMoreThanFiftyChangesAreRejected(): void
    {
        $this->expectExceptionMessage('höchstens 50 Datensätze');

        $this->plan(array_fill(0, 51, ['setting' => 'target_time', 'value' => '18:00']));
    }

    public function testRevertRestoresTheStateBefore(): void
    {
        self::reading($this->pdo, '2026-12-20', -5, null, null, 'alt');
        self::reading($this->pdo, '2026-12-15', 30);
        $this->pdo->exec("INSERT INTO settings (key, value, updated_at) VALUES ('target_time', '17:00', 'x')");
        $applied = $this->plan([
            ['reading' => '2026-12-20', 'set' => ['current_tenths' => 5, 'note' => null]],
            ['reading' => '2026-12-15', 'delete' => true],
            ['reading' => '2026-12-25', 'set' => ['max_tenths' => 20]],
            ['setting' => 'target_time', 'value' => '18:00'],
        ]);
        // So stünde es nach bin/prod-write in der Datenbank.
        $this->pdo->exec("UPDATE readings SET current_tenths = 5, note = NULL, version = 2
            WHERE reading_date = '2026-12-20'");
        $this->pdo->exec("DELETE FROM readings WHERE reading_date = '2026-12-15'");
        self::reading($this->pdo, '2026-12-25', null, null, 20);
        $this->pdo->exec("UPDATE settings SET value = '18:00'");
        $this->plans->markApplied($applied['hash'], $this->clock->now());

        $revert = $this->planner()->revert($applied['hash']);

        self::assertSame('Rückgängig: ' . $applied['hash'] . ' (Tippfehler beim Ablesen)', $revert['reason']);
        self::assertSame(['update', 'create', 'delete', 'set'], array_column($revert['changes'], 'action'));
        self::assertSame($applied['changes'][0]['before'], $revert['changes'][0]['after']);
        self::assertSame(2, $revert['changes'][0]['version']);
        self::assertSame($applied['changes'][1]['before'], $revert['changes'][1]['after']);
        self::assertSame('17:00', $revert['changes'][3]['after']);
    }

    public function testOnlyAppliedPlansCanBeReverted(): void
    {
        $plan = $this->plan([['setting' => 'target_time', 'value' => '18:00']]);

        foreach ([$plan['hash'], '0000000000000000'] as $hash) {
            try {
                $this->planner()->revert($hash);
                self::fail('Ausnahme erwartet');
            } catch (MaintenanceException $exception) {
                self::assertSame("Kein ausgeführter Plan {$hash}.", $exception->getMessage());
            }
        }
    }

    public function testRevertReasonIsShortenedToTheLimit(): void
    {
        $plan = $this->plan([['setting' => 'target_time', 'value' => '18:00']], str_repeat('x', 500));
        $this->pdo->exec("INSERT INTO settings (key, value, updated_at) VALUES ('target_time', '18:00', 'x')");
        $this->plans->markApplied($plan['hash'], $this->clock->now());

        self::assertSame(500, mb_strlen($this->planner()->revert($plan['hash'])['reason']));
    }
}
