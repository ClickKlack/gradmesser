<?php

declare(strict_types=1);

namespace Gradmesser\Repository;

use Gradmesser\Capture\ReadingValues;

/**
 * Gespeicherter Stand einer Ablesung.
 */
final class StoredReading
{
    public function __construct(
        public readonly int $id,
        public readonly string $readingDate,
        public readonly string $source,
        public readonly int $version,
        public readonly ?int $currentTenths,
        public readonly ?int $minTenths,
        public readonly ?int $maxTenths,
        public readonly ?string $readingTime,
        public readonly ?string $readOn = null,
        /** Bemerkung, etwa aus der Excel-Liste. */
        public readonly ?string $note = null,
    ) {
    }

    /**
     * In der App erfasst oder dort geändert: Ein erneuter Import darf das nie überschreiben (SPEC 10.2).
     */
    public function isProtectedFromImport(): bool
    {
        return $this->source !== 'import' || $this->version > 1;
    }

    public function values(): ReadingValues
    {
        return new ReadingValues($this->currentTenths, $this->minTenths, $this->maxTenths);
    }

    /**
     * Form für Schnittstelle und Historie.
     *
     * @return array{reading_date: string, read_on: ?string, reading_time: ?string, current_tenths: ?int,
     *     min_tenths: ?int, max_tenths: ?int, version: int}
     */
    public function toArray(): array
    {
        return [
            'reading_date' => $this->readingDate,
            'read_on' => $this->readOn,
            'reading_time' => $this->readingTime,
            'current_tenths' => $this->currentTenths,
            'min_tenths' => $this->minTenths,
            'max_tenths' => $this->maxTenths,
            'version' => $this->version,
        ];
    }
}
