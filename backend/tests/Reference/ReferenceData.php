<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Reference;

use Gradmesser\Import\ImportPlanner;
use Gradmesser\Import\ImportWriter;
use Gradmesser\Import\ReadingTimes;
use Gradmesser\Import\WorkbookLoader;
use Gradmesser\Import\WorkbookParser;
use Gradmesser\Repository\ReadingRepository;
use Gradmesser\Statistics\ReadingSeries;
use Gradmesser\Tests\Support\FixedClock;
use Gradmesser\Tests\Support\TestDatabase;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\SkippedWithMessageException;

/**
 * Originaldatei und Sollwerte aus local/ für die Referenztests (SPEC 13.1 bis 13.3).
 *
 * Sie kommen nie ins Git (CLAUDE.md, Kapitel 1). Fehlen sie, werden die Tests
 * übersprungen. Die Originaldatei wird einmal in eine Datenbank im Speicher
 * importiert, wie in der App.
 */
final class ReferenceData
{
    private static ?ReadingSeries $series = null;
    private static ?string $text = null;

    public static function root(): string
    {
        return dirname(__DIR__, 3);
    }

    public static function requireFiles(): void
    {
        $root = self::root();
        if (!is_file($root . '/local/Temperaturen.xlsx') || !is_file($root . '/local/reference-values.md')) {
            throw new SkippedWithMessageException('Originaldatei oder Referenzwerte fehlen in local/.');
        }
    }

    public static function series(): ReadingSeries
    {
        self::requireFiles();
        if (self::$series === null) {
            $root = self::root();
            $timesFile = $root . '/local/reading-times.csv';
            $times = is_file($timesFile) ? ReadingTimes::parse((string) file_get_contents($timesFile)) : [];
            $readings = (new WorkbookParser())->parse(WorkbookLoader::load($root . '/local/Temperaturen.xlsx'));
            $repository = new ReadingRepository(TestDatabase::create(), FixedClock::at('2026-12-26T12:00:00Z'));
            (new ImportWriter($repository))->write((new ImportPlanner())->plan($readings, $times, []));
            self::$series = $repository->findSeries();
        }

        return self::$series;
    }

    /**
     * Text eines Abschnitts, etwa für Angaben unter einer Tabelle.
     */
    public static function section(string $section): string
    {
        self::requireFiles();
        self::$text ??= (string) file_get_contents(self::root() . '/local/reference-values.md');
        $parts = array_values(array_filter(
            preg_split('/^#{2,3} /mu', self::$text) ?: [],
            static fn (string $part): bool => str_starts_with($part, $section),
        ));
        Assert::assertCount(1, $parts, 'Abschnitt ' . $section . ' nicht gefunden.');

        return $parts[0];
    }

    /**
     * Zeilen der Tabelle unter der Überschrift, deren Kopfzeile mit $firstHeader beginnt.
     *
     * @return list<list<string>> Zellen je Zeile ohne Kopfzeile
     */
    public static function table(string $section, string $firstHeader): array
    {
        $rows = [];
        $inTable = false;
        foreach (explode("\n", self::section($section)) as $line) {
            if (!str_starts_with(trim($line), '|')) {
                $inTable = false;
                continue;
            }
            $cells = array_map('trim', array_slice(explode('|', trim($line)), 1, -1));
            if ($cells[0] === $firstHeader) {
                $inTable = true;
            } elseif ($inTable && !str_starts_with($cells[0], '---')) {
                $rows[] = $cells;
            }
        }
        Assert::assertNotEmpty($rows, 'Tabelle „' . $firstHeader . '“ ist leer oder fehlt.');

        return $rows;
    }

    /**
     * Gradzahl wie „−2,3775“ oder „+0,41“ und die Zahl ihrer Nachkommastellen.
     *
     * @return array{float, int}
     */
    public static function degrees(string $value): array
    {
        $normalized = ltrim(str_replace(['−', ','], ['-', '.'], trim($value)), '+');
        Assert::assertMatchesRegularExpression('/^-?\d+(\.\d+)?$/', $normalized, 'Keine Gradzahl: ' . $value);
        $dot = strpos($normalized, '.');

        return [(float) $normalized, $dot === false ? 0 : strlen($normalized) - $dot - 1];
    }

    /**
     * Vergleicht einen Wert in Zehntelgrad, gerundet auf die Stellen der Referenz.
     */
    public static function assertDegrees(string $expected, int|float|null $tenths, string $label): void
    {
        [$degrees, $decimals] = self::degrees($expected);
        Assert::assertNotNull($tenths, $label);
        Assert::assertEqualsWithDelta($degrees, round($tenths / 10, $decimals), 1e-9, $label);
    }
}
