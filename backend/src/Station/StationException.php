<?php

declare(strict_types=1);

namespace Gradmesser\Station;

use RuntimeException;

/**
 * Abruf oder Lesen der Daten der Wetterstation schlug fehl. Erscheint nur im
 * Admin-Bereich; Erfassung und Auswertung laufen weiter (SPEC 7.5).
 */
final class StationException extends RuntimeException
{
}
