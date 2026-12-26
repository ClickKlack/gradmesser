<?php

declare(strict_types=1);

namespace Gradmesser\Statistics;

/**
 * Meteorologische Jahreszeiten und Frostwinter (SPEC 7.2 und 7.3).
 */
final class Season
{
    public const WINTER = 'winter';
    public const SPRING = 'spring';
    public const SUMMER = 'summer';
    public const AUTUMN = 'autumn';

    /**
     * Jahreszeit und das Jahr, dem sie zugerechnet wird: Der Winter 2026 umfasst
     * Dezember 2025 bis Februar 2026.
     *
     * @return array{season: string, year: int}
     */
    public static function of(int $year, int $month): array
    {
        if ($month < 1 || $month > 12) {
            throw new \InvalidArgumentException('Ungültiger Monat: ' . $month);
        }

        return match (true) {
            $month === 12 => ['season' => self::WINTER, 'year' => $year + 1],
            $month <= 2 => ['season' => self::WINTER, 'year' => $year],
            $month <= 5 => ['season' => self::SPRING, 'year' => $year],
            $month <= 8 => ['season' => self::SUMMER, 'year' => $year],
            default => ['season' => self::AUTUMN, 'year' => $year],
        };
    }

    /**
     * Frostwinter vom 1. Juli bis 30. Juni, benannt nach dem Startjahr: Der März 2026
     * gehört zum Winter 2025/26.
     */
    public static function frostWinterStart(int $year, int $month): int
    {
        if ($month < 1 || $month > 12) {
            throw new \InvalidArgumentException('Ungültiger Monat: ' . $month);
        }

        return $month >= 7 ? $year : $year - 1;
    }
}
