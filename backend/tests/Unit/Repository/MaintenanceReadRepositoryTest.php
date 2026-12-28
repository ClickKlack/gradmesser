<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Repository;

use Gradmesser\Repository\MaintenanceReadRepository;
use Gradmesser\Tests\Support\TestDatabase;
use PDO;
use PHPUnit\Framework\TestCase;

final class MaintenanceReadRepositoryTest extends TestCase
{
    private const T = '2026-12-28T10:00:00Z';

    private PDO $pdo;
    private MaintenanceReadRepository $repository;

    protected function setUp(): void
    {
        $this->pdo = TestDatabase::create();
        $this->repository = new MaintenanceReadRepository($this->pdo);
    }

    private function reading(string $date, ?int $current, ?int $min = null): void
    {
        $this->pdo->prepare(
            "INSERT INTO readings
               (reading_date, year, month, slot, current_tenths, min_tenths, source, created_at, updated_at)
             VALUES (?, ?, ?, 1, ?, ?, 'app', ?, ?)"
        )->execute([$date, (int) substr($date, 0, 4), (int) substr($date, 5, 2), $current, $min, self::T, self::T]);
    }

    public function testReadingsNewestFirstWithinPeriodAndLimit(): void
    {
        $this->reading('2024-02-29', 0);
        $this->reading('2024-03-05', -12);
        $this->reading('2025-01-01', null, -3);

        $rows = $this->repository->readings('2024-02-29', '2024-12-31', 10);

        self::assertSame(['2024-03-05', '2024-02-29'], array_column($rows, 'reading_date'));
        self::assertSame([-12, 0], array_column($rows, 'current_tenths'));
        self::assertSame(
            ['id', 'reading_date', 'read_on', 'reading_time', 'current_tenths', 'min_tenths', 'max_tenths', 'note',
                'source', 'version', 'created_at', 'updated_at'],
            array_keys($rows[0]),
        );
        self::assertCount(1, $this->repository->readings(null, null, 1));
        self::assertSame([null], array_column($this->repository->readings('2025-01-01', null, 5), 'current_tenths'));
    }

    public function testHistoryFiltersByDayOfChange(): void
    {
        foreach (['2026-12-27T23:59:59Z', '2026-12-28T00:00:00Z'] as $index => $changedAt) {
            $this->pdo->prepare(
                "INSERT INTO reading_history
                   (reading_id, reading_date, old_values, new_values, changed_at, actor, reason)
                 VALUES (?, '2026-12-27', NULL, '{\"current_tenths\":5}', ?, 'maintenance', 'Tippfehler')"
            )->execute([$index + 1, $changedAt]);
        }

        $rows = $this->repository->history('2026-12-28', '2026-12-28', 10);

        self::assertSame([2], array_column($rows, 'reading_id'));
        self::assertSame('{"current_tenths":5}', $rows[0]['new_values']);
        self::assertSame('maintenance', $rows[0]['actor']);
        self::assertCount(2, $this->repository->history(null, null, 10));
    }

    public function testDeliveriesShowTheFullRecipient(): void
    {
        $this->pdo->exec(
            "INSERT INTO report_deliveries (year, month, recipient, status, attempts, created_at, updated_at)
             VALUES (2026, 11, 'recorder@example.org', 'sent', 1, '2026-12-01T06:00:00Z', '2026-12-01T06:00:00Z')"
        );

        $rows = $this->repository->deliveries('2026-12-01', null, 10);

        self::assertSame('recorder@example.org', $rows[0]['recipient']);
        self::assertSame([], $this->repository->deliveries(null, '2026-11-30', 10));
    }

    public function testRemindersWithoutDeviceSecrets(): void
    {
        $this->pdo->exec(
            "INSERT INTO users (id, display_name, role, created_at, updated_at)
               VALUES (1, 'R', 'recorder', '" . self::T . "', '" . self::T . "');
             INSERT INTO devices (id, user_id, token_hash, label, created_at, expires_at)
               VALUES (3, 1, 'geheim', 'Handy', '" . self::T . "', '2027-12-28T10:00:00Z');
             INSERT INTO reminders (reading_date, kind, device_id, status, created_at, updated_at)
               VALUES ('2026-12-28', 'before', 3, 'sent', '" . self::T . "', '" . self::T . "')"
        );

        $rows = $this->repository->reminders('2026-12-28', '2026-12-28', 10);

        self::assertSame(3, $rows[0]['device_id']);
        self::assertStringNotContainsString('geheim', (string) json_encode($rows));
    }

    public function testTasksAndSettingsComplete(): void
    {
        $this->pdo->exec(
            "INSERT INTO scheduled_tasks (name, last_error, failures_today) VALUES ('report', 'SMTP weg', 2);
             INSERT INTO settings (key, value, updated_at) VALUES ('target_time', '17:00', '" . self::T . "')"
        );

        self::assertSame(
            [['name' => 'report', 'last_started_at' => null, 'last_success_at' => null, 'last_failure_at' => null,
                'failures_today' => 2, 'last_error' => 'SMTP weg']],
            $this->repository->tasks(),
        );
        self::assertSame(
            [['key' => 'target_time', 'value' => '17:00', 'updated_at' => self::T]],
            $this->repository->settings(),
        );
    }

    public function testReadingSummary(): void
    {
        self::assertSame(['count' => 0, 'first' => null, 'last' => null], $this->repository->readingSummary());

        $this->reading('1979-01-01', 5);
        $this->reading('2026-12-28', 6);

        self::assertSame(
            ['count' => 2, 'first' => '1979-01-01', 'last' => '2026-12-28'],
            $this->repository->readingSummary(),
        );
    }
}
