<?php

declare(strict_types=1);

namespace Gradmesser\Tooling;

use RuntimeException;

/**
 * Echte Ausführung über proc_open, ohne Shell, damit keine Argumente
 * versehentlich als Shell-Code gelesen werden.
 */
final class ProcessCommandRunner implements CommandRunner
{
    public function __construct(private readonly string $workingDirectory)
    {
    }

    public function capture(array $command): CommandResult
    {
        $pipes = [];
        $process = proc_open(
            $command,
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $this->workingDirectory,
        );
        if ($process === false) {
            throw new RuntimeException('Befehl ließ sich nicht starten: ' . $command[0]);
        }
        fclose($pipes[0]);
        $output = (string) stream_get_contents($pipes[1]);
        stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return new CommandResult(proc_close($process), $output);
    }

    public function stream(array $command): int
    {
        $pipes = [];
        $process = proc_open($command, [0 => STDIN, 1 => STDOUT, 2 => STDERR], $pipes, $this->workingDirectory);
        if ($process === false) {
            throw new RuntimeException('Befehl ließ sich nicht starten: ' . $command[0]);
        }

        return proc_close($process);
    }
}
