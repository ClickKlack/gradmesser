<?php

declare(strict_types=1);

namespace Gradmesser\Push;

/** Ergebnis mit Grund, damit der Admin einen Fehler nachvollziehen kann. */
final readonly class PushOutcome
{
    public function __construct(
        public PushResult $result,
        public string $reason = '',
    ) {
    }
}
