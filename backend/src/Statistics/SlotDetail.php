<?php

declare(strict_types=1);

namespace Gradmesser\Statistics;

use Gradmesser\Capture\ReadingValues;

/**
 * Kennzahlen eines Stichtags über alle Jahre für die Ansicht A1 (SPEC 7.3):
 * Vorjahr, „üblich“ im Referenzzeitraum, Rang und Rekorde je Messgröße.
 */
final class SlotDetail
{
    private const FIELDS = ['current', 'min', 'max'];

    /**
     * @param ReadingSeries $slot alle Jahre desselben (month, slot)
     * @return array<string, array{value: ?int, previous_year: ?int,
     *     reference: array{start_year: int, end_year: int, mean_tenths: ?float, median_tenths: ?float,
     *         p10_tenths: ?float, p25_tenths: ?float, p75_tenths: ?float, p90_tenths: ?float,
     *         standard_deviation_tenths: ?float, n: int},
     *     rank: ?array{warm: int, n: int}, warmest: ?array{tenths: int, years: list<int>},
     *     coldest: ?array{tenths: int, years: list<int>}}>
     */
    public static function figures(int $year, ReadingSeries $slot, ReferencePeriod $period): array
    {
        $own = self::valuesOf($slot, $year);
        $previous = self::valuesOf($slot, $year - 1);
        $reference = $slot->forReferencePeriod($period);
        $figures = [];
        foreach (self::FIELDS as $field) {
            $all = $slot->values($field);
            $value = $own?->get($field);
            $referenceValues = $reference->values($field);
            $figures[$field] = [
                'value' => $value,
                'previous_year' => $previous?->get($field),
                'reference' => [
                    'start_year' => $period->startYear,
                    'end_year' => $period->endYear,
                    'mean_tenths' => Descriptive::mean($referenceValues),
                    'median_tenths' => Descriptive::median($referenceValues),
                    'p10_tenths' => Descriptive::quantile($referenceValues, 0.1),
                    'p25_tenths' => Descriptive::quantile($referenceValues, 0.25),
                    'p75_tenths' => Descriptive::quantile($referenceValues, 0.75),
                    'p90_tenths' => Descriptive::quantile($referenceValues, 0.9),
                    'standard_deviation_tenths' => Descriptive::standardDeviation($referenceValues),
                    'n' => count($referenceValues),
                ],
                'rank' => $value === null ? null : ['warm' => Descriptive::warmRank($value, $all), 'n' => count($all)],
                'warmest' => self::extreme($slot, $field, Descriptive::max($all)),
                'coldest' => self::extreme($slot, $field, Descriptive::min($all)),
            ];
        }

        return $figures;
    }

    /**
     * Verlauf über alle Jahre, für Diagramm und Tabelle.
     *
     * @return list<array{year: int, reading_date: string, current_tenths: ?int, min_tenths: ?int,
     *     max_tenths: ?int}>
     */
    public static function years(ReadingSeries $slot): array
    {
        return array_map(static fn (SlotReading $reading): array => [
            'year' => $reading->year,
            'reading_date' => $reading->readingDate,
            'current_tenths' => $reading->values->currentTenths,
            'min_tenths' => $reading->values->minTenths,
            'max_tenths' => $reading->values->maxTenths,
        ], $slot->readings);
    }

    private static function valuesOf(ReadingSeries $slot, int $year): ?ReadingValues
    {
        foreach ($slot->readings as $reading) {
            if ($reading->year === $year) {
                return $reading->values;
            }
        }

        return null;
    }

    /**
     * Rekord samt allen Jahren mit genau diesem Wert, bei Gleichstand also mehrere.
     *
     * @param 'current'|'min'|'max' $field
     * @return ?array{tenths: int, years: list<int>}
     */
    private static function extreme(ReadingSeries $slot, string $field, ?int $tenths): ?array
    {
        if ($tenths === null) {
            return null;
        }
        $years = [];
        foreach ($slot->readings as $reading) {
            if ($reading->values->get($field) === $tenths) {
                $years[] = $reading->year;
            }
        }

        return ['tenths' => $tenths, 'years' => $years];
    }
}
