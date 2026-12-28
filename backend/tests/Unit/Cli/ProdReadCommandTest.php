<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Cli;

use Gradmesser\Cli\ProdReadCommand;
use Gradmesser\Deploy\DeployEnvironment;
use Gradmesser\Deploy\RemoteShell;
use Gradmesser\Tests\Unit\Deploy\DeployEnvironmentTest;
use Gradmesser\Tests\Unit\Deploy\ScriptedRunner;
use Gradmesser\Tooling\CommandResult;
use PHPUnit\Framework\TestCase;

final class ProdReadCommandTest extends TestCase
{
    private const CALL = "ssh -o BatchMode=yes example-host cd '/srv/example/gradmesser' && 'php' "
        . "'bin/maintenance' 'read'";
    private const TASKS = '{"resource":"tasks","data":[{"name":"report","last_error":null}]}';

    private string $output = '';
    private ScriptedRunner $runner;

    protected function setUp(): void
    {
        $this->runner = new ScriptedRunner([
            self::CALL => new CommandResult(0, self::TASKS . "\n"),
        ]);
    }

    private function read(string ...$arguments): int
    {
        $command = new ProdReadCommand(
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

    public function testShowsTheAnswerAsTable(): void
    {
        self::assertSame(0, $this->read('tasks', '--limit=5'));

        self::assertSame([self::CALL . " 'tasks' '--limit=5' 2>&1"], $this->runner->calls);
        self::assertSame("name    last_error\n------  ----------\nreport  –\n", $this->output);
    }

    public function testJsonKeepsTheDataUnchanged(): void
    {
        self::assertSame(0, $this->read('--json', 'tasks'));

        self::assertSame([self::CALL . " 'tasks' 2>&1"], $this->runner->calls);
        self::assertSame(
            "[\n    {\n        \"name\": \"report\",\n        \"last_error\": null\n    }\n]\n",
            $this->output,
        );
    }

    public function testTypoIsCaughtBeforeConnecting(): void
    {
        self::assertSame(2, $this->read('readngs'));

        self::assertSame([], $this->runner->calls);
        self::assertStringEndsWith(ProdReadCommand::USAGE . "\n", $this->output);
    }

    public function testServerErrorIsReported(): void
    {
        $this->runner->captures[self::CALL] = new CommandResult(1, 'Die Datenbank fehlt: /srv/x.sqlite');

        self::assertSame(1, $this->read('status'));

        self::assertSame(
            "Abbruch: Wartung auf dem Server schlug fehl: Die Datenbank fehlt: /srv/x.sqlite\n",
            $this->output,
        );
    }

    public function testBrokenAnswerIsReported(): void
    {
        $this->runner->captures[self::CALL] = new CommandResult(0, 'PHP Warning: irgendwas');

        self::assertSame(1, $this->read('status'));

        self::assertSame("Abbruch: Der Server hat kein gültiges JSON geliefert.\n", $this->output);
    }

    public function testAnswerWithoutDataShowsNothingFound(): void
    {
        $this->runner->captures[self::CALL] = new CommandResult(0, '{"resource":"tasks"}');

        self::assertSame(0, $this->read('tasks'));

        self::assertSame("Keine Einträge.\n", $this->output);
    }
}
