<?php

declare(strict_types=1);

namespace Gradmesser\Statistics;

use Gradmesser\Capture\ReadingValues;

/**
 * Frost und Hitze (SPEC 7.3, A11). „Zeitraum“ statt „Tag“, weil ein Stichtag
 * mehrere Tage abdeckt (SPEC 7.2).
 */
final class FrostAndHeat
{
    /** Längste Folgen je Art. */
    public const TOP_RUNS = 5;
    public const KINDS = ['frost', 'ice', 'warm', 'hot'];
    private const WARM_TENTHS = 250;
    private const HOT_TENTHS = 300;
    /** Der Winter beginnt am 1. Juli (SPEC 7.3). */
    private const WINTER_START_MONTH = 7;

    /**
     * Ob ein Stichtag zu einer Art zählt; ohne den nötigen Wert zählt er nicht.
     */
    public static function counts(string $kind, ReadingValues $values): bool
    {
        $min = $values->minTenths;
        $max = $values->maxTenths;

        return match ($kind) {
            'frost' => $min !== null && $min < 0,
            'ice' => $max !== null && $max < 0,
            'warm' => $max !== null && $max >= self::WARM_TENTHS,
            'hot' => $max !== null && $max >= self::HOT_TENTHS,
            default => throw new \InvalidArgumentException('Unbekannte Art: ' . $kind),
        };
    }

    /**
     * @return array<string, mixed>
     */
    public static function build(ReadingSeries $all, Completeness $completeness, string $today): array
    {
        return [
            'years' => self::years($all, $completeness, (int) substr($today, 0, 4)),
            'winters' => self::winters($all, self::winterOf($today)),
            'runs' => self::runs($all),
        ];
    }

    /** Startjahr des Winters zu einem Datum: Juli 2025 bis Juni 2026 ist 2025. */
    public static function winterOf(string $date): int
    {
        $year = (int) substr($date, 0, 4);

        return (int) substr($date, 5, 2) >= self::WINTER_START_MONTH ? $year : $year - 1;
    }

    /**
     * Anzahl je Jahr, neueste zuerst. Belastbar nur, wenn NT und HT genug Werte
     * haben, denn Frost hängt am NT, die übrigen Arten am HT.
     *
     * @return list<array<string, mixed>>
     */
    private static function years(ReadingSeries $all, Completeness $completeness, int $currentYear): array
    {
        $years = array_unique(array_map(static fn (SlotReading $r): int => $r->year, $all->readings));
        rsort($years);
        $rows = [];
        foreach ($years as $year) {
            $series = $all->forYear($year);
            $row = ['year' => $year, 'readings' => count($series->readings)];
            foreach (self::KINDS as $kind) {
                $row[$kind] = self::count($series, $kind);
            }
            $row['reliable'] = $completeness->isYearReliable(count($series->values('min')))
                && $completeness->isYearReliable(count($series->values('max')));
            $row['running'] = $year === $currentYear;
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * Erster und letzter Frostzeitraum je Winter und ihre Anzahl, neueste zuerst.
     *
     * @return list<array{start_year: int, readings: int, frost: int, first_frost: ?string,
     *     last_frost: ?string, running: bool}>
     */
    private static function winters(ReadingSeries $all, int $currentWinter): array
    {
        $groups = [];
        foreach ($all->readings as $reading) {
            $groups[self::winterOf($reading->readingDate)][] = $reading;
        }
        krsort($groups);
        $rows = [];
        foreach ($groups as $startYear => $readings) {
            $frost = array_values(array_filter(
                $readings,
                static fn (SlotReading $r): bool => self::counts('frost', $r->values),
            ));
            $rows[] = [
                'start_year' => $startYear,
                'readings' => count($readings),
                'frost' => count($frost),
                'first_frost' => ($frost[0] ?? null)?->readingDate,
                'last_frost' => ($frost[count($frost) - 1] ?? null)?->readingDate,
                'running' => $startYear === $currentWinter,
            ];
        }

        return $rows;
    }

    /**
     * Längste Folgen aufeinanderfolgender Stichtage je Art. Eine Lücke beendet
     * eine Folge, weil unbekannt ist, wie es an dem Stichtag war.
     *
     * @return array<string, list<array{rank: int, start: string, end: string, length: int}>>
     */
    private static function runs(ReadingSeries $all): array
    {
        $result = [];
        foreach (self::KINDS as $kind) {
            $result[$kind] = self::longest(self::runsOf($all, $kind));
        }

        return $result;
    }

    /**
     * @return list<array{start: string, end: string, length: int}>
     */
    private static function runsOf(ReadingSeries $all, string $kind): array
    {
        $runs = [];
        $run = null;
        $previous = null;
        foreach ($all->readings as $reading) {
            $continues = $previous !== null && SlotIndex::of($reading) - SlotIndex::of($previous) === 1;
            $previous = $reading;
            if (!self::counts($kind, $reading->values)) {
                $run = self::close($runs, $run);
                continue;
            }
            if ($run !== null && $continues) {
                $run = ['start' => $run['start'], 'end' => $reading->readingDate, 'length' => $run['length'] + 1];
                continue;
            }
            self::close($runs, $run);
            $run = ['start' => $reading->readingDate, 'end' => $reading->readingDate, 'length' => 1];
        }
        self::close($runs, $run);

        return $runs;
    }

    /**
     * Legt eine laufende Folge ab und beendet sie.
     *
     * @param list<array{start: string, end: string, length: int}> $runs
     * @param array{start: string, end: string, length: int}|null $run
     */
    private static function close(array &$runs, ?array $run): null
    {
        if ($run !== null) {
            $runs[] = $run;
        }

        return null;
    }

    /**
     * Längste zuerst, bei gleicher Länge die neuere. Höchstens TOP_RUNS Einträge,
     * denn kurze Folgen gibt es sehr viele gleich lange.
     *
     * @param list<array{start: string, end: string, length: int}> $runs
     * @return list<array{rank: int, start: string, end: string, length: int}>
     */
    private static function longest(array $runs): array
    {
        usort(
            $runs,
            static fn (array $a, array $b): int => [$b['length'], $b['start']] <=> [$a['length'], $a['start']],
        );
        $top = [];
        foreach (array_slice($runs, 0, self::TOP_RUNS) as $run) {
            $longer = count(array_filter($runs, static fn (array $other): bool => $other['length'] > $run['length']));
            $top[] = ['rank' => $longer + 1, ...$run];
        }

        return $top;
    }

    private static function count(ReadingSeries $series, string $kind): int
    {
        return count(array_filter(
            $series->readings,
            static fn (SlotReading $r): bool => self::counts($kind, $r->values),
        ));
    }
}
