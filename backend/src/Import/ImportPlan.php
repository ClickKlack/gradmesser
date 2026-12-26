<?php

declare(strict_types=1);

namespace Gradmesser\Import;

use Gradmesser\Calendar\ReadingDate;
use Gradmesser\Repository\StoredReading;

/**
 * Ergebnis der Vorschau: was der Import schreiben würde und was er auslässt.
 */
final class ImportPlan
{
    /**
     * @param list<ImportedReading> $readings alle Ablesungen der Datei, mit Uhrzeiten
     * @param list<ImportedReading> $inserts
     * @param list<ImportedReading> $updates bisher importierte Werte, die sich in der Datei geändert haben
     * @param list<array{ImportedReading, StoredReading}> $deviations in der App erfasste oder geänderte
     *     Werte, die von der Datei abweichen und deshalb bleiben
     * @param list<string> $timesWithoutReading Stichtage aus der Uhrzeiten-Datei ohne Ablesung
     * @param list<ReadingDate> $gaps Stichtage ohne Ablesung zwischen der ersten und letzten
     */
    public function __construct(
        public readonly array $readings,
        public readonly array $inserts,
        public readonly array $updates,
        public readonly int $unchanged,
        public readonly array $deviations,
        public readonly array $timesWithoutReading,
        public readonly array $gaps,
    ) {
    }

    /**
     * @return array{current: int, min: int, max: int}
     */
    public function valueCounts(): array
    {
        $counts = ['current' => 0, 'min' => 0, 'max' => 0];
        foreach ($this->readings as $reading) {
            $counts['current'] += $reading->currentTenths !== null ? 1 : 0;
            $counts['min'] += $reading->minTenths !== null ? 1 : 0;
            $counts['max'] += $reading->maxTenths !== null ? 1 : 0;
        }

        return $counts;
    }

    public function totalValues(): int
    {
        return array_sum($this->valueCounts());
    }

    public function completeCount(): int
    {
        return count(array_filter(
            $this->readings,
            static fn (ImportedReading $reading): bool => $reading->valueCount() === 3
        ));
    }

    public function incompleteCount(): int
    {
        return count($this->readings) - $this->completeCount();
    }

    public function withTimeCount(): int
    {
        return count(array_filter(
            $this->readings,
            static fn (ImportedReading $reading): bool => $reading->readingTime !== null
        ));
    }

    public function hasChanges(): bool
    {
        return $this->inserts !== [] || $this->updates !== [];
    }
}
