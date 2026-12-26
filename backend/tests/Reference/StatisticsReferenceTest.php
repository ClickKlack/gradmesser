<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Reference;

use Gradmesser\Calendar\ReadingDate;
use Gradmesser\Statistics\Completeness;
use Gradmesser\Statistics\FieldSummary;
use Gradmesser\Statistics\ReadingSeries;
use Gradmesser\Statistics\ReferencePeriod;
use Gradmesser\Statistics\SlotDetail;
use Gradmesser\Statistics\Tables;
use PHPUnit\Framework\TestCase;

/**
 * Grundkennzahlen gegen SPEC 13.2. Hier stehen keine Werte, nur die Bedeutung
 * der Zeilen aus local/reference-values.md.
 */
final class StatisticsReferenceTest extends TestCase
{
    private const FIELDS = ['current', 'min', 'max'];
    private const MONTHS = [
        'Januar' => 1, 'Februar' => 2, 'März' => 3, 'April' => 4, 'Mai' => 5, 'Juni' => 6,
        'Juli' => 7, 'August' => 8, 'September' => 9, 'Oktober' => 10, 'November' => 11, 'Dezember' => 12,
    ];
    private const SLOT_DAYS = ['05' => 1, '10' => 2, '15' => 3, '20' => 4, '25' => 5];

    public function testBasicFiguresMatchReference(): void
    {
        $series = ReferenceData::series();
        foreach (ReferenceData::table('13.2', 'Kennzahl') as [$label, $current, $min, $max]) {
            foreach (array_combine(self::FIELDS, [$current, $min, $max]) as $field => $expected) {
                $this->checkFigure($series, $label, $field, $expected);
            }
        }
    }

    public function testMonthTableMatchesReference(): void
    {
        $series = ReferenceData::series();
        // Wie in der Originaldatei: alle Jahre der Reihe angezeigt, sie ist nach Datum sortiert.
        $first = $series->readings[0] ?? null;
        $last = $series->readings[count($series->readings) - 1] ?? null;
        self::assertNotNull($first);
        self::assertNotNull($last);
        $from = $first->year;
        $to = $last->year;
        $tables = [];
        foreach (self::FIELDS as $field) {
            $tables[$field] = Tables::months(
                $series,
                $field,
                'mean',
                $from,
                $to,
                ReferencePeriod::default(),
                new Completeness(),
            );
        }
        $rows = ReferenceData::table('13.2', 'Zahlentabelle T1, Durchschnitt');
        self::assertNotEmpty($rows, 'Keine Zeilen zur Zahlentabelle in 13.2.');
        foreach ($rows as [$label, $current, $min, $max]) {
            foreach (array_combine(self::FIELDS, [$current, $min, $max]) as $field => $expected) {
                $this->checkTableRow($tables[$field], $from, $label, $field, $expected);
            }
        }
    }

    /**
     * @param array<string, mixed> $table
     */
    private function checkTableRow(array $table, int $from, string $label, string $field, string $expected): void
    {
        $name = $label . ' (' . $field . ')';
        if (preg_match('/^(\S+) (\d{4})$/u', $label, $m) === 1 && isset(self::MONTHS[$m[1]])) {
            $cell = $table['rows'][self::MONTHS[$m[1]] - 1]['cells'][(int) $m[2] - $from];
            ReferenceData::assertDegrees($expected, $cell['value'], $name);
            return;
        }
        if (preg_match('/^(\S+), Gesamt \/ Üblich$/u', $label, $m) === 1 && isset(self::MONTHS[$m[1]])) {
            $row = $table['rows'][self::MONTHS[$m[1]] - 1];
            [$total, $usual] = array_map('trim', explode('/', $expected));
            ReferenceData::assertDegrees($total, $row['total']['value'], $name . ' Gesamt');
            ReferenceData::assertDegrees($usual, $row['usual']['value'], $name . ' Üblich');
            return;
        }
        if ($label === 'Jahr, Gesamt') {
            ReferenceData::assertDegrees($expected, $table['year_row']['total']['value'], $name);
            return;
        }
        self::fail('Unbekannte Zeile der Zahlentabelle: ' . $label);
    }

    public function testRankOfReadingDateMatchesReference(): void
    {
        $rows = array_filter(
            ReferenceData::table('13.2', 'Weitere Prüfung'),
            static fn (array $row): bool => str_starts_with($row[0], 'Rang des '),
        );
        self::assertNotEmpty($rows, 'Keine Rang-Zeile in 13.2.');
        foreach ($rows as [$label, $expected]) {
            if (preg_match('/^Rang des (\d{2})\.(\d{2})\.(\d{4}) \((−?[\d,]+) °C\) nach Wärme$/u', $label, $m) !== 1) {
                self::fail('Unbekannte Rang-Zeile: ' . $label);
            }
            if (preg_match('/^(\d+) von (\d+)$/', $expected, $want) !== 1) {
                self::fail('Unbekannter Rang: ' . $expected);
            }
            $date = ReadingDate::fromDate($m[3] . '-' . $m[2] . '-' . $m[1]);
            $slot = ReferenceData::series()->forSlot($date->month, $date->slot);
            $current = SlotDetail::figures($date->year, $slot, ReferencePeriod::default())['current'];

            ReferenceData::assertDegrees($m[4], $current['value'], $label);
            self::assertSame(['warm' => (int) $want[1], 'n' => (int) $want[2]], $current['rank'], $label);
        }
    }

    /**
     * @param 'current'|'min'|'max' $field
     */
    private function checkFigure(ReadingSeries $series, string $label, string $field, string $expected): void
    {
        $name = $label . ' (' . $field . ')';
        if (preg_match('/^(Mittel|Median), alle Werte$/u', $label, $m) === 1) {
            self::assertFigure($m[1], $series->summary($field), $expected, $name);
        } elseif ($label === 'Minimum' || $label === 'Maximum') {
            $summary = $series->summary($field);
            ReferenceData::assertDegrees($expected, $label === 'Minimum' ? $summary->minTenths
                : $summary->maxTenths, $name);
        } elseif (preg_match('/^(\d{2})\.(\d{2})\., alle Jahre: (n|Mittel|Median)$/u', $label, $m) === 1) {
            $slot = $series->forSlot((int) $m[2], self::SLOT_DAYS[$m[1]] ?? 6)->summary($field);
            self::assertFigure($m[3], $slot, $expected, $name);
        } elseif (preg_match('/^Jahr (\d{4}): (Mittel|Median)(?: \(n = (\d+)\))?$/u', $label, $m) === 1) {
            $year = $series->forYear((int) $m[1])->summary($field);
            if (isset($m[3])) {
                self::assertSame((int) $m[3], $year->n, $name . ': n');
            }
            self::assertFigure($m[2], $year, $expected, $name);
        } elseif (preg_match('/^(\p{L}+) (\d{4}): (Mittel|Median)$/u', $label, $m) === 1) {
            self::assertArrayHasKey($m[1], self::MONTHS, 'Unbekannter Monat: ' . $m[1]);
            $month = $series->forMonth((int) $m[2], self::MONTHS[$m[1]])->summary($field);
            self::assertFigure($m[3], $month, $expected, $name);
        } else {
            self::fail('Unbekannte Zeile in Tabelle 13.2: ' . $label);
        }
    }

    private static function assertFigure(string $kind, FieldSummary $summary, string $expected, string $name): void
    {
        match ($kind) {
            'n' => self::assertSame((int) $expected, $summary->n, $name),
            'Mittel' => ReferenceData::assertDegrees($expected, $summary->meanTenths, $name),
            default => ReferenceData::assertDegrees($expected, $summary->medianTenths, $name),
        };
    }
}
