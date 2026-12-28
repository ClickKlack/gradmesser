<?php

declare(strict_types=1);

namespace Gradmesser\Station;

use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Zugriff auf das Climate Data Center des DWD (SPEC 7.5). Jeder Abruf hat ein
 * Zeitlimit, damit ein hängender Server den Cron nicht aufhält.
 */
final class DwdClient
{
    public const BASE_URL = 'https://opendata.dwd.de/climate_environment/CDC/observations_germany/climate/';
    public const WEATHER_REPORT_URL = 'https://opendata.dwd.de/weather/weather_reports/poi/';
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
        $listing = $this->content($this->get(self::BASE_URL, $directory));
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
            $response = $this->get(self::BASE_URL, $directory . $file);
            foreach ($this->http->stream($response) as $chunk) {
                fwrite($handle, $chunk->getContent());
            }
        } catch (ExceptionInterface $exception) {
            throw new StationException('Abruf beim DWD schlug fehl: ' . $exception->getMessage());
        } finally {
            fclose($handle);
        }
    }

    /** Die Wettermeldung einer Kennung als Text, etwa 10488-BEOB.csv. */
    public function weatherReport(WeatherReportId $id): string
    {
        return $this->content($this->get(self::WEATHER_REPORT_URL, $id->value . '-BEOB.csv'));
    }

    private function content(ResponseInterface $response): string
    {
        try {
            return $response->getContent();
        } catch (ExceptionInterface $exception) {
            throw new StationException('Abruf beim DWD schlug fehl: ' . $exception->getMessage());
        }
    }

    private function get(string $base, string $path): ResponseInterface
    {
        try {
            $response = $this->http->request('GET', $base . $path, [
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
