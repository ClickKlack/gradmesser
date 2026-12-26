<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Reference;

use Gradmesser\Import\ImportedReading;
use Gradmesser\Import\ImportPlan;
use Gradmesser\Import\ImportPlanner;
use Gradmesser\Import\ReadingTimes;
use Gradmesser\Import\Tenths;
use Gradmesser\Import\WorkbookLoader;
use Gradmesser\Import\WorkbookParser;
use PHPUnit\Framework\TestCase;

/**
 * Prüft den Import der Originaldatei gegen SPEC 13.1.
 *
 * Originaldatei und Sollwerte liegen nur in local/ und kommen nie ins Git
 * (CLAUDE.md, Kapitel 1). Deshalb stehen hier keine Werte, sondern nur die
 * Bedeutung der Zeilen aus local/reference-values.md. Fehlen die Dateien,
 * wird der Test übersprungen.
 */
final class ImportReferenceTest extends TestCase
{
    private const NUMBER_WORDS = [
        'ein' => 1, 'zwei' => 2, 'drei' => 3, 'vier' => 4, 'fünf' => 5, 'sechs' => 6,
        'sieben' => 7, 'acht' => 8, 'neun' => 9, 'zehn' => 10, 'elf' => 11, 'zwölf' => 12,
    ];

    private static ?ImportPlan $plan = null;
    private static string $references = '';

    public function testImportCountsMatchReference(): void
    {
        $plan = self::plan();
        $checked = 0;
        foreach (self::importTable() as $label => $expected) {
            $checked += $this->checkRow($plan, $label, $expected) ? 1 : 0;
        }

        self::assertGreaterThan(0, $checked, 'Die Tabelle 13.1 enthält keine Zeilen.');
    }

    public function testFormulaCellImportsItsResult(): void
    {
        $found = preg_match(
            '/Zelle `[^`]+` \((\d{2}\.\d{2}\.\d{4})\).*?Ergebnis: (−?-?\d+(?:,\d)?)/su',
            self::references(),
            $matches
        );
        if ($found !== 1) {
            self::markTestSkipped('Kein Formelfall in local/reference-values.md.');
        }

        self::assertSame(self::tenths($matches[2]), self::readingOn($matches[1])?->currentTenths);
    }

    public function testCurrentOutsideMinAndMaxIsImportedUnchanged(): void
    {
        $pattern = '/Bei (\w+) Stichtagen liegt der Stichtagswert außerhalb von NT und HT/u';
        if (preg_match($pattern, self::references(), $matches) !== 1) {
            self::markTestSkipped('Kein Fall „außerhalb von NT und HT“ in local/reference-values.md.');
        }
        self::assertArrayHasKey($matches[1], self::NUMBER_WORDS, 'Zahlwort unbekannt: ' . $matches[1]);

        // Verglichen wird mit dem vorhandenen Wert; fehlt NT oder HT, zählt nur die andere Grenze.
        $outside = array_filter(
            self::plan()->readings,
            static fn (ImportedReading $reading): bool => $reading->currentTenths !== null && (
                ($reading->minTenths !== null && $reading->currentTenths < $reading->minTenths)
                || ($reading->maxTenths !== null && $reading->currentTenths > $reading->maxTenths)
            )
        );

        self::assertCount(self::NUMBER_WORDS[$matches[1]], $outside);
    }

    private function checkRow(ImportPlan $plan, string $label, string $expected): bool
    {
        $counts = $plan->valueCounts();
        $numbers = [
            'Werte gesamt' => $plan->totalValues(),
            'Datensätze' => count($plan->readings),
            'davon mit allen drei Werten' => $plan->completeCount(),
            'davon unvollständig' => $plan->incompleteCount(),
            'Datensätze mit Uhrzeit' => $plan->withTimeCount(),
        ];

        if (isset($numbers[$label])) {
            self::assertSame(self::integer($expected), $numbers[$label], $label);
        } elseif ($label === 'Werte Stichtag / NT / HT') {
            self::assertSame(array_map(self::integer(...), self::parts($expected)), array_values($counts), $label);
        } elseif (preg_match('/^\d{2}\.\d{2}\.\d{4}$/', $label) === 1) {
            $reading = self::readingOn($label);
            self::assertNotNull($reading, $label);
            self::assertSame(
                array_map(self::tenths(...), self::parts($expected)),
                [$reading->currentTenths, $reading->minTenths, $reading->maxTenths],
                $label
            );
        } elseif ($expected === 'kein Datensatz') {
            preg_match_all('/\d{2}\.\d{2}\.\d{4}/', $label, $dates);
            self::assertNotEmpty($dates[0], $label);
            foreach ($dates[0] as $date) {
                self::assertNull(self::readingOn($date), $date);
            }
        } else {
            self::fail('Unbekannte Zeile in Tabelle 13.1: ' . $label);
        }

        return true;
    }

    private static function plan(): ImportPlan
    {
        $root = dirname(__DIR__, 3);
        $workbook = $root . '/local/Temperaturen.xlsx';
        if (!is_file($workbook) || !is_file($root . '/local/reference-values.md')) {
            self::markTestSkipped('Originaldatei oder Referenzwerte fehlen in local/.');
        }
        if (self::$plan === null) {
            $timesFile = $root . '/local/reading-times.csv';
            $times = is_file($timesFile) ? ReadingTimes::parse((string) file_get_contents($timesFile)) : [];
            $readings = (new WorkbookParser())->parse(WorkbookLoader::load($workbook));
            self::$plan = (new ImportPlanner())->plan($readings, $times, []);
        }

        return self::$plan;
    }

    private static function references(): string
    {
        self::plan();
        if (self::$references === '') {
            self::$references = (string) file_get_contents(dirname(__DIR__, 3) . '/local/reference-values.md');
        }

        return self::$references;
    }

    /**
     * Zeilen der Tabelle unter „13.1 Import“ als Bezeichnung => Sollwert.
     *
     * @return array<string, string>
     */
    private static function importTable(): array
    {
        $section = preg_split('/^#{2,3} /mu', self::references()) ?: [];
        $importSection = array_values(array_filter(
            $section,
            static fn (string $part): bool => str_starts_with($part, '13.1')
        ));
        self::assertCount(1, $importSection, 'Abschnitt 13.1 nicht gefunden.');

        $rows = [];
        foreach (explode("\n", $importSection[0]) as $line) {
            $cells = array_map('trim', explode('|', trim($line)));
            if (count($cells) !== 4 || $cells[1] === 'Prüfung' || str_starts_with($cells[1], '---')) {
                continue;
            }
            $rows[$cells[1]] = $cells[2];
        }

        return $rows;
    }

    private static function readingOn(string $germanDate): ?ImportedReading
    {
        [$day, $month, $year] = explode('.', $germanDate);
        $date = $year . '-' . $month . '-' . $day;
        foreach (self::plan()->readings as $reading) {
            if ($reading->date() === $date) {
                return $reading;
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private static function parts(string $value): array
    {
        return array_map('trim', explode('/', $value));
    }

    private static function integer(string $value): int
    {
        return (int) str_replace('.', '', $value);
    }

    private static function tenths(string $value): int
    {
        return Tenths::fromDegrees((float) str_replace(['−', ','], ['-', '.'], $value));
    }
}
