<?php

declare(strict_types=1);

namespace Gradmesser\Station;

use InvalidArgumentException;

/**
 * Stations-ID beim DWD, immer fünfstellig wie in den Dateinamen (SPEC 7.5).
 */
final readonly class StationId
{
    private function __construct(public string $value)
    {
    }

    /**
     * @throws InvalidArgumentException mit dem Fehlercode station_id_invalid
     */
    public static function fromInput(string $input): self
    {
        $digits = trim($input);
        if (preg_match('/^\d{1,5}$/', $digits) !== 1 || (int) $digits === 0) {
            throw new InvalidArgumentException('station_id_invalid');
        }

        return new self(str_pad($digits, 5, '0', STR_PAD_LEFT));
    }
}
