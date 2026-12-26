<?php

declare(strict_types=1);

namespace Gradmesser\Import;

use RuntimeException;

/**
 * Die Quelldatei passt nicht zum erwarteten Aufbau. Nennt alle gefundenen Probleme
 * mit Zelle oder Zeile, damit sie in einem Durchgang behoben werden können.
 */
final class ImportException extends RuntimeException
{
    /**
     * @param list<string> $problems
     */
    public function __construct(public readonly array $problems)
    {
        parent::__construct("Import nicht möglich:\n- " . implode("\n- ", $problems));
    }
}
