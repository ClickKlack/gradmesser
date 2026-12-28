<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Cli;

use Gradmesser\Cli\ProdWriteCommand;
use Gradmesser\Deploy\DeployEnvironment;
use Gradmesser\Deploy\RemoteShell;
use Gradmesser\Tests\Unit\Deploy\DeployEnvironmentTest;
use Gradmesser\Tests\Unit\Deploy\ScriptedRunner;
use Gradmesser\Tooling\CommandResult;
use PHPUnit\Framework\TestCase;

final class ProdWriteCommandTest extends TestCase
{
    private const CALL = "ssh -o BatchMode=yes example-host cd '/srv/example/gradmesser' && 'php' "
        . "'bin/maintenance' 'apply'";
    private const HASH = 'abcdef0123456789';

    private string $output = '';
    private ScriptedRunner $runner;

    protected function setUp(): void
    {
        $this->runner = new ScriptedRunner([self::CALL => new CommandResult(
            0,
            '{"applied":{"hash":"' . self::HASH . '","backup":"gradmesser-maintenance-x.sqlite","changes":2}}',
        )]);
    }

    private function write(string ...$arguments): int
    {
        $command = new ProdWriteCommand(
            fn (): RemoteShell => new RemoteShell(
                $this->runner,
                DeployEnvironment::fromString(DeployEnvironmentTest::VALID),
            ),
            function (string $text): void {
                $this->output .= $text;
            },
        );

        return $command->run(array_values($arguments));
    }

    public function testAppliesExactlyThisPlan(): void
    {
        self::assertSame(0, $this->write(self::HASH));

        self::assertSame([self::CALL . " '" . self::HASH . "' 2>&1"], $this->runner->calls);
        self::assertSame(
            "Plan abcdef0123456789 ausgeführt: 2 Änderungen.\n"
            . "Sicherung vorher: gradmesser-maintenance-x.sqlite\n"
            . "Rückgängig machen: bin/prod-plan --revert abcdef0123456789\n",
            $this->output,
        );
    }

    public function testWrongCallNeverConnects(): void
    {
        foreach ([[], ['abc'], [self::HASH, self::HASH], ['--force']] as $arguments) {
            $this->output = '';
            self::assertSame(2, $this->write(...$arguments));
            self::assertSame(ProdWriteCommand::USAGE . "\n", $this->output);
        }
        self::assertSame([], $this->runner->calls);
    }

    public function testServerRejectionAdvisesToCheckInsteadOfRepeating(): void
    {
        $this->runner->captures[self::CALL] = new CommandResult(1, 'Der Plan abcdef0123456789 ist abgelaufen.');

        self::assertSame(1, $this->write(self::HASH));

        self::assertSame(
            "Abbruch: Wartung auf dem Server schlug fehl: Der Plan abcdef0123456789 ist abgelaufen.\n"
            . "Zustand mit bin/prod-read prüfen, nicht blind wiederholen.\n",
            $this->output,
        );
    }

    public function testBrokenAnswerAdvisesToCheck(): void
    {
        $this->runner->captures[self::CALL] = new CommandResult(0, 'Fatal error');

        self::assertSame(1, $this->write(self::HASH));

        self::assertStringEndsWith("nicht blind wiederholen.\n", $this->output);
    }

    public function testIncompleteAnswerShowsPlaceholders(): void
    {
        $this->runner->captures[self::CALL] = new CommandResult(0, '{}');

        self::assertSame(0, $this->write(self::HASH));

        self::assertStringContainsString("0 Änderungen.\nSicherung vorher: ?\n", $this->output);
    }
}
