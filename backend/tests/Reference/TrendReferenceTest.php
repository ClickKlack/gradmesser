<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Reference;

use Gradmesser\Calendar\ReadingDate;
use Gradmesser\Statistics\Completeness;
use Gradmesser\Statistics\ReadingSeries;
use Gradmesser\Statistics\ReferencePeriod;
use Gradmesser\Statistics\SlotDetail;
use Gradmesser\Statistics\TrendStatistics;
use PHPUnit\Framework\TestCase;

/**
 * Referenz und Trend gegen SPEC 13.3. Hier stehen keine Werte, nur die Bedeutung
 * der Zeilen aus local/reference-values.md.
 */
final class TrendReferenceTest extends TestCase
{
    private const FIELDS = ['current', 'min', 'max'];
    /** Stand der Referenzwerte: Das Jahr 2026 läuft noch. */
    private const TODAY = '2026-12-26';
    private const FIGURES = [
        'Mittel' => 'mean_tenths',
        'Median' => 'median_tenths',
        'P10' => 'p10_tenths',
        'P25' => 'p25_tenths',
        'P75' => 'p75_tenths',
        'P90' => 'p90_tenths',
        'Standardabweichung' => 'standard_deviation_tenths',
    ];

    public function testReferenceFiguresAnomaliesAndTrendsMatch(): void
    {
        $series = ReferenceData::series();
        $trend = TrendStatistics::build($series, ReferencePeriod::default(), new Completeness(), self::TODAY);
        $checked = 0;
        foreach (ReferenceData::table('13.3', 'Kennzahl') as [$label, $current, $min, $max]) {
            foreach (array_combine(self::FIELDS, [$current, $min, $max]) as $field => $expected) {
                $actual = $this->figure($series, $trend, $label, $field);
                ReferenceData::assertDegrees($expected, $actual, $label . ' ' . $field);
                $checked++;
            }
        }
        self::assertGreaterThan(0, $checked);
    }

    public function testReliableYearsMatch(): void
    {
        $text = ReferenceData::section('13.3');
        $pattern = '/Belastbare Jahre 1979–2025: (\d+) beim Stichtagswert, je (\d+) bei NT und HT/u';
        if (preg_match($pattern, $text, $match) !== 1) {
            self::fail('Angabe zu belastbaren Jahren fehlt in 13.3.');
        }
        $trend = TrendStatistics::build(
            ReferenceData::series(),
            ReferencePeriod::default(),
            new Completeness(),
            self::TODAY,
        );

        self::assertSame((int) $match[1], $trend['current']['reliable_years']);
        self::assertSame((int) $match[2], $trend['min']['reliable_years']);
        self::assertSame((int) $match[2], $trend['max']['reliable_years']);
    }

    /**
     * @param array<string, mixed> $trend
     */
    private function figure(
        ReadingSeries $series,
        array $trend,
        string $label,
        string $field,
    ): float|int|null {
        if (preg_match('/^(\d{2})\.(\d{2})\.: (\w+)(?: \(n = (\d+)\))?$/u', $label, $match) === 1) {
            $date = ReadingDate::fromDate(sprintf('2026-%s-%s', $match[2], $match[1]));
            $reference = SlotDetail::figures(
                2026,
                $series->forSlot($date->month, $date->slot),
                ReferencePeriod::default(),
            )[$field]['reference'];
            if (isset($match[4])) {
                self::assertSame((int) $match[4], $reference['n'], $label);
            }
            self::assertArrayHasKey($match[3], self::FIGURES, 'Unbekannte Kennzahl: ' . $label);

            return $reference[self::FIGURES[$match[3]]];
        }
        if (preg_match('/^Jahresabweichung (\d{4})$/u', $label, $match) === 1) {
            $rows = array_column($trend[$field]['years'], null, 'year');

            return $rows[(int) $match[1]]['anomaly_tenths'];
        }
        if (preg_match('/^Trend ab (\d{4}), °C je Jahrzehnt$/u', $label, $match) === 1) {
            $trends = array_column($trend[$field]['trends'], null, 'start_year');

            return $trends[(int) $match[1]]['slope_tenths_per_decade'];
        }
        self::fail('Unbekannte Zeile in 13.3: ' . $label);
    }
}
