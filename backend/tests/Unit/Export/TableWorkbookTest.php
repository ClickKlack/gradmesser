<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Export;

use DateTimeImmutable;
use Gradmesser\Export\ExportNumber;
use Gradmesser\Export\ExportTable;
use Gradmesser\Export\TableExport;
use Gradmesser\Export\TableWorkbook;
use Gradmesser\Export\WorkbookBytes;
use Gradmesser\Tests\Support\TemporaryDirectory;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PHPUnit\Framework\TestCase;

final class TableWorkbookTest extends TestCase
{
    private static function book(TableExport $export): Spreadsheet
    {
        // Über die echte Datei, damit auch das Schreiben geprüft ist.
        $now = new DateTimeImmutable('2026-12-27T10:00:00Z');
        $bytes = WorkbookBytes::of((new TableWorkbook())->build($export, $now));
        $directory = new TemporaryDirectory();
        try {
            $path = $directory->path . '/ansicht.xlsx';
            file_put_contents($path, $bytes);

            return IOFactory::load($path);
        } finally {
            $directory->remove();
        }
    }

    public function testWritesOneSheetPerTableWithTitleAndTypedCells(): void
    {
        $book = self::book(new TableExport('Dieses Jahr 2026', 'Jahr', [
            new ExportTable('Monate', 1, [
                ['Monat', 'Mittel', 'Werte'],
                ['Januar', new ExportNumber(-25, 1), new ExportNumber(6, 0)],
                ['=1+1', null, ''],
            ]),
            new ExportTable('Rekorde', 0, [['+49 Anruf', '@x', '-3']]),
        ]));

        self::assertSame(['Monate', 'Rekorde'], $book->getSheetNames());
        $sheet = $book->getSheet(0);
        self::assertSame('Dieses Jahr 2026', $sheet->getCell('A1')->getValue());
        self::assertTrue($sheet->getStyle('A1')->getFont()->getBold());
        self::assertSame('Monate', $sheet->getCell('A2')->getValue());
        self::assertSame('Monat', $sheet->getCell('A4')->getValue());
        self::assertTrue($sheet->getStyle('C4')->getFont()->getBold());
        self::assertFalse($sheet->getStyle('A5')->getFont()->getBold());
        self::assertEquals(-2.5, $sheet->getCell('B5')->getValue());
        self::assertSame('0.0', $sheet->getStyle('B5')->getNumberFormat()->getFormatCode());
        self::assertEquals(6, $sheet->getCell('C5')->getValue());
        self::assertSame(DataType::TYPE_STRING, $sheet->getCell('A6')->getDataType());
        self::assertSame('=1+1', $sheet->getCell('A6')->getValue());
        self::assertNull($sheet->getCell('B6')->getValue());
        self::assertNull($sheet->getCell('C6')->getValue());
        self::assertSame('B5', $sheet->getFreezePane());
        $second = $book->getSheet(1);
        self::assertNull($second->getFreezePane());
        self::assertSame(DataType::TYPE_STRING, $second->getCell('A4')->getDataType());
        self::assertSame('-3', $second->getCell('C4')->getValue());
        self::assertSame('', $book->getProperties()->getCreator());
    }

    public function testSourceStandsItalicBelowEveryTable(): void
    {
        $source = 'Quelle: Deutscher Wetterdienst, eigene Auswertung';
        $book = self::book(new TableExport('Monat', 'Monat', [
            new ExportTable('Stichtage', 1, [['Datum', 'Station'], ['5.12.', new ExportNumber(12, 1)]]),
            new ExportTable('Eine Spalte', 0, [['x']]),
        ], $source));

        $sheet = $book->getSheet(0);
        self::assertNull($sheet->getCell('A6')->getValue());
        self::assertSame($source, $sheet->getCell('A7')->getValue());
        self::assertTrue($sheet->getStyle('A7')->getFont()->getItalic());
        self::assertSame(['A7:B7' => 'A7:B7'], $sheet->getMergeCells());
        $single = $book->getSheet(1);
        self::assertSame($source, $single->getCell('A6')->getValue());
        self::assertSame([], $single->getMergeCells());
    }

    public function testSheetTitlesAreValidAndUnique(): void
    {
        $used = [];

        self::assertSame('Frost und Hitze', TableWorkbook::sheetTitle('Frost und Hitze', $used));
        self::assertSame('frost und Hitze (2)', TableWorkbook::sheetTitle('frost und Hitze', $used));
        self::assertSame('Werte 2026', TableWorkbook::sheetTitle('Werte [2026]: ?*/\\', $used));
        self::assertSame('Tabelle', TableWorkbook::sheetTitle("'[]'", $used));
        $long = str_repeat('ä', 40);
        self::assertSame(str_repeat('ä', 31), TableWorkbook::sheetTitle($long, $used));
        self::assertSame(str_repeat('ä', 27) . ' (2)', TableWorkbook::sheetTitle($long, $used));
    }
}
