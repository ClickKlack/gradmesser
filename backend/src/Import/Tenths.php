<?php

declare(strict_types=1);

namespace Gradmesser\Import;

/**
 * Umrechnung von Grad in ganze Zehntelgrad.
 */
final class Tenths
{
    public const MIN = -400;
    public const MAX = 600;

    /**
     * Rundet statt abzuschneiden (SPEC 10.2): Ein Wert, den Excel als
     * 2,29999999 gespeichert hat, muss 23 ergeben und nicht 22.
     */
    public static function fromDegrees(int|float $degrees): int
    {
        $tenths = (int) round($degrees * 10);

        // -0,0 wird sonst zu einer „negativen Null“, die es als Ganzzahl nicht gibt.
        return $tenths === 0 ? 0 : $tenths;
    }

    public static function isInRange(int $tenths): bool
    {
        return $tenths >= self::MIN && $tenths <= self::MAX;
    }
}
