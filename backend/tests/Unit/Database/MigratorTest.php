<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Database;

use Gradmesser\Database\ConnectionFactory;
use Gradmesser\Database\Migration;
use Gradmesser\Database\Migrator;
use Gradmesser\Tests\Support\FixedClock;
use Gradmesser\Tests\Support\Sql;
use Gradmesser\Tests\Support\TemporaryDirectory;
use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class MigratorTest extends TestCase
{
    private TemporaryDirectory $directory;
    private PDO $pdo;
    private Migrator $migrator;

    protected function setUp(): void
    {
        $this->directory = new TemporaryDirectory();
        $this->pdo = ConnectionFactory::create(ConnectionFactory::IN_MEMORY);
        $clock = FixedClock::at('2026-07-01 17:00:00 Europe/Berlin');
        $this->migrator = new Migrator($this->pdo, $this->directory->path, $clock);
    }

    protected function tearDown(): void
    {
        $this->directory->remove();
    }

    public function testAppliesPendingMigrationsInNumericOrder(): void
    {
        $this->directory->write('0002_second.sql', 'CREATE TABLE second (id INTEGER);');
        $this->directory->write('0001_first.sql', 'CREATE TABLE first (id INTEGER);');
        $this->directory->write('README.txt', 'wird ignoriert');

        $applied = $this->migrator->migrate();

        $recorded = Sql::query($this->pdo, 'SELECT version, name, applied_at FROM schema_migrations ORDER BY version');

        self::assertSame(['0001_first', '0002_second'], self::labels($applied));
        self::assertSame(
            [
                ['version' => 1, 'name' => 'first', 'applied_at' => '2026-07-01T15:00:00Z'],
                ['version' => 2, 'name' => 'second', 'applied_at' => '2026-07-01T15:00:00Z'],
            ],
            $recorded->fetchAll()
        );
    }

    public function testSecondRunAppliesNothing(): void
    {
        $this->directory->write('0001_first.sql', 'CREATE TABLE first (id INTEGER);');
        $this->migrator->migrate();

        self::assertSame([], $this->migrator->migrate());
        self::assertSame([], $this->migrator->pending());
    }

    public function testOnlyNewMigrationsRunLater(): void
    {
        $this->directory->write('0001_first.sql', 'CREATE TABLE first (id INTEGER);');
        $this->migrator->migrate();
        $this->directory->write('0002_second.sql', 'CREATE TABLE second (id INTEGER);');

        self::assertSame(['0002_second'], self::labels($this->migrator->pending()));
        self::assertSame(['0002_second'], self::labels($this->migrator->migrate()));
    }

    public function testFailedMigrationLeavesNoTrace(): void
    {
        $this->directory->write('0001_first.sql', 'CREATE TABLE first (id INTEGER);');
        $this->directory->write('0002_broken.sql', "CREATE TABLE half (id INTEGER);\nKAPUTT;");

        try {
            $this->migrator->migrate();
            self::fail('Ausnahme erwartet');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('0002_broken ist fehlgeschlagen', $exception->getMessage());
        }

        self::assertSame(['first', 'schema_migrations'], $this->tables());
        self::assertSame(['0002_broken'], self::labels($this->migrator->pending()));
    }

    public function testChangedMigrationIsRefused(): void
    {
        $path = $this->directory->write('0001_first.sql', 'CREATE TABLE first (id INTEGER);');
        $this->migrator->migrate();
        file_put_contents($path, 'CREATE TABLE first (id INTEGER, extra TEXT);');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('0001_first wurde nach dem Ausführen geändert');

        $this->migrator->migrate();
    }

    public function testWindowsLineEndingsDoNotCountAsChange(): void
    {
        $path = $this->directory->write('0001_first.sql', "CREATE TABLE first (\nid INTEGER\n);");
        $this->migrator->migrate();
        file_put_contents($path, "CREATE TABLE first (\r\nid INTEGER\r\n);");

        self::assertSame([], $this->migrator->pending());
    }

    public function testMissingAppliedMigrationIsRefused(): void
    {
        $path = $this->directory->write('0001_first.sql', 'CREATE TABLE first (id INTEGER);');
        $this->migrator->migrate();
        unlink($path);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('0001 fehlt im Ordner');

        $this->migrator->pending();
    }

    public function testDuplicateNumberIsRefused(): void
    {
        $this->directory->write('0001_first.sql', 'SELECT 1;');
        $this->directory->write('0001_other.sql', 'SELECT 1;');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('0001 ist doppelt vergeben');

        $this->migrator->migrate();
    }

    public function testInvalidFileNameIsRefused(): void
    {
        $this->directory->write('1_first.sql', 'SELECT 1;');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Ungültiger Dateiname für eine Migration: 1_first.sql');

        $this->migrator->migrate();
    }

    public function testEmptyMigrationIsRefused(): void
    {
        $this->directory->write('0001_empty.sql', "  \n");

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('0001_empty.sql ist leer');

        $this->migrator->migrate();
    }

    public function testEmptyFolderMeansNothingToDo(): void
    {
        self::assertSame([], $this->migrator->migrate());
        self::assertSame(['schema_migrations'], $this->tables());
    }

    /**
     * @param list<Migration> $migrations
     * @return list<string>
     */
    private static function labels(array $migrations): array
    {
        return array_map(static fn (Migration $migration): string => $migration->label(), $migrations);
    }

    /**
     * @return list<string>
     */
    private function tables(): array
    {
        /** @var list<string> $tables */
        $tables = Sql::query($this->pdo, "SELECT name FROM sqlite_master WHERE type = 'table' ORDER BY name")
            ->fetchAll(PDO::FETCH_COLUMN);

        return $tables;
    }
}
