<?php

declare(strict_types=1);

namespace Gradmesser\Station;

use InvalidArgumentException;

/**
 * Kennung einer Wettermeldung des DWD, wie im Dateinamen „10488-BEOB.csv“
 * (SPEC 7.5): fünf Zeichen aus Ziffern, Großbuchstaben und Unterstrich.
 */
final readonly class WeatherReportId
{
    private function __construct(public string $value)
    {
    }

    /**
     * @throws InvalidArgumentException mit dem Fehlercode weather_report_id_invalid
     */
    public static function fromInput(string $input): self
    {
        $value = strtoupper(trim($input));
        if (preg_match('/^[A-Z0-9_]{5}$/', $value) !== 1) {
            throw new InvalidArgumentException('weather_report_id_invalid');
        }

        return new self($value);
    }
}
