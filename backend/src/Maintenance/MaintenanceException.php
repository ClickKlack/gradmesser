<?php

declare(strict_types=1);

namespace Gradmesser\Maintenance;

use RuntimeException;

/**
 * Ungültige Anfrage an den Wartungszugriff; die Meldung ist für den Menschen gedacht.
 */
final class MaintenanceException extends RuntimeException
{
}
