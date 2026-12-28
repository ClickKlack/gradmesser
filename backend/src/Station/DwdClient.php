<?php

declare(strict_types=1);

namespace Gradmesser\Station;

use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Zugriff auf das Climate Data Center des DWD (SPEC 7.5). Jeder Abruf hat ein
 * Zeitlimit, damit ein hängender Server den Cron nicht aufhält.
 */
final class DwdClient
{
    public const BASE_URL = 'https://opendata.dwd.de/climate_environment/CDC/observations_germany/climate/';
    public const TIMEOUT_SECONDS = 20;

    public function __construct(private readonly HttpClientInterface $http)
    {
    }

    /**
     * Name der ersten Datei im Verzeichnis, die zum Muster passt, sonst NULL. Der
     * historische Name enthält das Enddatum und steht deshalb nirgends fest.
     */
    public function findFile(string $directory, string $pattern): ?string
    {
        $listing = $this->get($directory)->getContent();
        if (preg_match('/href="(' . $pattern . ')"/', $listing, $match) !== 1) {
            return null;
        }

        return $match[1];
    }

    public function download(string $directory, string $file, string $target): void
    {
        $handle = fopen($target, 'wb');
        if ($handle === false) {
            throw new StationException('Zwischendatei für den Abruf ließ sich nicht anlegen.');
        }
        try {
            $response = $this->get($directory . $file);
            foreach ($this->http->stream($response) as $chunk) {
                fwrite($handle, $chunk->getContent());
            }
        } catch (ExceptionInterface $exception) {
            throw new StationException('Abruf beim DWD schlug fehl: ' . $exception->getMessage());
        } finally {
            fclose($handle);
        }
    }

    private function get(string $path): \Symfony\Contracts\HttpClient\ResponseInterface
    {
        try {
            $response = $this->http->request('GET', self::BASE_URL . $path, [
                'timeout' => self::TIMEOUT_SECONDS,
                'max_duration' => self::TIMEOUT_SECONDS,
            ]);
            if ($response->getStatusCode() !== 200) {
                throw new StationException("Der DWD antwortet mit {$response->getStatusCode()} für {$path}.");
            }

            return $response;
        } catch (ExceptionInterface $exception) {
            throw new StationException('Abruf beim DWD schlug fehl: ' . $exception->getMessage());
        }
    }
}
