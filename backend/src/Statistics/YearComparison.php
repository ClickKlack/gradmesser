<?php

declare(strict_types=1);

namespace Gradmesser\Statistics;

use Gradmesser\Calendar\ReadingDate;

/**
 * Jahre vergleichen, A4 (SPEC 7.3): Monatsmittel von 2 bis 5 Jahren und die
 * Differenz jedes Jahres zum zuerst gewählten. Die Zeile „Jahr“ geht über alle
 * Einzelwerte, wie in den Zahlentabellen.
 */
final class YearComparison
{
    public const MIN_YEARS = 2;
    public const MAX_YEARS = 5;

    /**
     * @param list<int> $years in der gewählten Reihenfolge, das erste ist die Basis
     * @return array<string, mixed>
     */
    public static function build(
        array $years,
        ReadingSeries $all,
        ReferencePeriod $period,
        Completeness $completeness,
        string $today,
    ): array {
        $reference = $all->forReferencePeriod($period);
        $fields = [];
        foreach (Fields::ALL as $field) {
            $months = [];
            for ($month = 1; $month <= 12; $month++) {
                $months[] = [
                    'month' => $month,
                    'reference_mean_tenths' => $reference->forCalendarMonth($month)->summary($field)->meanTenths,
                    'years' => self::cells($years, static fn (int $year): array => self::monthCell(
                        $all->forMonth($year, $month),
                        $field,
                        $completeness->isMonthReliable(...),
                        ReadingDate::fromSlot($year, $month, ReadingDate::LAST_SLOT)->toDateString() >= $today,
                    )),
                ];
            }
            $fields[$field] = [
                'months' => $months,
                'year' => self::cells($years, static fn (int $year): array => self::monthCell(
                    $all->forYear($year),
                    $field,
                    $completeness->isYearReliable(...),
                    $year >= (int) substr($today, 0, 4),
                )),
            ];
        }

        return [
            'years' => $years,
            'reference_period' => ['start_year' => $period->startYear, 'end_year' => $period->endYear],
            ...$fields,
        ];
    }

    /**
     * Werte je Jahr mit der Differenz zur Basis, dem ersten Jahr.
     *
     * @param list<int> $years
     * @param \Closure(int): array{mean_tenths: ?float, n: int, reliable: bool, running: bool} $cell
     * @return list<array{year: int, mean_tenths: ?float, n: int, reliable: bool, running: bool,
     *     difference_tenths: ?float}>
     */
    private static function cells(array $years, \Closure $cell): array
    {
        $cells = [];
        $base = null;
        foreach ($years as $index => $year) {
            $values = $cell($year);
            if ($index === 0) {
                $base = $values['mean_tenths'];
            }
            $difference = $index === 0 || $base === null || $values['mean_tenths'] === null
                ? null
                : $values['mean_tenths'] - $base;
            $cells[] = ['year' => $year, ...$values, 'difference_tenths' => $difference];
        }

        return $cells;
    }

    /**
     * @param 'current'|'min'|'max' $field
     * @param \Closure(int): bool $reliable
     * @return array{mean_tenths: ?float, n: int, reliable: bool, running: bool}
     */
    private static function monthCell(ReadingSeries $series, string $field, \Closure $reliable, bool $running): array
    {
        $summary = $series->summary($field);

        return [
            'mean_tenths' => $summary->meanTenths,
            'n' => $summary->n,
            'reliable' => $reliable($summary->n),
            'running' => $running,
        ];
    }
}
