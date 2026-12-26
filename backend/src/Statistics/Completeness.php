<?php

declare(strict_types=1);

namespace Gradmesser\Statistics;

/**
 * Ab wie vielen Werten ein Jahr oder Monat belastbar ist (SPEC 7.1 und 7.6).
 * Unvollständige erscheinen ausgegraut und zählen nicht für Trend, Ranglisten
 * und Hervorhebung.
 */
final readonly class Completeness
{
    /** 58 von 72 Stichtagen, also 80 %. */
    public const DEFAULT_YEAR_THRESHOLD = 58;
    public const MONTH_THRESHOLD = 3;

    public function __construct(public int $yearThreshold = self::DEFAULT_YEAR_THRESHOLD)
    {
        if ($yearThreshold < 1 || $yearThreshold > 72) {
            throw new \InvalidArgumentException('Schwellwert außerhalb von 1 bis 72: ' . $yearThreshold);
        }
    }

    public function isYearReliable(int $count): bool
    {
        return $count >= $this->yearThreshold;
    }

    public function isMonthReliable(int $count): bool
    {
        return $count >= self::MONTH_THRESHOLD;
    }
}
