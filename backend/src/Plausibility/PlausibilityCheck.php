<?php

declare(strict_types=1);

namespace Gradmesser\Plausibility;

use Gradmesser\Capture\ReadingValues;

/**
 * Fängt Tippfehler ab, hinterfragt aber keine Werte (SPEC 5.3 und 14).
 *
 * Außer der festen Grenze von −40 bis +60 °C blockiert nichts: Nach „Stimmt so“
 * wird gespeichert. Dieselben Regeln prüft auch die Oberfläche.
 */
final class PlausibilityCheck
{
    public const LOWEST_TENTHS = -400;
    public const HIGHEST_TENTHS = 600;
    /** Mehr als 5 °C außerhalb der bisherigen Spanne fällt auf. */
    public const RANGE_MARGIN_TENTHS = 50;

    public static function isStorable(ReadingValues $values): bool
    {
        foreach (ReadingValues::FIELDS as $field) {
            $value = $values->get($field);
            if ($value !== null && ($value < self::LOWEST_TENTHS || $value > self::HIGHEST_TENTHS)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return list<Warning>
     */
    public static function check(ReadingValues $values, KnownRange $range): array
    {
        return [...self::relations($values), ...self::outsideRange($values, $range)];
    }

    /**
     * @return list<Warning>
     */
    private static function relations(ReadingValues $values): array
    {
        [$current, $min, $max] = [$values->currentTenths, $values->minTenths, $values->maxTenths];
        $warnings = [];
        if ($current !== null && $max !== null && $current > $max) {
            $warnings[] = new Warning(Warning::CURRENT_ABOVE_MAX);
        }
        if ($current !== null && $min !== null && $current < $min) {
            $warnings[] = new Warning(Warning::CURRENT_BELOW_MIN);
        }
        if ($min !== null && $max !== null && $min > $max) {
            $warnings[] = new Warning(Warning::MIN_ABOVE_MAX);
        }

        return $warnings;
    }

    /**
     * @return list<Warning>
     */
    private static function outsideRange(ReadingValues $values, KnownRange $range): array
    {
        $warnings = [];
        foreach (ReadingValues::FIELDS as $field) {
            $value = $values->get($field);
            $limits = $range->of($field);
            if ($value === null || $limits === null) {
                continue;
            }
            [$low, $high] = $limits;
            if ($value > $high + self::RANGE_MARGIN_TENTHS) {
                $warnings[] = new Warning(Warning::ABOVE_KNOWN_RANGE, $field, $high);
            } elseif ($value < $low - self::RANGE_MARGIN_TENTHS) {
                $warnings[] = new Warning(Warning::BELOW_KNOWN_RANGE, $field, $low);
            }
        }

        return $warnings;
    }
}
