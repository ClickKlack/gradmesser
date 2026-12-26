<?php

declare(strict_types=1);

namespace Gradmesser\Security;

/**
 * Kryptografisch sicherer Zufall. Als Abhängigkeit, damit Tests feste Werte nutzen können.
 */
interface RandomSource
{
    public function bytes(int $length): string;

    public function int(int $min, int $max): int;
}
