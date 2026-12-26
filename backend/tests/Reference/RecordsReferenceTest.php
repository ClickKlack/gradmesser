<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Reference;

use Gradmesser\Statistics\Completeness;
use Gradmesser\Statistics\FrostAndHeat;
use Gradmesser\Statistics\Records;
use PHPUnit\Framework\TestCase;

/**
 * Rekorde (A10) sowie Frost und Hitze (A11) gegen SPEC 13.2. Hier stehen keine
 * Werte, nur die Bedeutung der Zeilen aus local/reference-values.md.
 */
final class RecordsReferenceTest extends TestCase
{
    /** Zeile in 13.2 => Messgröße und Richtung der Rangliste. */
    private const RECORD_ROWS = [
        'Rekord HT' => ['max', 'warm'],
        'Rekord NT' => ['min', 'cold'],
        'Tiefster Stichtagswert' => ['current', 'cold'],
    ];

    public function testRecordsMatchReference(): void
    {
        $records = Records::build(ReferenceData::series(), null);
        $checked = 0;
        foreach (self::rows() as [$label, $expected]) {
            if (!isset(self::RECORD_ROWS[$label])) {
                continue;
            }
            [$field, $direction] = self::RECORD_ROWS[$label];
            if (preg_match('/^(−?[\d,]+) °C/u', $expected, $value) !== 1) {
                self::fail('Kein Wert in: ' . $label);
            }
            preg_match_all('/(\d{2})\.(\d{2})\.(\d{4})/', $expected, $dates, PREG_SET_ORDER);
            $leaders = array_values(array_filter(
                $records['fields'][$field][$direction],
                static fn (array $entry): bool => $entry['rank'] === 1,
            ));
            // Alle genannten Tage und nur sie teilen sich Rang 1.
            self::assertSame(
                array_map(static fn (array $d): string => $d[3] . '-' . $d[2] . '-' . $d[1], $dates),
                array_column($leaders, 'reading_date'),
                $label,
            );
            foreach ($leaders as $leader) {
                ReferenceData::assertDegrees($value[1], $leader['value_tenths'], $label);
            }
            $checked++;
        }
        self::assertSame(count(self::RECORD_ROWS), $checked, 'Nicht alle Rekordzeilen gefunden.');
    }

    public function testYearCountsMatchReference(): void
    {
        $years = [];
        foreach (self::frostAndHeat()['years'] as $row) {
            $years[$row['year']] = $row;
        }
        $checked = 0;
        foreach (self::rows() as [$label, $expected]) {
            if (preg_match('/^(\d{4}): NT < 0 \/ HT < 0 \/ HT ≥ 25 \/ HT ≥ 30$/u', $label, $m) !== 1) {
                continue;
            }
            $row = $years[(int) $m[1]] ?? null;
            self::assertNotNull($row, $label);
            self::assertSame(
                array_map('intval', explode(' / ', $expected)),
                [$row['frost'], $row['ice'], $row['warm'], $row['hot']],
                $label,
            );
            $checked++;
        }
        self::assertGreaterThan(0, $checked, 'Keine Zählzeile in 13.2.');
    }

    public function testWinterMatchesReference(): void
    {
        $winters = [];
        foreach (self::frostAndHeat()['winters'] as $row) {
            $winters[$row['start_year']] = $row;
        }
        $checked = 0;
        foreach (self::rows() as [$label, $expected]) {
            if (preg_match('/^Winter (\d{4})\/\d{2}: erster und letzter Frostzeitraum$/u', $label, $m) !== 1) {
                continue;
            }
            $pattern = '/^(\d{2})\.(\d{2})\.(\d{4}) und (\d{2})\.(\d{2})\.(\d{4}), insgesamt (\d+)$/';
            if (preg_match($pattern, $expected, $want) !== 1) {
                self::fail('Unbekannte Angabe: ' . $expected);
            }
            $row = $winters[(int) $m[1]] ?? null;
            self::assertNotNull($row, $label);
            $first = $want[3] . '-' . $want[2] . '-' . $want[1];
            $last = $want[6] . '-' . $want[5] . '-' . $want[4];
            self::assertSame(
                [$first, $last, (int) $want[7]],
                [$row['first_frost'], $row['last_frost'], $row['frost']],
                $label,
            );
            $checked++;
        }
        self::assertGreaterThan(0, $checked, 'Keine Winterzeile in 13.2.');
    }

    /**
     * @return list<list<string>>
     */
    private static function rows(): array
    {
        return ReferenceData::table('13.2', 'Weitere Prüfung');
    }

    /**
     * @return array<string, mixed>
     */
    private static function frostAndHeat(): array
    {
        // Stand der Referenzwerte, wie beim Import der Originaldatei.
        return FrostAndHeat::build(ReferenceData::series(), new Completeness(), '2026-12-26');
    }
}
