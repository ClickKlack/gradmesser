<?php

declare(strict_types=1);

namespace Gradmesser\Cli;

use RuntimeException;

/**
 * Falscher Aufruf eines Befehls. Führt zur Aufrufhilfe und Exitcode 2.
 */
final class UsageException extends RuntimeException
{
}
