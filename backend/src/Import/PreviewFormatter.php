<?php

declare(strict_types=1);

namespace Gradmesser\Import;

use Gradmesser\Calendar\ReadingDate;
use Gradmesser\Format\GermanFormat;
use Gradmesser\Repository\StoredReading;

/**
 * Text der Vorschau vor dem Schreiben (SPEC 10.2, Regel 6).
 */
final class PreviewFormatter
{
    public static function format(ImportPlan $plan): string
    {
        $counts = $plan->valueCounts();
        $lines = [
            sprintf(
                'Ablesungen in der Datei: %s (vollständig %s, unvollständig %s, mit Uhrzeit %s)',
                GermanFormat::number(count($plan->readings)),
                GermanFormat::number($plan->completeCount()),
                GermanFormat::number($plan->incompleteCount()),
                GermanFormat::number($plan->withTimeCount()),
            ),
            sprintf(
                'Werte: %s (Stichtag %s, NT %s, HT %s)',
                GermanFormat::number($plan->totalValues()),
                GermanFormat::number($counts['current']),
                GermanFormat::number($counts['min']),
                GermanFormat::number($counts['max']),
            ),
        ];
        if ($plan->readings !== []) {
            $lines[] = sprintf(
                'Zeitraum: %s bis %s',
                GermanFormat::date($plan->readings[0]->readingDate),
                GermanFormat::date($plan->readings[count($plan->readings) - 1]->readingDate),
            );
        }
        $lines[] = 'Lücken: ' . GermanFormat::number(count($plan->gaps)) . ' Stichtage ohne Ablesung';
        array_push($lines, ...self::gapsByYear($plan->gaps));
        $lines[] = '';
        $lines[] = 'Neu: ' . GermanFormat::number(count($plan->inserts));
        $lines[] = 'Aktualisiert: ' . GermanFormat::number(count($plan->updates));
        $lines[] = 'Unverändert: ' . GermanFormat::number($plan->unchanged);
        $lines[] = 'Abweichungen, die bleiben (in der App erfasst oder geändert): '
            . GermanFormat::number(count($plan->deviations));
        foreach ($plan->deviations as [$reading, $stored]) {
            $lines[] = '  ' . self::deviation($reading, $stored);
        }
        if ($plan->timesWithoutReading !== []) {
            $lines[] = 'Uhrzeiten ohne Ablesung: ' . implode(', ', $plan->timesWithoutReading);
        }

        return implode("\n", $lines) . "\n";
    }

    /**
     * @param list<ReadingDate> $gaps
     * @return list<string>
     */
    private static function gapsByYear(array $gaps): array
    {
        $byYear = [];
        foreach ($gaps as $date) {
            $byYear[$date->year][] = GermanFormat::dayAndMonth($date);
        }
        $lines = [];
        foreach ($byYear as $year => $days) {
            $lines[] = sprintf('  %d (%d): %s', $year, count($days), implode(', ', $days));
        }

        return $lines;
    }

    private static function deviation(ImportedReading $reading, StoredReading $stored): string
    {
        return sprintf(
            '%s: Datei %s / %s / %s, gespeichert %s / %s / %s',
            GermanFormat::date($reading->readingDate),
            GermanFormat::temperature($reading->currentTenths, false),
            GermanFormat::temperature($reading->minTenths, false),
            GermanFormat::temperature($reading->maxTenths, false),
            GermanFormat::temperature($stored->currentTenths, false),
            GermanFormat::temperature($stored->minTenths, false),
            GermanFormat::temperature($stored->maxTenths, false),
        );
    }
}
