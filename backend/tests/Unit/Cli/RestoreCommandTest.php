<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Cli;

use Gradmesser\Backup\BackupService;
use Gradmesser\Backup\RestoreService;
use Gradmesser\Cli\RestoreCommand;
use Gradmesser\Config\Config;
use Gradmesser\Database\ConnectionFactory;
use Gradmesser\Database\Migrator;
use Gradmesser\Tests\Support\FixedClock;
use Gradmesser\Tests\Support\Sql;
use Gradmesser\Tests\Support\TemporaryDirectory;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RestoreCommandTest extends TestCase
{
    private TemporaryDirectory $directory;
    private string $database;
    private string $backups;
    private string $backupFile;
    private string $output = '';

    protected function setUp(): void
    {
        $this->directory = new TemporaryDirectory();
        $this->database = $this->directory->path . '/app.sqlite';
        $this->backups = $this->directory->path . '/backups';
        mkdir($this->backups);
        $pdo = ConnectionFactory::create($this->database);
        (new Migrator($pdo, dirname(__DIR__, 3) . '/migrations', FixedClock::at('2026-01-01T00:00:00Z')))->migrate();
        $pdo->exec("INSERT INTO scheduled_tasks (name) VALUES ('vorher')");
        $this->backupFile = (new BackupService($pdo))->create($this->backups, '2027-01-09');
        $pdo->exec("UPDATE scheduled_tasks SET name = 'nachher'");
    }

    protected function tearDown(): void
    {
        $this->directory->remove();
    }

    /**
     * @param list<string> $arguments
     */
    private function execute(array $arguments, bool $withBackupPath = true): int
    {
        $values = ['log_path' => '/l', 'database_path' => $this->database];
        if ($withBackupPath) {
            $values['backup_path'] = $this->backups;
        }
        $command = new RestoreCommand(
            new RestoreService(),
            Config::fromArray($values),
            FixedClock::at('2027-01-10T13:05:09Z'),
            function (string $text): void {
                $this->output .= $text;
            },
        );

        return $command->run($arguments);
    }

    private function marker(): mixed
    {
        return Sql::query(new PDO('sqlite:' . $this->database), 'SELECT name FROM scheduled_tasks')->fetchColumn();
    }

    public function testWithoutConfirmationOnlyShowsWhatWouldHappen(): void
    {
        self::assertSame(0, $this->execute([$this->backupFile]));

        self::assertStringContainsString('Sicherung:  ' . $this->backupFile, $this->output);
        self::assertStringContainsString('Nichts geändert', $this->output);
        self::assertSame('nachher', $this->marker());
    }

    public function testRestoresWithConfirmationInBerlinTime(): void
    {
        self::assertSame(0, $this->execute(['--yes', $this->backupFile]));

        self::assertSame('vorher', $this->marker());
        self::assertStringContainsString('before-restore-2027-01-10T140509.sqlite', $this->output);
    }

    public function testFailureIsReported(): void
    {
        self::assertSame(1, $this->execute([$this->directory->path . '/fehlt.sqlite', '--yes']));

        self::assertStringContainsString('Rücksicherung fehlgeschlagen', $this->output);
        self::assertSame('nachher', $this->marker());
    }

    public function testMissingBackupPathIsReported(): void
    {
        self::assertSame(1, $this->execute([$this->backupFile, '--yes'], false));

        self::assertStringContainsString('backup_path', $this->output);
    }

    /**
     * @return iterable<string, array{list<string>}>
     */
    public static function wrongArguments(): iterable
    {
        yield 'keine Datei' => [[]];
        yield 'nur Bestätigung' => [['--yes']];
        yield 'zwei Dateien' => [['a.sqlite', 'b.sqlite']];
        yield 'unbekannte Option' => [['--force']];
    }

    /**
     * @param list<string> $arguments
     */
    #[DataProvider('wrongArguments')]
    public function testWrongArgumentsShowUsage(array $arguments): void
    {
        self::assertSame(2, $this->execute($arguments));
        self::assertSame(RestoreCommand::USAGE . "\n", $this->output);
    }
}
