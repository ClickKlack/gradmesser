<?php

declare(strict_types=1);

namespace Gradmesser\Environment;

/**
 * Prüft eine ausgehende HTTPS-Verbindung. Als Schnittstelle, damit Tests kein Netz brauchen.
 */
interface HttpProbe
{
    /**
     * @return string|null null bei Erfolg, sonst eine kurze Fehlerbeschreibung
     */
    public function check(string $url, int $timeoutSeconds): ?string;
}
