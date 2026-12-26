<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Backup;

use DateTimeImmutable;
use Gradmesser\Backup\BackupException;
use Gradmesser\Backup\BackupService;
use Gradmesser\Backup\RestoreService;
use Gradmesser\Database\ConnectionFactory;
use Gradmesser\Database\Migrator;
use Gradmesser\Tests\Support\FixedClock;
use Gradmesser\Tests\Support\Sql;
use Gradmesser\Tests\Support\TemporaryDirectory;
use PDO;
use PHPUnit\Framework\TestCase;

final class RestoreServiceTest extends TestCase
{
    private TemporaryDirectory $directory;
    private string $database;
    private string $backups;

    protected function setUp(): void
    {
        $this->directory = new TemporaryDirectory();
        $this->database = $this->directory->path . '/app.sqlite';
        $this->backups = $this->directory->path . '/backups';
        mkdir($this->backups);
    }

    protected function tearDown(): void
    {
        $this->directory->remove();
    }

    private function databaseWith(string $path, string $marker): void
    {
        $pdo = ConnectionFactory::create($path);
        (new Migrator($pdo, dirname(__DIR__, 3) . '/migrations', FixedClock::at('2026-01-01T00:00:00Z')))->migrate();
        $pdo->prepare('INSERT INTO scheduled_tasks (name) VALUES (?)')->execute([$marker]);
    }

    private static function marker(string $path): mixed
    {
        return Sql::query(new PDO('sqlite:' . $path), 'SELECT name FROM scheduled_tasks')->fetchColumn();
    }

    public function testRestoresBackupAndKeepsPreviousState(): void
    {
        $this->databaseWith($this->database, 'aktuell');
        $source = $this->directory->path . '/old.sqlite';
        $this->databaseWith($source, 'gesichert');

        $safety = (new RestoreService())->restore(
            $source,
            $this->database,
            $this->backups,
            new DateTimeImmutable('2027-01-10T14:05:09'),
        );

        self::assertSame('gesichert', self::marker($this->database));
        self::assertSame($this->backups . '/before-restore-2027-01-10T140509.sqlite', $safety);
        self::assertSame('aktuell', self::marker($safety));
        self::assertFileDoesNotExist($this->database . '.restore');
    }

    public function testRestoresIntoEmptyLocation(): void
    {
        $source = $this->directory->path . '/old.sqlite';
        $this->databaseWith($source, 'gesichert');

        (new RestoreService())->restore($source, $this->database, $this->backups, new DateTimeImmutable('2027-01-10'));

        self::assertSame('gesichert', self::marker($this->database));
    }

    public function testBrokenBackupChangesNothing(): void
    {
        $this->databaseWith($this->database, 'aktuell');
        $source = $this->directory->write('kaputt.sqlite', 'keine Datenbank');

        try {
            $date = new DateTimeImmutable('2027-01-10');
            (new RestoreService())->restore($source, $this->database, $this->backups, $date);
            self::fail('Fehler erwartet');
        } catch (BackupException) {
            self::assertSame('aktuell', self::marker($this->database));
            self::assertSame(['.', '..'], scandir($this->backups));
        }
    }

    public function testUnwritableDatabaseLocationIsReported(): void
    {
        $source = $this->directory->path . '/old.sqlite';
        $this->databaseWith($source, 'gesichert');
        $this->directory->write('app.sqlite/blocker', 'x');

        try {
            (new RestoreService())->restore($source, $this->database, $this->backups, new DateTimeImmutable());
            self::fail('Fehler erwartet');
        } catch (BackupException $exception) {
            self::assertStringContainsString('ließ sich nicht schreiben', $exception->getMessage());
        }
        self::assertFileDoesNotExist($this->database . '.restore');
    }

    public function testMissingBackupDirectoryIsReported(): void
    {
        $source = $this->directory->path . '/old.sqlite';
        $this->databaseWith($source, 'gesichert');

        $this->expectException(BackupException::class);
        $this->expectExceptionMessage('Ordner für Sicherungen');

        $missing = $this->backups . '/fehlt';
        (new RestoreService())->restore($source, $this->database, $missing, new DateTimeImmutable());
    }

    public function testBackupFromServiceCanBeRestored(): void
    {
        $this->databaseWith($this->database, 'vorher');
        $file = (new BackupService(ConnectionFactory::create($this->database)))->create($this->backups, '2027-01-10');
        (new PDO('sqlite:' . $this->database))->exec("UPDATE scheduled_tasks SET name = 'nachher'");

        (new RestoreService())->restore($file, $this->database, $this->backups, new DateTimeImmutable('2027-01-10'));

        self::assertSame('vorher', self::marker($this->database));
    }
}
