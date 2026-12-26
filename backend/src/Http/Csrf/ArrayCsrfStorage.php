<?php

declare(strict_types=1);

namespace Gradmesser\Http\Csrf;

/**
 * Ablage im Speicher eines Prozesses. Für Tests und Kommandozeile.
 */
final class ArrayCsrfStorage implements CsrfStorage
{
    /** @var array<mixed> */
    private array $tokens = [];

    public function &tokens(): array
    {
        return $this->tokens;
    }
}
