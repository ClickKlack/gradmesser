<?php

declare(strict_types=1);

namespace Gradmesser\Statistics;

use Gradmesser\Capture\ReadingValues;

/**
 * Eine Ablesung mit ihrer Lage im Kalender. Vergleiche über Jahre laufen über
 * (month, slot), nie über das Datum (SPEC 4).
 */
final readonly class SlotReading
{
    public function __construct(
        public string $readingDate,
        public int $year,
        public int $month,
        public int $slot,
        public ReadingValues $values,
    ) {
    }
}
