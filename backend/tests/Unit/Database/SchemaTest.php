<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Database;

use Gradmesser\Database\ConnectionFactory;
use Gradmesser\Database\Migrator;
use Gradmesser\Tests\Support\FixedClock;
use Gradmesser\Tests\Support\Sql;
use PDO;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Prüft die echten Migrationen gegen SQLite im Speicher (CLAUDE.md, Kapitel 4).
 */
final class SchemaTest extends TestCase
{
    private const NOW = '2026-12-20T16:00:00Z';

    private PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = ConnectionFactory::create(ConnectionFactory::IN_MEMORY);
        (new Migrator($this->pdo, dirname(__DIR__, 3) . '/migrations', FixedClock::at(self::NOW)))->migrate();
    }

    public function testAllTablesFromSpecExist(): void
    {
        $tables = Sql::query($this->pdo, "SELECT name FROM sqlite_master WHERE type = 'table' ORDER BY name")
            ->fetchAll(PDO::FETCH_COLUMN);

        self::assertSame([
            'cron_lock', 'devices', 'maintenance_plans', 'pairing_codes', 'push_subscriptions', 'rate_limits',
            'reading_history', 'readings', 'reminders', 'report_deliveries', 'scheduled_tasks', 'schema_migrations',
            'settings', 'station_daily_values', 'station_hourly_values', 'station_ten_minute_values',
            'sync_operations', 'users', 'weather_reports',
        ], $tables);
    }

    public function testWeatherReportAcceptsOnlyCodesOfTheDwdTable(): void
    {
        $insert = "INSERT INTO weather_reports (weather_report_id, observed_at_utc, present_weather, updated_at)
            VALUES ('A191_', ?, ?, 'x')";
        $statement = $this->pdo->prepare($insert);
        $statement->execute(['2026-12-28T18:00:00Z', 1]);
        $statement->execute(['2026-12-28T19:00:00Z', 31]);
        $statement->execute(['2026-12-28T20:00:00Z', null]);

        $this->expectException(PDOException::class);

        $statement->execute(['2026-12-28T21:00:00Z', 32]);
    }

    public function testCronLockHasOnlyOneRow(): void
    {
        $this->pdo->exec("INSERT INTO cron_lock (id, locked_until) VALUES (1, '2026-12-20T16:10:00Z')");

        $this->expectException(PDOException::class);

        $this->pdo->exec("INSERT INTO cron_lock (id, locked_until) VALUES (2, '2026-12-20T16:10:00Z')");
    }

    public function testScheduledTaskFailuresStartAtZeroAndCannotBeNegative(): void
    {
        $this->pdo->exec("INSERT INTO scheduled_tasks (name) VALUES ('backup')");
        self::assertSame(0, Sql::query($this->pdo, 'SELECT failures_today FROM scheduled_tasks')->fetchColumn());

        $this->expectException(PDOException::class);

        $this->pdo->exec('UPDATE scheduled_tasks SET failures_today = -1');
    }

    public function testReadingKeepsZeroAndNullApart(): void
    {
        $this->insertReading(['current_tenths' => 0, 'min_tenths' => null, 'max_tenths' => -37]);

        self::assertSame(
            ['current_tenths' => 0, 'min_tenths' => null, 'max_tenths' => -37],
            Sql::query($this->pdo, 'SELECT current_tenths, min_tenths, max_tenths FROM readings')->fetch()
        );
    }

    public function testReadingNeedsAtLeastOneValue(): void
    {
        $this->expectException(PDOException::class);

        $this->insertReading(['current_tenths' => null, 'min_tenths' => null, 'max_tenths' => null]);
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function valueLimits(): iterable
    {
        foreach (['current_tenths', 'min_tenths', 'max_tenths'] as $column) {
            yield $column . ' unten' => [$column, -400];
            yield $column . ' oben' => [$column, 600];
        }
    }

    #[DataProvider('valueLimits')]
    public function testValuesAtLimitsAreAccepted(string $column, int $value): void
    {
        $this->insertReading([$column => $value]);

        self::assertSame($value, Sql::query($this->pdo, "SELECT $column FROM readings")->fetchColumn());
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function valuesOutsideLimits(): iterable
    {
        foreach (['current_tenths', 'min_tenths', 'max_tenths'] as $column) {
            yield $column . ' zu kalt' => [$column, -401];
            yield $column . ' zu warm' => [$column, 601];
        }
    }

    #[DataProvider('valuesOutsideLimits')]
    public function testValuesOutsideLimitsAreRejected(string $column, int $value): void
    {
        $this->expectException(PDOException::class);

        $this->insertReading([$column => $value]);
    }

    public function testReadingDateIsUnique(): void
    {
        $this->insertReading(['reading_date' => '2026-12-20', 'slot' => 4]);

        $this->expectException(PDOException::class);

        $this->insertReading(['reading_date' => '2026-12-20', 'year' => 2025, 'slot' => 4]);
    }

    public function testSlotPerMonthIsUnique(): void
    {
        $this->insertReading(['reading_date' => '2026-12-20', 'slot' => 4]);

        $this->expectException(PDOException::class);

        $this->insertReading(['reading_date' => '2026-12-21', 'slot' => 4]);
    }

    public function testLeapDayIsSlotSixOfFebruary(): void
    {
        $this->insertReading(['reading_date' => '2028-02-29', 'year' => 2028, 'month' => 2, 'slot' => 6]);
        $this->insertReading(['reading_date' => '2027-02-28', 'year' => 2027, 'month' => 2, 'slot' => 6]);

        $count = Sql::query($this->pdo, 'SELECT COUNT(*) FROM readings WHERE month = 2 AND slot = 6')->fetchColumn();

        self::assertSame(2, $count);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalidReadings(): iterable
    {
        yield 'Monat 0' => [['month' => 0]];
        yield 'Monat 13' => [['month' => 13]];
        yield 'Slot 0' => [['slot' => 0]];
        yield 'Slot 7' => [['slot' => 7]];
        yield 'unbekannte Quelle' => [['source' => 'excel']];
    }

    /**
     * @param array<string, mixed> $override
     */
    #[DataProvider('invalidReadings')]
    public function testInvalidReadingFieldsAreRejected(array $override): void
    {
        $this->expectException(PDOException::class);

        $this->insertReading($override);
    }

    public function testNewReadingStartsWithVersionOne(): void
    {
        $this->insertReading([]);

        self::assertSame(1, Sql::query($this->pdo, 'SELECT version FROM readings')->fetchColumn());
    }

    public function testOnlyAdminMayHavePassword(): void
    {
        $this->insertUser('admin', 'hash');
        $this->insertUser('recorder', null);

        $this->expectException(PDOException::class);

        $this->insertUser('recorder', 'hash');
    }

    public function testUnknownRoleIsRejected(): void
    {
        $this->expectException(PDOException::class);

        $this->insertUser('guest', null);
    }

    public function testDeviceNeedsExistingUser(): void
    {
        $this->expectException(PDOException::class);

        $this->insertDevice(99, 'token-a');
    }

    public function testDeviceTokenHashIsUnique(): void
    {
        $user = $this->insertUser('recorder', null);
        $this->insertDevice($user, 'token-a');

        $this->expectException(PDOException::class);

        $this->insertDevice($user, 'token-a');
    }

    public function testOnlyOneActivePairingCodePerUser(): void
    {
        $user = $this->insertUser('recorder', null);
        $this->insertPairingCode($user, null, null);

        $this->expectException(PDOException::class);

        $this->insertPairingCode($user, null, null);
    }

    public function testUsedOrInvalidatedCodesDoNotBlockNewOne(): void
    {
        $user = $this->insertUser('recorder', null);
        $this->insertPairingCode($user, self::NOW, null);
        $this->insertPairingCode($user, null, self::NOW);
        $this->insertPairingCode($user, null, null);

        self::assertSame(3, Sql::query($this->pdo, 'SELECT COUNT(*) FROM pairing_codes')->fetchColumn());
    }

    public function testReminderIsUniquePerDateKindAndDevice(): void
    {
        $device = $this->insertDevice($this->insertUser('recorder', null), 'token-a');
        $this->insertReminder($device, 'before');
        $this->insertReminder($device, 'after');

        $this->expectException(PDOException::class);

        $this->insertReminder($device, 'before');
    }

    public function testReportDeliveryIsUniquePerMonthAndRecipient(): void
    {
        $sql = 'INSERT INTO report_deliveries (year, month, recipient, status, created_at, updated_at)'
            . " VALUES (2026, 12, 'user@example.org', 'pending', ?, ?)";
        $this->pdo->prepare($sql)->execute([self::NOW, self::NOW]);

        $this->expectException(PDOException::class);

        $this->pdo->prepare($sql)->execute([self::NOW, self::NOW]);
    }

    public function testHistorySurvivesDeletedReading(): void
    {
        $this->insertReading(['reading_date' => '2026-12-20']);
        $this->pdo->prepare(
            'INSERT INTO reading_history (reading_id, reading_date, old_values, new_values, changed_at, actor)'
            . " VALUES (1, '2026-12-20', NULL, '{\"current_tenths\":46}', ?, 'user')"
        )->execute([self::NOW]);

        $this->pdo->exec('DELETE FROM readings');

        self::assertSame(1, Sql::query($this->pdo, 'SELECT COUNT(*) FROM reading_history')->fetchColumn());
    }

    public function testMaintenanceHistoryNeedsReason(): void
    {
        $this->expectException(PDOException::class);

        $this->pdo->prepare(
            'INSERT INTO reading_history (reading_id, reading_date, new_values, changed_at, actor)'
            . " VALUES (1, '2026-12-20', '{}', ?, 'maintenance')"
        )->execute([self::NOW]);
    }

    public function testHistoryNeedsOldOrNewValues(): void
    {
        $this->expectException(PDOException::class);

        $this->pdo->prepare(
            'INSERT INTO reading_history (reading_id, reading_date, changed_at, actor)'
            . " VALUES (1, '2026-12-20', ?, 'user')"
        )->execute([self::NOW]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function jsonColumns(): iterable
    {
        yield 'Historie' => [
            "INSERT INTO reading_history (reading_id, reading_date, new_values, changed_at, actor)"
            . " VALUES (1, '2026-12-20', 'kein json', '" . self::NOW . "', 'user')",
        ];
        yield 'Übertragung' => [
            "INSERT INTO sync_operations (client_uuid, result, created_at)"
            . " VALUES ('u1', '{kaputt', '" . self::NOW . "')",
        ];
        yield 'Wartungsplan' => [
            "INSERT INTO maintenance_plans (plan_hash, changes, reason, created_at, expires_at)"
            . " VALUES ('h1', 'nein', 'Tippfehler', '" . self::NOW . "', '" . self::NOW . "')",
        ];
    }

    #[DataProvider('jsonColumns')]
    public function testJsonColumnsRejectInvalidJson(string $sql): void
    {
        $this->expectException(PDOException::class);

        $this->pdo->exec($sql);
    }

    public function testMaintenancePlanNeedsReason(): void
    {
        $this->expectException(PDOException::class);

        $this->pdo->prepare(
            'INSERT INTO maintenance_plans (plan_hash, changes, reason, created_at, expires_at)'
            . " VALUES ('h1', '[]', '  ', ?, ?)"
        )->execute([self::NOW, self::NOW]);
    }

    public function testSyncOperationIsUniquePerClientUuid(): void
    {
        $sql = "INSERT INTO sync_operations (client_uuid, result, created_at) VALUES ('u1', '{}', ?)";
        $this->pdo->prepare($sql)->execute([self::NOW]);

        $this->expectException(PDOException::class);

        $this->pdo->prepare($sql)->execute([self::NOW]);
    }

    public function testStationValuesAreUniquePerStationAndDateAndMayBeMissing(): void
    {
        $sql = 'INSERT INTO station_daily_values (station_id, value_date, max_tenths, min_tenths, updated_at)'
            . " VALUES ('00001', '2026-12-20', NULL, -12, ?)";
        $this->pdo->prepare($sql)->execute([self::NOW]);

        $this->expectException(PDOException::class);

        $this->pdo->prepare($sql)->execute([self::NOW]);
    }

    /**
     * @param array<string, mixed> $override
     */
    private function insertReading(array $override): void
    {
        $values = array_merge([
            'reading_date' => '2026-12-20',
            'year' => 2026,
            'month' => 12,
            'slot' => 4,
            'current_tenths' => 46,
            'min_tenths' => -14,
            'max_tenths' => 83,
            'source' => 'app',
            'created_at' => self::NOW,
            'updated_at' => self::NOW,
        ], $override);
        $columns = implode(', ', array_keys($values));
        $placeholders = implode(', ', array_fill(0, count($values), '?'));
        $this->pdo
            ->prepare("INSERT INTO readings ($columns) VALUES ($placeholders)")
            ->execute(array_values($values));
    }

    private function insertUser(string $role, ?string $passwordHash): int
    {
        $this->pdo->prepare(
            'INSERT INTO users (display_name, role, password_hash, created_at, updated_at) VALUES (?, ?, ?, ?, ?)'
        )->execute([$role, $role, $passwordHash, self::NOW, self::NOW]);

        return (int) $this->pdo->lastInsertId();
    }

    private function insertDevice(int $userId, string $tokenHash): int
    {
        $this->pdo->prepare(
            'INSERT INTO devices (user_id, token_hash, label, created_at, expires_at) VALUES (?, ?, ?, ?, ?)'
        )->execute([$userId, $tokenHash, 'Handy', self::NOW, self::NOW]);

        return (int) $this->pdo->lastInsertId();
    }

    private function insertPairingCode(int $userId, ?string $usedAt, ?string $invalidatedAt): void
    {
        $this->pdo->prepare(
            'INSERT INTO pairing_codes (user_id, code_hash, created_at, expires_at, used_at, invalidated_at)'
            . ' VALUES (?, ?, ?, ?, ?, ?)'
        )->execute([$userId, 'hash', self::NOW, self::NOW, $usedAt, $invalidatedAt]);
    }

    private function insertReminder(int $deviceId, string $kind): void
    {
        $this->pdo->prepare(
            'INSERT INTO reminders (reading_date, kind, device_id, status, created_at, updated_at)'
            . " VALUES ('2026-12-20', ?, ?, 'sent', ?, ?)"
        )->execute([$kind, $deviceId, self::NOW, self::NOW]);
    }

    public function testReadOnMigrationUsesTheReadingDateWhenTheTimeIsKnown(): void
    {
        $directory = sys_get_temp_dir() . '/gradmesser-migrations-' . bin2hex(random_bytes(4));
        mkdir($directory);
        $source = dirname(__DIR__, 3) . '/migrations';
        foreach (['0001_initial_schema.sql', '0002_rate_limits.sql', '0003_pairing_code_device.sql'] as $file) {
            copy($source . '/' . $file, $directory . '/' . $file);
        }
        $pdo = ConnectionFactory::create(ConnectionFactory::IN_MEMORY);
        $migrator = new Migrator($pdo, $directory, FixedClock::at(self::NOW));
        $migrator->migrate();
        $pdo->exec("INSERT INTO readings (reading_date, year, month, slot, reading_time, current_tenths, source,
            created_at, updated_at) VALUES
            ('2001-01-05', 2001, 1, 1, '17:10', 10, 'import', 'x', 'x'),
            ('2001-01-10', 2001, 1, 2, NULL, 11, 'import', 'x', 'x')");

        copy($source . '/0004_read_on.sql', $directory . '/0004_read_on.sql');
        $migrator->migrate();

        self::assertSame(
            [['reading_date' => '2001-01-05', 'read_on' => '2001-01-05'],
                ['reading_date' => '2001-01-10', 'read_on' => null]],
            Sql::query($pdo, 'SELECT reading_date, read_on FROM readings ORDER BY reading_date')->fetchAll()
        );
        array_map('unlink', glob($directory . '/*') ?: []);
        rmdir($directory);
    }
}
