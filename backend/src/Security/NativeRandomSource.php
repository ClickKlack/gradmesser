<?php

declare(strict_types=1);

namespace Gradmesser\Security;

final class NativeRandomSource implements RandomSource
{
    public function bytes(int $length): string
    {
        return random_bytes(max(1, $length));
    }

    public function int(int $min, int $max): int
    {
        return random_int($min, $max);
    }
}
