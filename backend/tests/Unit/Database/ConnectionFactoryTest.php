<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Database;

use Gradmesser\Database\ConnectionFactory;
use Gradmesser\Tests\Support\Sql;
use Gradmesser\Tests\Support\TemporaryDirectory;
use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ConnectionFactoryTest extends TestCase
{
    private TemporaryDirectory $directory;

    protected function setUp(): void
    {
        $this->directory = new TemporaryDirectory();
    }

    protected function tearDown(): void
    {
        $this->directory->remove();
    }

    public function testFileDatabaseUsesRequiredPragmas(): void
    {
        $pdo = ConnectionFactory::create($this->directory->path . '/test.sqlite');

        self::assertSame(1, self::pragma($pdo, 'foreign_keys'));
        self::assertSame(5000, self::pragma($pdo, 'busy_timeout'));
        self::assertSame('delete', self::pragma($pdo, 'journal_mode'));
        self::assertSame(PDO::ERRMODE_EXCEPTION, $pdo->getAttribute(PDO::ATTR_ERRMODE));
    }

    public function testJournalModeIsConfigurableAndCaseInsensitive(): void
    {
        $pdo = ConnectionFactory::create($this->directory->path . '/test.sqlite', 'wal');

        self::assertSame('wal', self::pragma($pdo, 'journal_mode'));
    }

    public function testUnknownJournalModeIsRejected(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Ungültiger journal_mode: OFF');

        ConnectionFactory::create(ConnectionFactory::IN_MEMORY, 'off');
    }

    public function testInMemoryDatabaseHasForeignKeys(): void
    {
        $pdo = ConnectionFactory::create(ConnectionFactory::IN_MEMORY);

        self::assertSame(1, self::pragma($pdo, 'foreign_keys'));
    }

    public function testForeignKeysAreEnforced(): void
    {
        $pdo = ConnectionFactory::create(ConnectionFactory::IN_MEMORY);
        $pdo->exec('CREATE TABLE parent (id INTEGER PRIMARY KEY)');
        $pdo->exec('CREATE TABLE child (parent_id INTEGER REFERENCES parent (id))');

        $this->expectException(PDOException::class);

        $pdo->exec('INSERT INTO child VALUES (99)');
    }

    public function testIntegersAreReturnedAsIntegers(): void
    {
        $pdo = ConnectionFactory::create(ConnectionFactory::IN_MEMORY);

        self::assertSame(['value' => -37], Sql::query($pdo, 'SELECT -37 AS value')->fetch());
    }

    public function testMissingFolderGivesClearMessage(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            'Der Ordner für die Datenbank fehlt: ' . $this->directory->path . '/fehlt. Bitte database_path prüfen.'
        );

        ConnectionFactory::create($this->directory->path . '/fehlt/test.sqlite');
    }

    private static function pragma(PDO $pdo, string $name): mixed
    {
        return Sql::query($pdo, 'PRAGMA ' . $name)->fetchColumn();
    }

    public function testAcceptsCurrentSqlite(): void
    {
        ConnectionFactory::assertSupportedSqlite('3.38.0');
        ConnectionFactory::assertSupportedSqlite('3.55.0');

        self::assertTrue(ConnectionFactory::supportsSqlite('3.38.0'));
    }

    public function testRejectsOldSqliteWithAClearMessage(): void
    {
        self::assertFalse(ConnectionFactory::supportsSqlite('3.37.2'));
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            'Gradmesser braucht SQLite ab 3.38.0, dieses PHP hat 3.7.17. Bitte ein PHP mit neuerer SQLite wählen.'
        );

        ConnectionFactory::assertSupportedSqlite('3.7.17');
    }

    public function testThisPhpHasASupportedSqlite(): void
    {
        $pdo = ConnectionFactory::create(ConnectionFactory::IN_MEMORY);
        $version = $pdo->query('SELECT sqlite_version()');

        self::assertNotFalse($version);
        self::assertTrue(ConnectionFactory::supportsSqlite((string) $version->fetchColumn()));
    }

    public function testReadOnlyConnectionReadsButNeverWrites(): void
    {
        // Zeichen, die in einer URI etwas bedeuten, dürfen den Pfad nicht verfälschen.
        mkdir($this->directory->path . '/a %b?c#d');
        $path = $this->directory->path . '/a %b?c#d/test.sqlite';
        ConnectionFactory::create($path)->exec('CREATE TABLE t (v INTEGER); INSERT INTO t VALUES (7)');

        $pdo = ConnectionFactory::openReadOnly($path);

        $value = $pdo->query('SELECT v FROM t');
        self::assertNotFalse($value);
        self::assertSame(7, $value->fetchColumn());
        self::assertSame(5000, self::pragma($pdo, 'busy_timeout'));
        $this->expectException(PDOException::class);
        $pdo->exec('INSERT INTO t VALUES (8)');
    }

    public function testReadOnlyConnectionNeedsAnExistingDatabase(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Die Datenbank fehlt: ');

        ConnectionFactory::openReadOnly($this->directory->path . '/fehlt.sqlite');
    }
}
