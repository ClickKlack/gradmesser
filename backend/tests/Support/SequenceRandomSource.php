<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Support;

use Gradmesser\Security\RandomSource;

/**
 * Vorhersagbarer Zufall für Tests. Ziffern kommen aus einer vorgegebenen Folge,
 * Bytes sind je Aufruf verschieden, damit Tokens eindeutig bleiben.
 */
final class SequenceRandomSource implements RandomSource
{
    private int $digitIndex = 0;
    private int $bytesCalls = 0;

    /**
     * @param list<int> $digits wird zyklisch wiederholt
     */
    public function __construct(private array $digits = [1, 2, 3, 4, 5, 6, 7, 8])
    {
    }

    /**
     * @param list<int> $digits
     */
    public function useDigits(array $digits): void
    {
        $this->digits = $digits;
        $this->digitIndex = 0;
    }

    public function bytes(int $length): string
    {
        $this->bytesCalls++;

        return substr(str_repeat(pack('N', $this->bytesCalls), (int) ceil($length / 4)), 0, $length);
    }

    public function int(int $min, int $max): int
    {
        $value = $this->digits[$this->digitIndex % count($this->digits)];
        $this->digitIndex++;

        return max($min, min($max, $value));
    }
}
