<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Tooling;

use Gradmesser\Tooling\ProcessCommandRunner;
use PHPUnit\Framework\TestCase;

final class ProcessCommandRunnerTest extends TestCase
{
    public function testCapturesOutputAndExitCode(): void
    {
        $result = (new ProcessCommandRunner(sys_get_temp_dir()))
            ->capture([PHP_BINARY, '-r', 'echo getcwd(); fwrite(STDERR, "ignoriert"); exit(3);']);

        self::assertSame(3, $result->exitCode);
        self::assertFalse($result->succeeded());
        self::assertSame(realpath(sys_get_temp_dir()), realpath($result->output));
    }

    public function testArgumentsAreNotInterpretedByShell(): void
    {
        $result = (new ProcessCommandRunner(sys_get_temp_dir()))
            ->capture([PHP_BINARY, '-r', 'echo $argv[1];', '$(echo unsicher); ls']);

        self::assertTrue($result->succeeded());
        self::assertSame('$(echo unsicher); ls', $result->output);
    }

    public function testStreamReturnsExitCode(): void
    {
        self::assertSame(4, (new ProcessCommandRunner(sys_get_temp_dir()))->stream([PHP_BINARY, '-r', 'exit(4);']));
    }

    public function testStreamedOutputKeepsItsOrderInARedirectedFile(): void
    {
        // PHP zählt in STDOUT nur die eigenen Bytes und setzt den Dateizeiger beim
        // Weiterreichen an einen Unterprozess darauf zurück. Ab dem zweiten
        // Unterprozess überschrieb so die Ausgabe von bin/deploy sich selbst.
        $file = tempnam(sys_get_temp_dir(), 'stream');
        self::assertIsString($file);
        $autoload = var_export(dirname(__DIR__, 4) . '/vendor/autoload.php', true);
        $child = static fn (string $text): string => var_export([PHP_BINARY, '-r', "echo '{$text}', PHP_EOL;"], true);
        $script = "require {$autoload};"
            . '$runner = new Gradmesser\\Tooling\\ProcessCommandRunner(sys_get_temp_dir());'
            . 'fwrite(STDOUT, "vorher\n");'
            . '$runner->stream(' . $child('kind eins') . ');'
            . 'fwrite(STDOUT, "mitte\n");'
            . '$runner->stream(' . $child('kind zwei') . ');'
            . 'fwrite(STDOUT, "nachher\n");';
        $process = proc_open([PHP_BINARY, '-r', $script], [1 => ['file', $file, 'w']], $pipes);
        self::assertNotFalse($process);
        proc_close($process);

        self::assertSame("vorher\nkind eins\nmitte\nkind zwei\nnachher\n", file_get_contents($file));
        unlink($file);
    }
}
