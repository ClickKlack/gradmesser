<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Cli;

use Gradmesser\Cli\ProdPlanCommand;
use Gradmesser\Deploy\DeployEnvironment;
use Gradmesser\Deploy\RemoteShell;
use Gradmesser\Tests\Unit\Deploy\DeployEnvironmentTest;
use Gradmesser\Tests\Unit\Deploy\ScriptedRunner;
use Gradmesser\Tooling\CommandResult;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ProdPlanCommandTest extends TestCase
{
    private const CALL = "ssh -o BatchMode=yes example-host cd '/srv/example/gradmesser' && 'php' "
        . "'bin/maintenance'";
    private const PLAN = '{"plan":{"hash":"abcdef0123456789","reason":"Tippfehler","expires_at":"2026-12-28 12:00",'
        . '"changes":[{"kind":"setting","target":"target_time","action":"set","before":null,"after":"18:00"}],'
        . '"warnings":[]}}';
    private const FILE = '{"reason": "Tippfehler „ä“", "changes": [{"setting": "target_time", "value": "18:00"}]}';

    private string $output = '';
    private ScriptedRunner $runner;
    /** @var array<string, string> */
    private array $files = ['plan.json' => self::FILE];

    protected function setUp(): void
    {
        $this->runner = new ScriptedRunner([self::CALL => new CommandResult(0, self::PLAN . "\n")]);
    }

    private function plan(string ...$arguments): int
    {
        $command = new ProdPlanCommand(
            fn (): RemoteShell => new RemoteShell(
                $this->runner,
                DeployEnvironment::fromString(DeployEnvironmentTest::VALID),
            ),
            fn (string $path): string|false => $this->files[$path] ?? false,
            function (string $text): void {
                $this->output .= $text;
            },
        );

        return $command->run(array_values($arguments));
    }

    public function testSendsThePlanAsBase64AndShowsTheList(): void
    {
        self::assertSame(0, $this->plan('plan.json'));

        $encoded = base64_encode('{"reason":"Tippfehler „ä“","changes":[{"setting":"target_time","value":"18:00"}]}');
        self::assertSame([self::CALL . " 'plan' '{$encoded}' 2>&1"], $this->runner->calls);
        self::assertSame(
            "Plan abcdef0123456789, gültig bis 2026-12-28 12:00\nBegründung: Tippfehler\n\n"
            . "Einstellung target_time: – → „18:00“\n\nWarnungen: keine\n\n"
            . "Ausführen nach Freigabe: bin/prod-write abcdef0123456789\n",
            $this->output,
        );
    }

    public function testRevertAsksTheServerForTheCounterPlan(): void
    {
        self::assertSame(0, $this->plan('--revert', 'abcdef0123456789', '--json'));

        self::assertSame([self::CALL . " 'revert' 'abcdef0123456789' 2>&1"], $this->runner->calls);
        self::assertStringStartsWith("{\n    \"hash\": \"abcdef0123456789\",", $this->output);
    }

    /**
     * @return iterable<string, array{list<string>, non-empty-string}>
     */
    public static function wrongCalls(): iterable
    {
        yield 'nichts' => [[], 'Genau eine Plandatei'];
        yield 'zwei Dateien' => [['a.json', 'b.json'], 'Genau eine Plandatei'];
        yield 'Revert ohne Prüfsumme' => [['--revert'], 'Genau eine Plandatei'];
        yield 'fehlende Datei' => [['fehlt.json'], 'Datei nicht lesbar: fehlt.json'];
        yield 'kaputtes JSON' => [['kaputt.json'], 'Die Datei ist kein gültiges JSON'];
        yield 'Liste' => [['liste.json'], 'Die Datei muss ein JSON-Objekt mit reason und changes'];
    }

    /**
     * @param list<string> $arguments
     * @param non-empty-string $message
     */
    #[DataProvider('wrongCalls')]
    public function testWrongCallNeverConnects(array $arguments, string $message): void
    {
        $this->files['kaputt.json'] = '{"reason":';
        $this->files['liste.json'] = '[1, 2]';

        self::assertSame(2, $this->plan(...$arguments));

        self::assertSame([], $this->runner->calls);
        self::assertStringStartsWith($message, $this->output);
        self::assertStringEndsWith(ProdPlanCommand::USAGE . "\n", $this->output);
    }

    public function testServerRejectionIsReported(): void
    {
        $this->runner->captures[self::CALL] = new CommandResult(1, 'Einstellung users ist nicht änderbar.');

        self::assertSame(1, $this->plan('plan.json'));

        self::assertSame(
            "Abbruch: Wartung auf dem Server schlug fehl: Einstellung users ist nicht änderbar.\n",
            $this->output,
        );
    }

    public function testBrokenAnswerIsReported(): void
    {
        $this->runner->captures[self::CALL] = new CommandResult(0, 'PHP Warning');

        self::assertSame(1, $this->plan('plan.json'));

        self::assertSame("Abbruch: Der Server hat kein gültiges JSON geliefert.\n", $this->output);
    }

    public function testAnswerWithoutPlanShowsPlaceholders(): void
    {
        $this->runner->captures[self::CALL] = new CommandResult(0, '{}');

        self::assertSame(0, $this->plan('plan.json'));

        self::assertStringEndsWith("bin/prod-write ?\n", $this->output);
    }
}
