<?php

declare(strict_types=1);

namespace Gradmesser\Calendar;

use InvalidArgumentException;

/**
 * Richtwert für die Ablesezeit, Standard 17:00 (SPEC 5.1).
 *
 * Er ist nur eine Orientierung: Gespeichert wird immer die echte Ablesezeit.
 */
final class TargetTime
{
    public const DEFAULT = '17:00';

    private function __construct(public readonly int $hour, public readonly int $minute)
    {
    }

    public static function fromString(string $time): self
    {
        if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $time, $matches) !== 1) {
            throw new InvalidArgumentException('Ungültiger Richtwert: ' . $time);
        }

        return new self((int) $matches[1], (int) $matches[2]);
    }

    public function toString(): string
    {
        return sprintf('%02d:%02d', $this->hour, $this->minute);
    }
}
