<?php

declare(strict_types=1);

namespace Gradmesser\Import;

use Gradmesser\Calendar\ReadingDate;

/**
 * Eine Ablesung aus der Excel-Liste, gegebenenfalls mit Uhrzeit vom Zettel.
 */
final class ImportedReading
{
    public function __construct(
        public readonly ReadingDate $readingDate,
        public readonly ?int $currentTenths,
        public readonly ?int $minTenths,
        public readonly ?int $maxTenths,
        public readonly ?string $readingTime = null,
    ) {
    }

    public function withReadingTime(?string $readingTime): self
    {
        return new self($this->readingDate, $this->currentTenths, $this->minTenths, $this->maxTenths, $readingTime);
    }

    public function valueCount(): int
    {
        return count(array_filter(
            [$this->currentTenths, $this->minTenths, $this->maxTenths],
            static fn (?int $value): bool => $value !== null
        ));
    }

    public function date(): string
    {
        return $this->readingDate->toDateString();
    }
}
