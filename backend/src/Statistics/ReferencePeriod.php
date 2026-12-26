<?php

declare(strict_types=1);

namespace Gradmesser\Statistics;

/**
 * Referenzzeitraum für „üblich“ und Abweichungen, Standard 1996 bis 2025 (SPEC 7.1):
 * 30 Jahre, vollständig nach dem Thermometerwechsel.
 */
final readonly class ReferencePeriod
{
    public const DEFAULT_START = 1996;
    public const DEFAULT_END = 2025;

    public function __construct(public int $startYear, public int $endYear)
    {
    }

    public static function default(): self
    {
        return new self(self::DEFAULT_START, self::DEFAULT_END);
    }

    public function contains(int $year): bool
    {
        return $year >= $this->startYear && $year <= $this->endYear;
    }
}
