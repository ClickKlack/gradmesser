<?php

declare(strict_types=1);

namespace Gradmesser\Repository;

/**
 * Gespeicherter Stand einer Ablesung, so weit der Import ihn braucht.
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
    ) {
    }

    /**
     * In der App erfasst oder dort geändert: Ein erneuter Import darf das nie überschreiben (SPEC 10.2).
     */
    public function isProtectedFromImport(): bool
    {
        return $this->source !== 'import' || $this->version > 1;
    }
}
