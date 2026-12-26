<?php

declare(strict_types=1);

namespace Gradmesser\Backup;

use RuntimeException;

/** Sicherung oder Rücksicherung ist nicht möglich; die Meldung nennt den Grund. */
final class BackupException extends RuntimeException
{
}
