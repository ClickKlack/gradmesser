<?php

declare(strict_types=1);

namespace Gradmesser\Deploy;

/**
 * Ergebnis einer Prüfung vor dem Deployment.
 */
final class Check
{
    public function __construct(
        public readonly string $label,
        public readonly bool $passed,
        public readonly string $detail = '',
    ) {
    }

    public function line(): string
    {
        $detail = $this->detail === '' ? '' : ': ' . $this->detail;

        return ($this->passed ? '  ✓ ' : '  ✗ ') . $this->label . $detail . "\n";
    }
}
