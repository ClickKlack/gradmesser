<?php

declare(strict_types=1);

namespace Gradmesser\Export;

/**
 * Die Tabellen einer Ansicht, wie das Frontend sie anzeigt (SPEC 8: „nur die
 * aktuelle Ansicht“). Zahlen kommen als ganze Zahl mit Anzahl der Nachkommastellen,
 * damit unterwegs kein Float entsteht.
 */
final readonly class TableExport
{
    public const MAX_TABLES = 20;
    public const MAX_ROWS = 2000;
    public const MAX_COLUMNS = 200;
    public const MAX_TEXT = 200;
    public const MAX_DECIMALS = 2;
    private const FILE_STEM = '/^[A-Za-z0-9_-]{1,80}$/';

    /**
     * @param list<ExportTable> $tables
     * @param ?string $source Quellenangabe unter jeder Tabelle, etwa für Werte der Wetterstation (SPEC 7.5)
     */
    public function __construct(
        public string $title,
        public string $fileStem,
        public array $tables,
        public ?string $source = null,
    ) {
    }

    public function fileName(): string
    {
        return $this->fileStem . '.xlsx';
    }

    /**
     * Prüft den Rumpf vollständig; alles Unerwartete führt zu null statt zu einer halben Datei.
     */
    public static function parse(mixed $title, mixed $fileStem, mixed $tables, mixed $source = null): ?self
    {
        if (
            !self::isText($title)
            || ($source !== null && !self::isText($source))
            || !is_string($fileStem)
            || preg_match(self::FILE_STEM, $fileStem) !== 1
            || !is_array($tables)
            || !array_is_list($tables)
            || $tables === []
            || count($tables) > self::MAX_TABLES
        ) {
            return null;
        }
        $parsed = [];
        foreach ($tables as $table) {
            $one = self::table($table);
            if ($one === null) {
                return null;
            }
            $parsed[] = $one;
        }

        return new self($title, $fileStem, $parsed, $source);
    }

    private static function table(mixed $table): ?ExportTable
    {
        if (!is_array($table)) {
            return null;
        }
        $name = $table['name'] ?? null;
        $headerRows = $table['header_rows'] ?? null;
        $rows = $table['rows'] ?? null;
        if (
            !self::isText($name)
            || !is_int($headerRows)
            || !is_array($rows)
            || !array_is_list($rows)
            || count($rows) > self::MAX_ROWS
            || $headerRows < 0
            || $headerRows > count($rows)
        ) {
            return null;
        }
        $parsedRows = [];
        foreach ($rows as $row) {
            $cells = self::row($row);
            if ($cells === null) {
                return null;
            }
            $parsedRows[] = $cells;
        }

        return new ExportTable($name, $headerRows, $parsedRows);
    }

    /**
     * @return list<string|ExportNumber|null>|null
     */
    private static function row(mixed $row): ?array
    {
        if (!is_array($row) || !array_is_list($row) || count($row) > self::MAX_COLUMNS) {
            return null;
        }
        $cells = [];
        foreach ($row as $cell) {
            if ($cell === null || (is_string($cell) && mb_strlen($cell) <= self::MAX_TEXT)) {
                $cells[] = $cell;
                continue;
            }
            $number = self::number($cell);
            if ($number === null) {
                return null;
            }
            $cells[] = $number;
        }

        return $cells;
    }

    private static function number(mixed $cell): ?ExportNumber
    {
        if (!is_array($cell)) {
            return null;
        }
        $scaled = $cell['scaled'] ?? null;
        $decimals = $cell['decimals'] ?? null;
        if (!is_int($scaled) || !is_int($decimals) || $decimals < 0 || $decimals > self::MAX_DECIMALS) {
            return null;
        }

        return new ExportNumber($scaled, $decimals);
    }

    /** @phpstan-assert-if-true string $value */
    private static function isText(mixed $value): bool
    {
        return is_string($value) && trim($value) !== '' && mb_strlen($value) <= self::MAX_TEXT;
    }
}
