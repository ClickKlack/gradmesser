<?php

declare(strict_types=1);

namespace Gradmesser\Export;

/** Zahl als ganze Zahl und Nachkommastellen: 123 mit 1 Stelle ist 12,3. */
final readonly class ExportNumber
{
    public function __construct(
        public int $scaled,
        public int $decimals,
    ) {
    }

    public function value(): float|int
    {
        return $this->decimals === 0 ? $this->scaled : $this->scaled / 10 ** $this->decimals;
    }

    /** Zahlenformat mit genau den angezeigten Nachkommastellen. */
    public function format(): string
    {
        return $this->decimals === 0 ? '0' : '0.' . str_repeat('0', $this->decimals);
    }
}
