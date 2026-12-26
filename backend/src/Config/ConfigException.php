<?php

declare(strict_types=1);

namespace Gradmesser\Config;

use RuntimeException;

/**
 * Die Konfiguration fehlt oder ist unvollständig.
 *
 * Die Meldung nennt nur Schlüssel, nie Werte oder Pfade, damit sie gefahrlos
 * auf der Kommandozeile erscheinen darf.
 */
final class ConfigException extends RuntimeException
{
}
