<?php

declare(strict_types=1);

namespace Gradmesser\Statistics;

/**
 * Abweichungen vom Referenzzeitraum nach SPEC 7.2: Jeder Wert wird mit dem Mittel
 * desselben (month, slot) verglichen. Das Mittel der Slot-Abweichungen verzerrt
 * nicht, wenn in einem Monat oder Jahr einzelne Stichtage fehlen.
 */
final readonly class Anomaly
{
    /**
     * @param array<string, array<string, float>> $means je Messgröße: "month-slot" => Mittel
     */
    private function __construct(private array $means)
    {
    }

    public static function from(ReadingSeries $all, ReferencePeriod $period): self
    {
        $grouped = [];
        foreach ($all->forReferencePeriod($period)->readings as $reading) {
            foreach (Fields::ALL as $field) {
                $value = $reading->values->get($field);
                if ($value !== null) {
                    $grouped[$field][self::key($reading->month, $reading->slot)][] = $value;
                }
            }
        }
        $means = [];
        foreach ($grouped as $field => $slots) {
            foreach ($slots as $key => $values) {
                $means[$field][$key] = (float) Descriptive::mean($values);
            }
        }

        return new self($means);
    }

    /**
     * Mittel des Stichtags im Referenzzeitraum, „üblich“.
     *
     * @param 'current'|'min'|'max' $field
     */
    public function referenceMean(string $field, int $month, int $slot): ?float
    {
        return $this->means[$field][self::key($month, $slot)] ?? null;
    }

    /**
     * Mittel der Slot-Abweichungen; Werte ohne Referenz zählen nicht.
     *
     * @param 'current'|'min'|'max' $field
     */
    public function meanAnomaly(ReadingSeries $selection, string $field): ?float
    {
        $anomalies = [];
        foreach ($selection->readings as $reading) {
            $value = $reading->values->get($field);
            $mean = $this->referenceMean($field, $reading->month, $reading->slot);
            if ($value !== null && $mean !== null) {
                $anomalies[] = $value - $mean;
            }
        }

        return $anomalies === [] ? null : array_sum($anomalies) / count($anomalies);
    }

    private static function key(int $month, int $slot): string
    {
        return $month . '-' . $slot;
    }
}
