<?php

declare(strict_types=1);

namespace Gradmesser\Statistics;

use Gradmesser\Calendar\ReadingDate;

/**
 * Laufende Nummer eines Stichtags über alle Jahre. Zwei Stichtage folgen
 * aufeinander, wenn ihre Nummern sich um genau 1 unterscheiden, auch über
 * Monats- und Jahreswechsel.
 */
final class SlotIndex
{
    private const SLOTS_PER_YEAR = 12 * ReadingDate::LAST_SLOT;

    public static function of(SlotReading $reading): int
    {
        return $reading->year * self::SLOTS_PER_YEAR + ($reading->month - 1) * ReadingDate::LAST_SLOT
            + $reading->slot - 1;
    }
}
