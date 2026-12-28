<?php

declare(strict_types=1);

namespace Gradmesser\Maintenance;

use JsonException;

/**
 * Zeigt die Antwort von bin/maintenance im Terminal: Datensätze als Tabelle,
 * Logzeilen als Zeilen, den Status als Liste. Werte bleiben vollständig.
 */
final class TableFormatter
{
    /**
     * @param array<mixed> $data
     */
    public static function render(array $data): string
    {
        if ($data === []) {
            return "Keine Einträge.\n";
        }
        if (!array_is_list($data)) {
            return self::pairs($data);
        }
        if (array_filter($data, 'is_array') === []) {
            return implode("\n", array_map(self::cell(...), $data)) . "\n";
        }

        return self::table(array_values(array_filter($data, 'is_array')));
    }

    /**
     * @param array<mixed> $data
     */
    private static function pairs(array $data): string
    {
        $width = max(0, ...array_map(static fn ($key): int => mb_strwidth((string) $key), array_keys($data)));
        $lines = [];
        foreach ($data as $key => $value) {
            $lines[] = self::pad((string) $key, $width) . '  ' . self::cell($value);
        }

        return implode("\n", $lines) . "\n";
    }

    /**
     * @param list<array<mixed>> $rows
     */
    private static function table(array $rows): string
    {
        $columns = array_keys($rows[0]);
        $cells = array_map(
            static fn (array $row): array => array_map(
                static fn ($column): string => self::cell($row[$column] ?? null),
                $columns,
            ),
            $rows,
        );
        $header = array_map(static fn ($column): string => (string) $column, $columns);
        $widths = [];
        foreach ($header as $index => $title) {
            $lengths = array_map(static fn (array $line): int => mb_strwidth($line[$index]), $cells);
            $widths[$index] = max(mb_strwidth($title), ...$lengths);
        }
        $render = static fn (array $line): string => rtrim(implode('  ', array_map(
            static fn (string $cell, int $index): string => self::pad($cell, $widths[$index]),
            $line,
            array_keys($line),
        )));
        $rule = implode('  ', array_map(static fn (int $width): string => str_repeat('-', $width), $widths));

        return implode("\n", [$render($header), $rule, ...array_map($render, $cells)]) . "\n";
    }

    private static function cell(mixed $value): string
    {
        $text = match (true) {
            $value === null => '–',
            is_bool($value) => $value ? 'ja' : 'nein',
            is_array($value) => self::json($value),
            is_scalar($value) => (string) $value,
            default => '?',
        };

        // Zeilenumbrüche in Bemerkungen würden die Tabelle zerreißen.
        return str_replace(["\r\n", "\n", "\r"], ' ⏎ ', $text);
    }

    /**
     * @param array<mixed> $value
     */
    private static function json(array $value): string
    {
        try {
            return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (JsonException) {
            return '?';
        }
    }

    private static function pad(string $text, int $width): string
    {
        return $text . str_repeat(' ', max(0, $width - mb_strwidth($text)));
    }
}
