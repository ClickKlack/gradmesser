<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Export;

use Gradmesser\Export\ExportNumber;
use Gradmesser\Export\TableExport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TableExportTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private static function table(): array
    {
        return [
            'name' => 'Monatswerte',
            'header_rows' => 1,
            'rows' => [['Monat', 'Mittel'], ['Januar', ['scaled' => -25, 'decimals' => 1]], ['Februar', null]],
        ];
    }

    public function testParsesTablesWithTextNumbersAndGaps(): void
    {
        $export = TableExport::parse('Dieses Jahr 2026', 'Dieses_Jahr_2026', [self::table()]);

        self::assertNotNull($export);
        self::assertSame('Dieses_Jahr_2026.xlsx', $export->fileName());
        $table = $export->tables[0];
        self::assertSame('Monatswerte', $table->name);
        self::assertSame(1, $table->headerRows);
        self::assertEquals(new ExportNumber(-25, 1), $table->rows[1][1]);
        self::assertNull($table->rows[2][1]);
    }

    public function testSourceIsOptionalText(): void
    {
        $source = 'Quelle: Deutscher Wetterdienst, eigene Auswertung';

        self::assertNull(TableExport::parse('Titel', 'Titel', [self::table()])?->source);
        self::assertSame($source, TableExport::parse('Titel', 'Titel', [self::table()], $source)?->source);
        foreach (['', '   ', 5, str_repeat('x', TableExport::MAX_TEXT + 1)] as $invalid) {
            self::assertNull(TableExport::parse('Titel', 'Titel', [self::table()], $invalid));
        }
    }

    public function testNumberKeepsDisplayedDecimals(): void
    {
        self::assertSame(-2.5, (new ExportNumber(-25, 1))->value());
        self::assertSame('0.0', (new ExportNumber(-25, 1))->format());
        self::assertSame(6, (new ExportNumber(6, 0))->value());
        self::assertSame('0', (new ExportNumber(6, 0))->format());
        self::assertSame('0.00', (new ExportNumber(105, 2))->format());
    }

    /**
     * @return array<string, array{mixed, mixed, mixed}>
     */
    public static function invalidBodies(): array
    {
        $table = self::table();

        return [
            'kein Titel' => ['', 'Datei', [$table]],
            'Titel als Zahl' => [5, 'Datei', [$table]],
            'Dateiname mit Punkt' => ['Titel', '../x', [$table]],
            'Dateiname mit Umlaut' => ['Titel', 'Größe', [$table]],
            'keine Tabellen' => ['Titel', 'Datei', []],
            'Tabellen als Objekt' => ['Titel', 'Datei', ['a' => $table]],
            'zu viele Tabellen' => ['Titel', 'Datei', array_fill(0, TableExport::MAX_TABLES + 1, $table)],
            'Tabelle ohne Namen' => ['Titel', 'Datei', [['name' => ' '] + $table]],
            'Tabelle als Text' => ['Titel', 'Datei', ['x']],
            'Kopfzeilen negativ' => ['Titel', 'Datei', [['header_rows' => -1] + $table]],
            'mehr Kopfzeilen als Zeilen' => ['Titel', 'Datei', [['header_rows' => 4] + $table]],
            'Kopfzeilen als Text' => ['Titel', 'Datei', [['header_rows' => '1'] + $table]],
            'Zeile als Text' => ['Titel', 'Datei', [['rows' => ['x']] + $table]],
            'zu viele Spalten' => ['Titel', 'Datei', [['rows' => [array_fill(0, 201, 'x')]] + $table]],
            'zu langer Text' => ['Titel', 'Datei', [['rows' => [[str_repeat('x', 201)]]] + $table]],
            'Zahl als Float' => ['Titel', 'Datei', [['rows' => [[['scaled' => 1.5, 'decimals' => 1]]]] + $table]],
            'zu viele Stellen' => ['Titel', 'Datei', [['rows' => [[['scaled' => 1, 'decimals' => 3]]]] + $table]],
            'Zahl ohne Objekt' => ['Titel', 'Datei', [['rows' => [[12]]] + $table]],
        ];
    }

    #[DataProvider('invalidBodies')]
    public function testRejectsInvalidBody(mixed $title, mixed $fileStem, mixed $tables): void
    {
        self::assertNull(TableExport::parse($title, $fileStem, $tables));
    }

    public function testRejectsTooManyRows(): void
    {
        $table = ['rows' => array_fill(0, TableExport::MAX_ROWS + 1, ['x'])] + self::table();

        self::assertNull(TableExport::parse('Titel', 'Datei', [$table]));
    }
}
