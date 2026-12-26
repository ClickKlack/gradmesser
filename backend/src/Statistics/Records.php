<?php

declare(strict_types=1);

namespace Gradmesser\Statistics;

/**
 * Rekorde (SPEC 7.3, A10): wärmste und kälteste Werte je Messgröße, größte
 * Spanne und größte Sprünge zwischen zwei aufeinanderfolgenden Stichtagen.
 * Einzelwerte zählen alle, auch aus dem laufenden Jahr; ausgenommen sind nur
 * Jahresranglisten (SPEC 7.1).
 */
final class Records
{
    public const TOP = 10;

    /**
     * @return array<string, mixed>
     */
    public static function build(ReadingSeries $all, ?int $month): array
    {
        $series = $month === null ? $all : $all->forCalendarMonth($month);
        $fields = [];
        foreach (Fields::ALL as $field) {
            $entries = self::values($series, $field);
            $fields[$field] = [
                'n' => count($entries),
                'warm' => self::top($entries, true),
                'cold' => self::top($entries, false),
            ];
        }
        $ranges = self::ranges($series);
        $jumps = self::jumps($all, $month);

        return [
            'month' => $month,
            'fields' => $fields,
            'range' => ['n' => count($ranges), 'largest' => self::top($ranges, true)],
            'jumps' => [
                'n' => count($jumps),
                'rises' => self::top(array_values(array_filter(
                    $jumps,
                    static fn (array $jump): bool => $jump['value_tenths'] > 0,
                )), true),
                'drops' => self::top(array_values(array_filter(
                    $jumps,
                    static fn (array $jump): bool => $jump['value_tenths'] < 0,
                )), false),
            ],
        ];
    }

    /**
     * Rangliste mit dem Rang direkt im Eintrag, wie die Schnittstelle ihn liefert.
     *
     * @template T of array{value_tenths: int, reading_date: string}
     * @param list<T> $entries
     * @return list<array<string, int|string>>
     */
    private static function top(array $entries, bool $highest): array
    {
        return array_map(
            static fn (array $ranked): array => ['rank' => $ranked['rank'], ...$ranked['entry']],
            Ranking::top($entries, $highest, self::TOP),
        );
    }

    /**
     * @param 'current'|'min'|'max' $field
     * @return list<array{value_tenths: int, reading_date: string}>
     */
    private static function values(ReadingSeries $series, string $field): array
    {
        $entries = [];
        foreach ($series->readings as $reading) {
            $value = $reading->values->get($field);
            if ($value !== null) {
                $entries[] = ['value_tenths' => $value, 'reading_date' => $reading->readingDate];
            }
        }

        return $entries;
    }

    /**
     * Spanne = HT − NT (SPEC 7.1), nur wenn beide Werte da sind.
     *
     * @return list<array{value_tenths: int, reading_date: string, min_tenths: int, max_tenths: int}>
     */
    private static function ranges(ReadingSeries $series): array
    {
        $entries = [];
        foreach ($series->readings as $reading) {
            $min = $reading->values->minTenths;
            $max = $reading->values->maxTenths;
            if ($min !== null && $max !== null) {
                $entries[] = [
                    'value_tenths' => $max - $min,
                    'reading_date' => $reading->readingDate,
                    'min_tenths' => $min,
                    'max_tenths' => $max,
                ];
            }
        }

        return $entries;
    }

    /**
     * Änderung des Stichtagswerts zum vorigen Stichtag. Fehlt der vorige Stichtag,
     * gibt es keinen Sprung: über eine Lücke hinweg wäre er nicht vergleichbar.
     * Mit Monat zählt der Stichtag, an dem der Sprung ankommt.
     *
     * @return list<array{value_tenths: int, reading_date: string, from_date: string,
     *     from_tenths: int, to_tenths: int}>
     */
    private static function jumps(ReadingSeries $all, ?int $month): array
    {
        $entries = [];
        $previous = null;
        foreach ($all->readings as $reading) {
            $from = $previous?->values->currentTenths;
            $to = $reading->values->currentTenths;
            if (
                $previous !== null && $from !== null && $to !== null
                && SlotIndex::of($reading) - SlotIndex::of($previous) === 1
                && ($month === null || $reading->month === $month)
            ) {
                $entries[] = [
                    'value_tenths' => $to - $from,
                    'reading_date' => $reading->readingDate,
                    'from_date' => $previous->readingDate,
                    'from_tenths' => $from,
                    'to_tenths' => $to,
                ];
            }
            $previous = $reading;
        }

        return $entries;
    }
}
