<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Deploy;

use Closure;
use Gradmesser\Tooling\CommandResult;
use Gradmesser\Tooling\CommandRunner;

/**
 * Ersetzt Git, rsync, ssh und die Bauwerkzeuge. Antworten werden über den Anfang
 * des Befehls gefunden, der längste passende gewinnt; jeder Aufruf wird notiert.
 */
final class ScriptedRunner implements CommandRunner
{
    /** @var list<string> */
    public array $calls = [];

    /**
     * @param array<string, CommandResult|Closure(list<string>): CommandResult> $captures
     * @param array<string, int> $streams
     */
    public function __construct(
        public array $captures = [],
        public array $streams = [],
    ) {
    }

    public function capture(array $command): CommandResult
    {
        $key = implode(' ', $command);
        $this->calls[] = $key;
        $answer = self::lookup($this->captures, $key) ?? new CommandResult(1, '');

        return $answer instanceof Closure ? $answer($command) : $answer;
    }

    public function stream(array $command): int
    {
        $key = implode(' ', $command);
        $this->calls[] = $key;

        return self::lookup($this->streams, $key) ?? 0;
    }

    /**
     * Aufrufe, die mit $prefix beginnen.
     *
     * @return list<string>
     */
    public function callsStartingWith(string $prefix): array
    {
        return array_values(array_filter(
            $this->calls,
            static fn (string $call): bool => str_starts_with($call, $prefix),
        ));
    }

    /**
     * @template T
     * @param array<string, T> $answers
     * @return T|null
     */
    private static function lookup(array $answers, string $key): mixed
    {
        $best = null;
        foreach (array_keys($answers) as $prefix) {
            if (str_starts_with($key, $prefix) && ($best === null || strlen($prefix) > strlen($best))) {
                $best = $prefix;
            }
        }

        return $best === null ? null : $answers[$best];
    }
}
