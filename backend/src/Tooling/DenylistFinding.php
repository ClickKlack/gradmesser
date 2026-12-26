<?php

declare(strict_types=1);

namespace Gradmesser\Tooling;

/**
 * Fundstelle eines verbotenen Begriffs. Zeile 0 bedeutet Dateiname oder Binärinhalt.
 */
final class DenylistFinding
{
    public function __construct(
        public readonly string $location,
        public readonly int $line,
        public readonly string $term,
    ) {
    }

    public function describe(): string
    {
        $place = $this->line > 0 ? $this->location . ':' . $this->line : $this->location;

        return $place . ' enthält „' . $this->term . '“';
    }
}
