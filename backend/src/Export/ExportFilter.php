<?php

declare(strict_types=1);

namespace Gradmesser\Export;

use Gradmesser\Statistics\Fields;
use Gradmesser\Statistics\StatisticsService;

/**
 * Filter der Datenexporte (SPEC 8): ganze Jahre von bis und die gewählten Messgrößen.
 */
final readonly class ExportFilter
{
    /**
     * @param list<'current'|'min'|'max'> $fields in der festen Reihenfolge von Fields::ALL
     */
    public function __construct(
        public int $fromYear,
        public int $toYear,
        public array $fields,
    ) {
    }

    /**
     * Liest ?from=&to=&fields=current,min aus der Anfrage. Ohne Angabe gelten alle
     * Jahre bis heute und alle Messgrößen.
     *
     * @param array<mixed> $query
     */
    public static function parse(array $query, int $currentYear): ?self
    {
        $from = self::year($query['from'] ?? null, StatisticsService::FIRST_YEAR, $currentYear);
        $to = self::year($query['to'] ?? null, $currentYear, $currentYear);
        $fields = self::fields($query['fields'] ?? null);
        if ($from === null || $to === null || $from > $to || $fields === null) {
            return null;
        }

        return new self($from, $to, $fields);
    }

    public function firstDate(): string
    {
        return sprintf('%04d-01-01', $this->fromYear);
    }

    public function lastDate(): string
    {
        return sprintf('%04d-12-31', $this->toYear);
    }

    /** Für Dateinamen: „1979-2026“ oder bei einem Jahr nur „2026“. */
    public function yearSpan(): string
    {
        return $this->fromYear === $this->toYear
            ? (string) $this->fromYear
            : $this->fromYear . '-' . $this->toYear;
    }

    private static function year(mixed $value, int $default, int $currentYear): ?int
    {
        if ($value === null) {
            return $default;
        }
        if (!is_string($value) || preg_match('/^\d{4}$/', $value) !== 1) {
            return null;
        }
        $year = (int) $value;

        return $year >= StatisticsService::FIRST_YEAR && $year <= $currentYear ? $year : null;
    }

    /**
     * @return list<'current'|'min'|'max'>|null
     */
    private static function fields(mixed $value): ?array
    {
        if ($value === null) {
            return Fields::ALL;
        }
        if (!is_string($value) || $value === '') {
            return null;
        }
        $chosen = explode(',', $value);
        foreach ($chosen as $field) {
            if (!in_array($field, Fields::ALL, true)) {
                return null;
            }
        }

        // Feste Reihenfolge, doppelte Angaben fallen weg.
        return array_values(array_filter(
            Fields::ALL,
            static fn (string $field): bool => in_array($field, $chosen, true),
        ));
    }
}
