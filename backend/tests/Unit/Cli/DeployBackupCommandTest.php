<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Cli;

use Gradmesser\Backup\BackupService;
use Gradmesser\Backup\RestoreService;
use Gradmesser\Cli\DeployBackupCommand;
use Gradmesser\Config\Config;
use Gradmesser\Database\ConnectionFactory;
use Gradmesser\Database\Migrator;
use Gradmesser\Deploy\UpdateLock;
use Gradmesser\Tests\Support\FixedClock;
use Gradmesser\Tests\Support\Sql;
use Gradmesser\Tests\Support\TemporaryDirectory;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DeployBackupCommandTest extends TestCase
{
    private TemporaryDirectory $directory;
    private string $database;
    private string $backups;
    private PDO $pdo;
    private string $output = '';

    protected function setUp(): void
    {
        $this->directory = new TemporaryDirectory();
        $this->database = $this->directory->path . '/app.sqlite';
        $this->backups = $this->directory->path . '/backups';
        mkdir($this->backups);
        $this->pdo = ConnectionFactory::create($this->database);
        (new Migrator($this->pdo, dirname(__DIR__, 3) . '/migrations', FixedClock::at('2026-01-01T00:00:00Z')))
            ->migrate();
        $this->pdo->exec("INSERT INTO scheduled_tasks (name) VALUES ('vorher')");
    }

    protected function tearDown(): void
    {
        $this->directory->remove();
    }

    /**
     * @param list<string> $arguments
     */
    private function execute(array $arguments, ?string $backupPath = null, string $now = '2027-03-14T15:00:00Z'): int
    {
        $this->output = '';
        $command = new DeployBackupCommand(
            new BackupService($this->pdo),
            new RestoreService(),
            Config::fromArray([
                'log_path' => '/l',
                'database_path' => $this->database,
                'backup_path' => $backupPath ?? $this->backups,
            ]),
            UpdateLock::inProject($this->directory->path),
            FixedClock::at($now),
            function (string $text): void {
                $this->output .= $text;
            },
        );

        return $command->run($arguments);
    }

    private function setUpdating(): void
    {
        mkdir($this->directory->path . '/.deploy');
        touch($this->directory->path . '/.deploy/updating');
    }

    private function marker(): mixed
    {
        return Sql::query(new PDO('sqlite:' . $this->database), 'SELECT name FROM scheduled_tasks')->fetchColumn();
    }

    public function testCreatesBackupInBerlinTimeAndPrintsOnlyItsName(): void
    {
        self::assertSame(0, $this->execute([]));

        self::assertSame("gradmesser-deploy-2027-03-14-160000.sqlite\n", $this->output);
        self::assertFileExists($this->backups . '/gradmesser-deploy-2027-03-14-160000.sqlite');
    }

    public function testListsDeployBackupsNewestFirst(): void
    {
        $this->execute([], now: '2027-03-01T11:00:00Z');
        $this->execute([], now: '2027-03-10T07:00:00Z');
        touch($this->backups . '/gradmesser-2027-03-10.sqlite');

        self::assertSame(0, $this->execute(['--list']));

        self::assertSame(
            "gradmesser-deploy-2027-03-10-080000.sqlite\ngradmesser-deploy-2027-03-01-120000.sqlite\n",
            $this->output,
        );
    }

    public function testListWithoutBackupFolderIsEmpty(): void
    {
        self::assertSame(0, $this->execute(['--list'], '/gibt/es/nicht'));

        self::assertSame('', $this->output);
    }

    public function testRestoresOnlyWhileUpdating(): void
    {
        $this->execute([]);
        $file = trim($this->output);
        $this->pdo->exec("UPDATE scheduled_tasks SET name = 'nachher'");

        self::assertSame(1, $this->execute(['--restore', $file]));
        self::assertStringContainsString('nur im Aktualisierungsmodus', $this->output);
        self::assertSame('nachher', $this->marker());

        $this->setUpdating();
        self::assertSame(0, $this->execute(['--restore', $file], now: '2027-03-14T16:30:00Z'));

        self::assertSame('vorher', $this->marker());
        self::assertSame(
            "Zurückgespielt: {$file}. Voriger Stand: before-restore-2027-03-14T173000.sqlite\n",
            $this->output,
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function foreignFiles(): iterable
    {
        yield 'Tagessicherung' => ['gradmesser-2027-03-10.sqlite'];
        yield 'Pfad nach oben' => ['../gradmesser-deploy-2027-03-10-080000.sqlite'];
        yield 'fehlt' => ['gradmesser-deploy-2027-01-01-000000.sqlite'];
    }

    #[DataProvider('foreignFiles')]
    public function testRestoresOnlyListedDeployBackups(string $file): void
    {
        touch($this->backups . '/gradmesser-2027-03-10.sqlite');
        $this->setUpdating();

        self::assertSame(1, $this->execute(['--restore', $file]));

        self::assertSame("Keine Sicherung eines Deployments: {$file}\n", $this->output);
    }

    public function testRestoreWithoutBackupFolderFindsNothing(): void
    {
        $this->setUpdating();

        $file = 'gradmesser-deploy-2027-03-10-080000.sqlite';

        self::assertSame(1, $this->execute(['--restore', $file], '/gibt/es/nicht'));
    }

    public function testFailuresAreReported(): void
    {
        self::assertSame(1, $this->execute([], '/gibt/es/nicht'));
        self::assertStringContainsString('/gibt/es/nicht', $this->output);

        file_put_contents($this->backups . '/gradmesser-deploy-2027-03-10-080000.sqlite', 'keine Datenbank');
        $this->setUpdating();
        self::assertSame(1, $this->execute(['--restore', 'gradmesser-deploy-2027-03-10-080000.sqlite']));
        self::assertSame('vorher', $this->marker());
    }

    public function testMissingBackupPathIsReported(): void
    {
        $command = new DeployBackupCommand(
            new BackupService($this->pdo),
            new RestoreService(),
            Config::fromArray(['log_path' => '/l', 'database_path' => $this->database]),
            UpdateLock::inProject($this->directory->path),
            FixedClock::at('2027-03-14T15:00:00Z'),
            function (string $text): void {
                $this->output .= $text;
            },
        );

        self::assertSame(1, $command->run([]));
        self::assertSame("In der Konfiguration fehlt backup_path.\n", $this->output);
    }

    /**
     * @return iterable<string, array{list<string>}>
     */
    public static function wrongArguments(): iterable
    {
        yield 'restore ohne Datei' => [['--restore']];
        yield 'unbekannte Option' => [['--force']];
        yield 'list mit Datei' => [['--list', 'a.sqlite']];
        yield 'Datei ohne Option' => [['a.sqlite', 'b.sqlite']];
    }

    /**
     * @param list<string> $arguments
     */
    #[DataProvider('wrongArguments')]
    public function testWrongArgumentsShowUsage(array $arguments): void
    {
        self::assertSame(2, $this->execute($arguments));
        self::assertSame(DeployBackupCommand::USAGE . "\n", $this->output);
    }
}
