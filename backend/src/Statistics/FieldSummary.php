<?php

declare(strict_types=1);

namespace Gradmesser\Statistics;

/**
 * Grundkennzahlen einer Messgröße samt Anzahl der Werte, auf denen sie beruhen (SPEC 7.1).
 */
final readonly class FieldSummary
{
    public function __construct(
        public int $n,
        public ?float $meanTenths,
        public ?float $medianTenths,
        public ?int $minTenths,
        public ?int $maxTenths,
    ) {
    }

    /**
     * @param list<int> $values
     */
    public static function of(array $values): self
    {
        return new self(
            count($values),
            Descriptive::mean($values),
            Descriptive::median($values),
            Descriptive::min($values),
            Descriptive::max($values),
        );
    }

    /**
     * @return array{n: int, mean_tenths: ?float, median_tenths: ?float, min_tenths: ?int, max_tenths: ?int}
     */
    public function toArray(): array
    {
        return [
            'n' => $this->n,
            'mean_tenths' => $this->meanTenths,
            'median_tenths' => $this->medianTenths,
            'min_tenths' => $this->minTenths,
            'max_tenths' => $this->maxTenths,
        ];
    }
}
