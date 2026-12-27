<?php

declare(strict_types=1);

namespace Gradmesser\Export;

/** Eine Tabelle der Ansicht; die ersten $headerRows Zeilen sind Kopfzeilen. */
final readonly class ExportTable
{
    /**
     * @param list<list<string|ExportNumber|null>> $rows
     */
    public function __construct(
        public string $name,
        public int $headerRows,
        public array $rows,
    ) {
    }
}
