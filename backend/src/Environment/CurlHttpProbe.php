<?php

declare(strict_types=1);

namespace Gradmesser\Environment;

/**
 * Echte Verbindung per curl. Lädt nur die Kopfzeilen, nicht den Inhalt.
 */
final class CurlHttpProbe implements HttpProbe
{
    public function check(string $url, int $timeoutSeconds): ?string
    {
        $handle = curl_init($url);
        curl_setopt_array($handle, [
            CURLOPT_NOBODY => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeoutSeconds,
            CURLOPT_CONNECTTIMEOUT => $timeoutSeconds,
            CURLOPT_FOLLOWLOCATION => true,
        ]);
        $ok = curl_exec($handle) !== false;
        $error = curl_error($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);

        if (!$ok) {
            return $error !== '' ? $error : 'keine Verbindung';
        }

        return $status >= 200 && $status < 400 ? null : 'Antwort ' . $status;
    }
}
