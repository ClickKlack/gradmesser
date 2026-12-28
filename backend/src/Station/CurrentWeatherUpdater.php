<?php

declare(strict_types=1);

namespace Gradmesser\Station;

use DateInterval;
use DateTimeImmutable;
use Gradmesser\Database\Timestamp;
use Gradmesser\Repository\CurrentWeatherRepository;
use Gradmesser\Repository\TransactionRunner;

/**
 * Holt die Werte für das aktuelle Wetter (SPEC 7.5): Lufttemperatur und Extreme
 * der letzten zehn Minuten aus 10_minutes/…/now/, dazu auf Wunsch den Wettercode
 * aus der Wettermeldung. Die Dateien sind klein und enthalten nur den heutigen Tag
 * (UTC); gespeichert bleibt deshalb, was frühere Abrufe geholt haben.
 */
final class CurrentWeatherUpdater
{
    private const TEMPERATURE = '10_minutes/air_temperature/now/';
    private const EXTREMES = '10_minutes/extreme_temperature/now/';
    /** So lange bleiben Zehnminutenwerte; ein Zeitraum zwischen Stichtagen ist kürzer. */
    private const KEEP_DAYS = 14;

    private readonly ArchiveDownload $download;

    /**
     * @param string $temporaryDirectory für die geladenen ZIP-Dateien, nie im Webroot
     */
    public function __construct(
        private readonly DwdClient $dwd,
        private readonly CurrentWeatherRepository $weather,
        private readonly TransactionRunner $transactions,
        string $temporaryDirectory,
    ) {
        $this->download = new ArchiveDownload($dwd, $temporaryDirectory);
    }

    /**
     * Erst die Temperaturen, dann die Meldung: Fällt nur die Meldung aus, sind die
     * Temperaturen trotzdem aktuell.
     *
     * @return array{temperatures: int, extremes: int, reports: int}
     */
    public function update(StationId $id, ?WeatherReportId $report, DateTimeImmutable $now): array
    {
        $temperatures = $this->download->open(
            self::TEMPERATURE,
            '10minutenwerte_TU_' . $id->value . '_now.zip',
            fn (DwdArchive $archive): int => $this->transactions->run(
                fn (): int => $this->weather->saveTemperatures($id->value, TenMinuteValues::temperatures($archive)),
            ),
        );
        $extremes = $this->download->open(
            self::EXTREMES,
            '10minutenwerte_extrema_temp_' . $id->value . '_now.zip',
            fn (DwdArchive $archive): int => $this->transactions->run(
                fn (): int => $this->weather->saveExtremes($id->value, TenMinuteValues::extremes($archive)),
            ),
        );
        $this->weather->pruneBefore(Timestamp::format($now->sub(new DateInterval('P' . self::KEEP_DAYS . 'D'))));
        $reports = 0;
        if ($report !== null) {
            $parsed = WeatherReports::parse($this->dwd->weatherReport($report));
            $reports = $this->transactions->run(fn (): int => $this->weather->saveReports($report->value, $parsed));
        }

        return ['temperatures' => $temperatures, 'extremes' => $extremes, 'reports' => $reports];
    }
}
