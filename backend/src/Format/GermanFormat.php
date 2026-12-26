<?php

declare(strict_types=1);

namespace Gradmesser\Format;

use Gradmesser\Calendar\ReadingDate;

/**
 * Deutsche Schreibweise für Mails, Exporte und Kommandozeile (SPEC 3.3 und 6.2).
 */
final class GermanFormat
{
    /** Echtes Minuszeichen statt Bindestrich (SPEC 6.2). */
    private const MINUS = "\u{2212}";

    /**
     * Zehntelgrad als „−3,7 °C“. Fehlt der Wert, erscheint ein Gedankenstrich.
     */
    public static function temperature(?int $tenths, bool $withUnit = true): string
    {
        if ($tenths === null) {
            return '–';
        }
        $text = ($tenths < 0 ? self::MINUS : '') . intdiv(abs($tenths), 10) . ',' . abs($tenths) % 10;

        return $withUnit ? $text . ' °C' : $text;
    }

    public static function number(int $value): string
    {
        return number_format($value, 0, ',', '.');
    }

    public static function date(ReadingDate $date): string
    {
        return sprintf('%02d.%02d.%04d', $date->day(), $date->month, $date->year);
    }

    public static function dayAndMonth(ReadingDate $date): string
    {
        return sprintf('%02d.%02d.', $date->day(), $date->month);
    }
}
