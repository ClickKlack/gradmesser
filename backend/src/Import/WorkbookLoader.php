<?php

declare(strict_types=1);

namespace Gradmesser\Import;

use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Throwable;

/**
 * Lädt nur die drei benötigten Blätter der Excel-Liste, um Speicher zu sparen.
 */
final class WorkbookLoader
{
    public static function load(string $path): Spreadsheet
    {
        if (!is_file($path)) {
            throw new ImportException(['Die Excel-Datei fehlt: ' . $path]);
        }
        $reader = new Xlsx();
        $reader->setLoadSheetsOnly([
            WorkbookParser::SHEET_CURRENT,
            WorkbookParser::SHEET_MIN,
            WorkbookParser::SHEET_MAX,
        ]);
        try {
            return $reader->load($path);
        } catch (Throwable $exception) {
            throw new ImportException(['Die Excel-Datei lässt sich nicht lesen: ' . $exception->getMessage()]);
        }
    }
}
