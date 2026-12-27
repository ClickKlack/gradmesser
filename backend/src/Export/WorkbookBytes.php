<?php

declare(strict_types=1);

namespace Gradmesser\Export;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;

/** Schreibt eine Mappe als .xlsx in den Speicher und gibt sie danach frei. */
final class WorkbookBytes
{
    public static function of(Spreadsheet $book): string
    {
        $path = tempnam(sys_get_temp_dir(), 'gradmesser-xlsx-');
        if ($path === false) {
            throw new RuntimeException('Keine temporäre Datei für die Excel-Datei.');
        }
        try {
            (new Xlsx($book))->save($path);

            return (string) file_get_contents($path);
        } finally {
            @unlink($path);
            // Die Mappe verweist auf sich selbst; ohne Trennen bliebe sie bis zum Ende im Speicher.
            $book->disconnectWorksheets();
        }
    }
}
