<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Deploy;

use Gradmesser\Deploy\DeployEnvironment;
use Gradmesser\Deploy\DeployException;
use Gradmesser\Deploy\RemoteShell;
use Gradmesser\Tooling\CommandResult;
use PHPUnit\Framework\TestCase;

final class RemoteShellTest extends TestCase
{
    private const SSH = 'ssh -o BatchMode=yes example-host ';
    private const PHP = self::SSH . "cd '/srv/example/gradmesser' && 'php' ";
    private const BACKUP = 'gradmesser-deploy-2027-03-14-160000.sqlite';

    private static function shell(ScriptedRunner $runner): RemoteShell
    {
        return new RemoteShell($runner, DeployEnvironment::fromString(DeployEnvironmentTest::VALID));
    }

    public function testSetsAndRemovesTheLockFile(): void
    {
        $runner = new ScriptedRunner([self::SSH => new CommandResult(0, '')]);

        self::shell($runner)->lock();
        self::shell($runner)->unlock();

        self::assertSame([
            self::SSH . "mkdir -p '/srv/example/gradmesser/.deploy'"
                . " && touch '/srv/example/gradmesser/.deploy/updating'",
            self::SSH . "rm -f '/srv/example/gradmesser/.deploy/updating'",
        ], $runner->calls);
    }

    public function testLockFailuresStopTheDeployment(): void
    {
        $this->expectException(DeployException::class);
        $this->expectExceptionMessage('Aktualisierungsmodus ließ sich nicht setzen.');

        self::shell(new ScriptedRunner())->lock();
    }

    public function testUnlockFailureIsReported(): void
    {
        $this->expectExceptionMessage('Aktualisierungsmodus ließ sich nicht aufheben.');

        self::shell(new ScriptedRunner())->unlock();
    }

    public function testChecksServerConfig(): void
    {
        $present = new ScriptedRunner([self::SSH . 'test -f' => new CommandResult(0, '')]);

        self::assertTrue(self::shell($present)->hasServerConfig());
        self::assertSame([self::SSH . "test -f '/srv/example/gradmesser/local/config.php'"], $present->calls);
        self::assertFalse(self::shell(new ScriptedRunner())->hasServerConfig());
    }

    public function testRunsAppScriptsWithServerPhpAndCollectsTheirMessages(): void
    {
        $runner = new ScriptedRunner([
            self::PHP . "'bin/deploy-backup' 2>&1" => new CommandResult(0, self::BACKUP . "\n"),
            self::PHP . "'bin/deploy-backup' '--list'" => new CommandResult(0, "b.sqlite\na.sqlite\n"),
            self::PHP . "'bin/deploy-backup' '--restore'" => new CommandResult(0, "Zurückgespielt: b.sqlite.\n"),
            self::PHP . "'bin/migrate' 2>&1" => new CommandResult(0, "Ausgeführt: 0006_x\nDatenbank ist aktuell.\n"),
            self::PHP . "'bin/migrate' '--status'" => new CommandResult(0, "Datenbank ist aktuell.\n"),
        ]);
        $shell = self::shell($runner);

        self::assertSame(self::BACKUP, $shell->backup());
        self::assertSame(['b.sqlite', 'a.sqlite'], $shell->deployBackups());
        self::assertSame('Zurückgespielt: b.sqlite.', $shell->restore('b.sqlite'));
        self::assertSame("Ausgeführt: 0006_x\nDatenbank ist aktuell.", $shell->migrate());
        self::assertSame('Datenbank ist aktuell.', $shell->migrationStatus());
        self::assertContains(self::PHP . "'bin/deploy-backup' '--restore' 'b.sqlite' 2>&1", $runner->calls);
    }

    public function testEmptyListMeansNoBackups(): void
    {
        $runner = new ScriptedRunner([self::PHP => new CommandResult(0, '')]);

        self::assertSame([], self::shell($runner)->deployBackups());
    }

    public function testFailingScriptReportsItsOutput(): void
    {
        $runner = new ScriptedRunner([self::PHP . "'bin/migrate'" => new CommandResult(1, "Prüfsumme passt nicht\n")]);

        $this->expectException(DeployException::class);
        $this->expectExceptionMessage('Migration schlug fehl: Prüfsumme passt nicht');

        self::shell($runner)->migrate();
    }

    public function testFailingScriptWithoutOutput(): void
    {
        $this->expectExceptionMessage('Sicherung auf dem Server schlug fehl.');

        self::shell(new ScriptedRunner())->backup();
    }

    public function testListsPendingMigrations(): void
    {
        $runner = new ScriptedRunner([
            self::PHP . "'bin/migrate' '--status'" => new CommandResult(0, "Ausstehend:\n  0001_a\n  0002_b\n"),
        ]);

        self::assertSame(['0001_a', '0002_b'], self::shell($runner)->pendingMigrations());
    }

    public function testCurrentDatabaseHasNoPendingMigrations(): void
    {
        $runner = new ScriptedRunner([
            self::PHP . "'bin/migrate' '--status'" => new CommandResult(0, "Datenbank ist aktuell.\n"),
        ]);

        self::assertSame([], self::shell($runner)->pendingMigrations());
    }

    public function testFetchesBackupBytesWithoutMixingInErrors(): void
    {
        $runner = new ScriptedRunner([self::PHP . "'bin/maintenance' 'backup'" => new CommandResult(0, "SQLite\0 \n")]);

        self::assertSame("SQLite\0 \n", self::shell($runner)->backupFile(self::BACKUP));
        self::assertSame([self::PHP . "'bin/maintenance' 'backup' '" . self::BACKUP . "'"], $runner->calls);
    }

    public function testBackupFailureCarriesTheServerMessage(): void
    {
        $runner = new ScriptedRunner([
            self::PHP . "'bin/maintenance' 'backup'" => new CommandResult(1, "Keine Sicherung: x\n"),
        ]);

        $this->expectExceptionMessage('Sicherung ließ sich nicht holen: Keine Sicherung: x');

        self::shell($runner)->backupFile(self::BACKUP);
    }

    public function testBackupFailureWithoutMessage(): void
    {
        $this->expectExceptionMessage('Sicherung ließ sich nicht holen.');

        self::shell(new ScriptedRunner())->backupFile(self::BACKUP);
    }
}
