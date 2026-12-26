<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Tooling;

use Gradmesser\Tooling\CommandResult;
use Gradmesser\Tooling\CommandRunner;

/**
 * Ersetzt Git und andere Befehle durch feste Antworten und merkt sich jeden Aufruf.
 */
final class FakeCommandRunner implements CommandRunner
{
    /** @var list<string> */
    public array $calls = [];

    /**
     * @param array<string, CommandResult> $captureResults Befehl als Text => Ergebnis
     * @param array<string, int> $streamResults Befehl als Text => Rückgabewert
     */
    public function __construct(
        public array $captureResults = [],
        public array $streamResults = [],
    ) {
    }

    public function capture(array $command): CommandResult
    {
        $key = implode(' ', $command);
        $this->calls[] = $key;

        return $this->captureResults[$key] ?? new CommandResult(1, '');
    }

    public function stream(array $command): int
    {
        $key = implode(' ', $command);
        $this->calls[] = $key;

        return $this->streamResults[$key] ?? 0;
    }
}
