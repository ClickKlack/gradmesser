<?php

declare(strict_types=1);

namespace Gradmesser\Export;

use Gradmesser\Repository\StoredReading;
use Gradmesser\Translator;

/**
 * Flache Datenliste (SPEC 8): eine Zeile je Stichtag mit Uhrzeit und Bemerkung.
 * UTF-8 mit BOM, Semikolon und Dezimalkomma, damit ein deutsches Excel die Datei
 * per Doppelklick richtig öffnet.
 */
final class CsvExport
{
    public const MIME_TYPE = 'text/csv; charset=utf-8';
    private const BOM = "\u{FEFF}";
    private const SEPARATOR = ';';
    private const LINE_END = "\r\n";
    /** Zeichen, mit denen Excel eine Zelle als Formel deuten würde. */
    private const FORMULA_START = ['=', '+', '-', '@', "\t", "\r"];

    public function __construct(private readonly Translator $translator)
    {
    }

    /**
     * @param list<StoredReading> $readings schon nach dem Zeitraum gefiltert
     */
    public function build(array $readings, ExportFilter $filter): string
    {
        $lines = [$this->header($filter)];
        foreach ($readings as $reading) {
            $lines[] = self::row($reading, $filter);
        }

        return self::BOM . implode(self::LINE_END, $lines) . self::LINE_END;
    }

    public static function fileName(ExportFilter $filter): string
    {
        return 'Temperaturen_' . $filter->yearSpan() . '.csv';
    }

    private function header(ExportFilter $filter): string
    {
        $columns = [$this->translator->text('export_reading_date'), $this->translator->text('export_reading_time')];
        foreach ($filter->fields as $field) {
            $columns[] = $this->translator->text('export_field_' . $field);
        }
        $columns[] = $this->translator->text('export_read_on');
        $columns[] = $this->translator->text('export_note');

        return implode(self::SEPARATOR, array_map(self::text(...), $columns));
    }

    private static function row(StoredReading $reading, ExportFilter $filter): string
    {
        $values = [
            'current' => $reading->currentTenths,
            'min' => $reading->minTenths,
            'max' => $reading->maxTenths,
        ];
        $cells = [self::date($reading->readingDate), $reading->readingTime ?? ''];
        foreach ($filter->fields as $field) {
            $cells[] = self::tenths($values[$field]);
        }
        // Nur ein abweichender Tag ist eine Information; sonst bliebe die Spalte voller Wiederholungen.
        $cells[] = $reading->readOn !== null && $reading->readOn !== $reading->readingDate
            ? self::date($reading->readOn)
            : '';
        $cells[] = self::text($reading->note ?? '');

        return implode(self::SEPARATOR, $cells);
    }

    private static function date(string $isoDate): string
    {
        [$year, $month, $day] = explode('-', $isoDate);

        return "$day.$month.$year";
    }

    /** Bindestrich statt echtem Minus, damit Excel die Zahl als Zahl liest. */
    private static function tenths(?int $tenths): string
    {
        if ($tenths === null) {
            return '';
        }

        return ($tenths < 0 ? '-' : '') . intdiv(abs($tenths), 10) . ',' . abs($tenths) % 10;
    }

    /**
     * Freitext sicher machen: Ein vorangestelltes Hochkomma verhindert, dass Excel
     * ihn als Formel ausführt (SPEC 8); Anführungszeichen schützen Trenner und Umbrüche.
     */
    private static function text(string $value): string
    {
        if ($value !== '' && in_array($value[0], self::FORMULA_START, true)) {
            $value = "'" . $value;
        }
        if (strpbrk($value, self::SEPARATOR . "\"\r\n") === false) {
            return $value;
        }

        return '"' . str_replace('"', '""', $value) . '"';
    }
}
