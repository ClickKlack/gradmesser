<?php

declare(strict_types=1);

namespace Gradmesser\Deploy;

use RuntimeException;

/**
 * Abbruch des Deployments mit einer Meldung für den Menschen. Enthält nie
 * Zugangsdaten.
 */
final class DeployException extends RuntimeException
{
}
