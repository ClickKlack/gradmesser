<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Repository;

use Gradmesser\Calendar\ReadingDate;
use Gradmesser\Repository\MaintenanceWriteRepository;
use Gradmesser\Tests\Support\FixedClock;
use Gradmesser\Tests\Support\Sql;
use Gradmesser\Tests\Support\TestDatabase;
use PDO;
use PHPUnit\Framework\TestCase;

final class MaintenanceWriteRepositoryTest extends TestCase
{
    private const VALUES = ['current_tenths' => 0, 'min_tenths' => -400, 'max_tenths' => 600,
        'read_on' => '2024-03-01', 'reading_time' => '17:05', 'note' => 'Schnee'];

    private PDO $pdo;
    private FixedClock $clock;
    private MaintenanceWriteRepository $writes;

    protected function setUp(): void
    {
        $this->pdo = TestDatabase::create();
        $this->clock = FixedClock::at('2026-12-28T10:00:00Z');
        $this->writes = new MaintenanceWriteRepository($this->pdo, $this->clock);
    }

    /**
     * @return array<string, mixed>
     */
    private function row(): array
    {
        /** @var array<string, mixed> */
        return Sql::query(
            $this->pdo,
            'SELECT reading_date, year, month, slot, current_tenths, min_tenths, max_tenths, read_on, reading_time,
                note, source, version, created_at, updated_at FROM readings'
        )->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    public function testInsertsAllFieldsAsAppReading(): void
    {
        $id = $this->writes->insertReading(ReadingDate::fromDate('2024-02-29'), self::VALUES);

        self::assertGreaterThan(0, $id);
        self::assertSame(
            ['reading_date' => '2024-02-29', 'year' => 2024, 'month' => 2, 'slot' => 6] + self::VALUES
                + ['source' => 'app', 'version' => 1, 'created_at' => '2026-12-28T10:00:00Z',
                    'updated_at' => '2026-12-28T10:00:00Z'],
            $this->row(),
        );
    }

    public function testUpdatesOnlyTheExpectedVersion(): void
    {
        $id = $this->writes->insertReading(ReadingDate::fromDate('2024-02-29'), self::VALUES);
        $this->clock->advance('+1 hour');

        self::assertFalse($this->writes->updateReading($id, 2, ['current_tenths' => 5]));
        self::assertTrue($this->writes->updateReading($id, 1, ['current_tenths' => 5]));

        $row = $this->row();
        self::assertSame([5, null, null, null], [$row['current_tenths'], $row['min_tenths'], $row['note'],
            $row['read_on']]);
        self::assertSame(2, $row['version']);
        self::assertSame('2026-12-28T11:00:00Z', $row['updated_at']);
    }

    public function testDeletesOnlyTheExpectedVersion(): void
    {
        $id = $this->writes->insertReading(ReadingDate::fromDate('2024-02-29'), self::VALUES);

        self::assertFalse($this->writes->deleteReading($id, 2));
        self::assertTrue($this->writes->deleteReading($id, 1));
        self::assertSame([], $this->row());
    }

    public function testHistoryNamesMaintenanceAndReason(): void
    {
        $this->writes->recordHistory(7, '2024-02-29', null, ['current_tenths' => 0, 'note' => 'ü'], 'Nachtrag');
        $this->writes->recordHistory(7, '2024-02-29', ['current_tenths' => 0], null, 'Doppelt');

        self::assertSame(
            [
                ['reading_id' => 7, 'old_values' => null, 'new_values' => '{"current_tenths":0,"note":"ü"}',
                    'changed_at' => '2026-12-28T10:00:00Z', 'actor' => 'maintenance', 'reason' => 'Nachtrag'],
                ['reading_id' => 7, 'old_values' => '{"current_tenths":0}', 'new_values' => null,
                    'changed_at' => '2026-12-28T10:00:00Z', 'actor' => 'maintenance', 'reason' => 'Doppelt'],
            ],
            Sql::query(
                $this->pdo,
                'SELECT reading_id, old_values, new_values, changed_at, actor, reason FROM reading_history ORDER BY id'
            )->fetchAll(PDO::FETCH_ASSOC),
        );
    }

    public function testDeletesASetting(): void
    {
        $this->pdo->exec("INSERT INTO settings (key, value, updated_at) VALUES ('target_time', '18:00', 'x')");

        $this->writes->deleteSetting('target_time');
        $this->writes->deleteSetting('target_time');

        self::assertSame(0, (int) Sql::query($this->pdo, 'SELECT COUNT(*) FROM settings')->fetchColumn());
    }
}
