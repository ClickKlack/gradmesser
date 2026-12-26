<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Import;

use Gradmesser\Calendar\ReadingDate;
use Gradmesser\Database\ConnectionFactory;
use Gradmesser\Database\Migrator;
use Gradmesser\Import\ImportedReading;
use Gradmesser\Import\ImportPlanner;
use Gradmesser\Import\ImportWriter;
use Gradmesser\Repository\ReadingRepository;
use Gradmesser\Tests\Support\FixedClock;
use Gradmesser\Tests\Support\Sql;
use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Import gegen SQLite im Speicher mit den echten Migrationen.
 */
final class ImportWriterTest extends TestCase
{
    private PDO $pdo;
    private ReadingRepository $repository;

    protected function setUp(): void
    {
        $this->pdo = ConnectionFactory::create(ConnectionFactory::IN_MEMORY);
        $clock = FixedClock::at('2026-12-26 12:00:00 Europe/Berlin');
        (new Migrator($this->pdo, dirname(__DIR__, 3) . '/migrations', $clock))->migrate();
        $this->repository = new ReadingRepository($this->pdo, $clock);
    }

    public function testWritesNewReadingsWithAllFields(): void
    {
        $this->import([self::reading('2028-02-29', -37, null, 0)], ['2028-02-29' => '17:00']);

        self::assertSame(
            [[
                'reading_date' => '2028-02-29', 'year' => 2028, 'month' => 2, 'slot' => 6,
                'read_on' => '2028-02-29', 'reading_time' => '17:00',
                'current_tenths' => -37, 'min_tenths' => null, 'max_tenths' => 0,
                'source' => 'import', 'version' => 1,
                'created_at' => '2026-12-26T11:00:00Z', 'updated_at' => '2026-12-26T11:00:00Z',
            ]],
            Sql::query($this->pdo, 'SELECT reading_date, year, month, slot, read_on, reading_time,
                current_tenths, min_tenths, max_tenths, source, version, created_at, updated_at FROM readings')
                ->fetchAll()
        );
    }

    public function testReadOnFollowsTheTimeFromPaper(): void
    {
        $this->import([self::reading('2001-01-05', 10, 5, 15), self::reading('2001-01-10', 11, 6, 16)], [
            '2001-01-05' => '17:10',
        ]);
        $this->import([self::reading('2001-01-05', 10, 5, 15), self::reading('2001-01-10', 11, 6, 16)], [
            '2001-01-10' => '16:55',
        ]);

        self::assertSame(
            [['read_on' => null, 'reading_time' => null], ['read_on' => '2001-01-10', 'reading_time' => '16:55']],
            Sql::query($this->pdo, 'SELECT read_on, reading_time FROM readings ORDER BY reading_date')->fetchAll()
        );
    }

    public function testSecondImportChangesNothing(): void
    {
        $readings = [self::reading('2001-01-05', 10, 5, 15), self::reading('2001-01-10', 11, 6, 16)];
        $this->import($readings, []);

        $plan = (new ImportPlanner())->plan($readings, [], $this->repository->findAll());

        self::assertSame(2, $plan->unchanged);
        self::assertFalse($plan->hasChanges());
    }

    public function testUpdatesUntouchedImportButKeepsAppValues(): void
    {
        $this->import([self::reading('2001-01-05', 10, 5, 15), self::reading('2001-01-10', 11, 6, 16)], []);
        $this->pdo->exec("UPDATE readings SET current_tenths = 99, version = 2 WHERE reading_date = '2001-01-10'");

        $plan = $this->import([self::reading('2001-01-05', 12, 5, 15), self::reading('2001-01-10', 13, 6, 16)], []);

        self::assertCount(1, $plan->updates);
        self::assertCount(1, $plan->deviations);
        self::assertSame(
            [['current_tenths' => 12], ['current_tenths' => 99]],
            Sql::query($this->pdo, 'SELECT current_tenths FROM readings ORDER BY reading_date')->fetchAll()
        );
    }

    public function testFailureWritesNothing(): void
    {
        $this->import([self::reading('2001-01-05', 10, 5, 15)], []);
        $plan = (new ImportPlanner())->plan(
            [self::reading('2001-01-05', 12, 5, 15), self::reading('2001-01-10', 1, 1, 1)],
            [],
            $this->repository->findAll()
        );
        // Zwischen Vorschau und Schreiben wird der Wert in der App geändert.
        $this->pdo->exec("UPDATE readings SET version = 2 WHERE reading_date = '2001-01-05'");

        try {
            (new ImportWriter($this->repository))->write($plan);
            self::fail('Ausnahme erwartet');
        } catch (RuntimeException $exception) {
            self::assertSame('Die Ablesung vom 2001-01-05 wurde inzwischen geändert.', $exception->getMessage());
        }

        self::assertSame(1, Sql::query($this->pdo, 'SELECT COUNT(*) FROM readings')->fetchColumn());
        self::assertSame(10, Sql::query($this->pdo, 'SELECT current_tenths FROM readings')->fetchColumn());
    }

    public function testFindAllReturnsStoredReadingsByDate(): void
    {
        $this->import([self::reading('2001-01-05', 10, null, 15)], ['2001-01-05' => '08:15']);

        $stored = $this->repository->findAll()['2001-01-05'];

        self::assertSame(
            ['2001-01-05', 'import', 1, 10, null, 15, '08:15', false],
            [$stored->readingDate, $stored->source, $stored->version, $stored->currentTenths,
                $stored->minTenths, $stored->maxTenths, $stored->readingTime, $stored->isProtectedFromImport()]
        );
    }

    public function testTransactionReturnsResult(): void
    {
        self::assertSame(42, $this->repository->transaction(static fn (): int => 42));
    }

    /**
     * @param list<ImportedReading> $readings
     * @param array<string, string> $times
     */
    private function import(array $readings, array $times): \Gradmesser\Import\ImportPlan
    {
        $plan = (new ImportPlanner())->plan($readings, $times, $this->repository->findAll());
        (new ImportWriter($this->repository))->write($plan);

        return $plan;
    }

    private static function reading(string $date, ?int $current, ?int $min, ?int $max): ImportedReading
    {
        return new ImportedReading(ReadingDate::fromDate($date), $current, $min, $max);
    }
}
