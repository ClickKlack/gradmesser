<?php

declare(strict_types=1);

namespace Gradmesser\Report;

/**
 * Ausschnitt der gewohnten Liste für den Datenexport (SPEC 8): Jahresspalten von
 * bis und die Blätter der gewählten Messgrößen.
 */
final readonly class ReportColumns
{
    /**
     * @param list<'current'|'min'|'max'> $fields
     */
    public function __construct(
        public int $firstYear,
        public int $lastYear,
        public array $fields,
    ) {
    }
}
