<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Cli;

use Gradmesser\Cli\ProdBackupCommand;
use Gradmesser\Deploy\BackupFetcher;
use Gradmesser\Deploy\DeployEnvironment;
use Gradmesser\Deploy\RemoteShell;
use Gradmesser\Tests\Support\BackupBytes;
use Gradmesser\Tests\Support\TemporaryDirectory;
use Gradmesser\Tests\Unit\Deploy\DeployEnvironmentTest;
use Gradmesser\Tests\Unit\Deploy\DeployFixture;
use Gradmesser\Tests\Unit\Deploy\ScriptedRunner;
use Gradmesser\Tooling\CommandResult;
use PHPUnit\Framework\TestCase;

final class ProdBackupCommandTest extends TestCase
{
    private const NAME = 'gradmesser-2026-12-28.sqlite';
    private const READ = DeployFixture::PHP . "'bin/maintenance' 'read' 'backups'";
    private const BACKUP = DeployFixture::PHP . "'bin/maintenance' 'backup'";

    private TemporaryDirectory $root;
    private ScriptedRunner $runner;
    private string $output = '';

    protected function setUp(): void
    {
        $this->root = new TemporaryDirectory();
        $this->runner = new ScriptedRunner([
            self::READ => new CommandResult(0, '{"resource":"backups","data":[{"name":"' . self::NAME . '"}]}'),
            self::BACKUP => new CommandResult(0, BackupBytes::valid()),
        ]);
    }

    protected function tearDown(): void
    {
        $this->root->remove();
    }

    private function fetch(string ...$arguments): int
    {
        return (new ProdBackupCommand(
            fn (): BackupFetcher => new BackupFetcher(
                new RemoteShell($this->runner, DeployEnvironment::fromString(DeployEnvironmentTest::VALID)),
                $this->root->path,
            ),
            function (string $text): void {
                $this->output .= $text;
            },
        ))->run(array_values($arguments));
    }

    public function testFetchesTheNewestBackup(): void
    {
        self::assertSame(0, $this->fetch());

        self::assertSame("Geholt und geprüft: local/prod-backups/" . self::NAME . "\n", $this->output);
        self::assertFileExists($this->root->path . '/local/prod-backups/' . self::NAME);
    }

    public function testFetchesANamedBackupOnlyOnce(): void
    {
        $name = 'gradmesser-maintenance-2026-12-28-182936.sqlite';

        $exits = [$this->fetch($name), $this->fetch($name)];

        self::assertSame([0, 0], $exits);

        self::assertSame(
            "Geholt und geprüft: local/prod-backups/{$name}\nSchon vorhanden und geprüft: local/prod-backups/{$name}\n",
            $this->output,
        );
        self::assertCount(1, $this->runner->calls);
    }

    public function testNothingOnTheServer(): void
    {
        $this->runner->captures[self::READ] = new CommandResult(0, '{"resource":"backups","data":[]}');

        self::assertSame(1, $this->fetch());

        self::assertSame("Auf dem Server liegt keine Sicherung.\n", $this->output);
    }

    public function testFailureIsReported(): void
    {
        self::assertSame(1, $this->fetch('config.php'));

        self::assertSame("Abbruch: Kein Name einer Sicherung: config.php\n", $this->output);
        self::assertSame([], $this->runner->calls);
    }

    public function testWrongCallShowsUsage(): void
    {
        foreach ([['a', 'b'], ['--list']] as $arguments) {
            $this->output = '';
            self::assertSame(2, $this->fetch(...$arguments));
            self::assertSame(ProdBackupCommand::USAGE . "\n", $this->output);
        }
        self::assertSame([], $this->runner->calls);
    }
}
