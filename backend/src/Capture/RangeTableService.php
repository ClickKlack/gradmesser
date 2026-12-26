<?php

declare(strict_types=1);

namespace Gradmesser\Capture;

use Gradmesser\Plausibility\KnownRange;
use Gradmesser\Repository\ReadingRepository;

/**
 * Bisherige Spannen aller 72 Stichtage, damit die App die 5-Grad-Regel auch ohne
 * Netz prüfen kann (SPEC 5.3 und 5.6).
 */
final class RangeTableService
{
    public function __construct(private readonly ReadingRepository $readings)
    {
    }

    /**
     * @return list<array{month: int, slot: int, current: ?array{int, int}, min: ?array{int, int},
     *     max: ?array{int, int}}>
     */
    public function ranges(): array
    {
        $ranges = [];
        foreach ($this->readings->findValuesBySlot() as $key => $values) {
            [$month, $slot] = array_map('intval', explode('-', (string) $key));
            $range = KnownRange::from($values);
            $ranges[] = [
                'month' => $month,
                'slot' => $slot,
                'current' => $range->of('current'),
                'min' => $range->of('min'),
                'max' => $range->of('max'),
            ];
        }

        return $ranges;
    }
}
