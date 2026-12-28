<?php

declare(strict_types=1);

namespace Gradmesser\Station;

use Gradmesser\Repository\StationValueRepository;
use Gradmesser\Repository\TransactionRunner;
use Gradmesser\Settings\StationSetting;

/**
 * Lädt die Daten der Wetterstation (SPEC 7.5): auf Wunsch zuerst das historische
 * Archiv, danach immer recent/. Jedes Archiv wird in einer Transaktion gespeichert,
 * damit ein Abbruch keinen halben Stand hinterlässt.
 */
final class StationUpdater
{
    private const DAILY = 'daily/kl/';
    private const HOURLY = 'hourly/air_temperature/';

    /**
     * @param string $temporaryDirectory für die geladenen ZIP-Dateien, nie im Webroot
     */
    public function __construct(
        private readonly DwdClient $dwd,
        private readonly StationValueRepository $values,
        private readonly StationSetting $setting,
        private readonly TransactionRunner $transactions,
        private readonly string $temporaryDirectory,
    ) {
    }

    /**
     * @return array{daily: int, hourly: int}
     */
    public function update(StationId $id, bool $historical, string $today): array
    {
        $dates = $this->hourlyDates();
        $counts = ['daily' => 0, 'hourly' => 0];
        $folders = $historical ? ['historical/', 'recent/'] : ['recent/'];
        foreach ($folders as $folder) {
            $suffix = $folder === 'historical/' ? '_\d{8}_\d{8}_hist\.zip' : '_akt\.zip';
            $daily = $this->withArchive(self::DAILY . $folder, 'tageswerte_KL_' . $id->value . $suffix, true);
            $counts['daily'] += $daily(function (DwdArchive $archive) use ($id): int {
                $this->rename($archive);

                return $this->values->saveDaily($id->value, StationValues::daily($archive));
            });
            $hourly = $this->withArchive(self::HOURLY . $folder, 'stundenwerte_TU_' . $id->value . $suffix, false);
            $counts['hourly'] += $hourly(
                fn (DwdArchive $archive): int => $this->values->saveHourly(
                    $id->value,
                    StationValues::hourly($archive, $dates),
                ),
            );
        }
        if ($historical) {
            $this->setting->markHistoricalLoaded($id, $today);
        }

        return $counts;
    }

    /**
     * Lädt das passende Archiv und liefert eine Funktion, die es in einer Transaktion
     * verarbeitet. Tageswerte muss es geben; ohne Stundenwerte fehlt nur der Vergleich
     * für den Stichtagswert.
     *
     * @return callable(callable(DwdArchive): int): int
     */
    private function withArchive(string $directory, string $pattern, bool $required): callable
    {
        $file = $this->dwd->findFile($directory, $pattern);
        if ($file === null) {
            if ($required) {
                throw new StationException('Beim DWD gibt es kein Archiv ' . $directory . ' für diese Station. '
                    . 'Stimmt die Stations-ID?');
            }

            return static fn (): int => 0;
        }

        return function (callable $work) use ($directory, $file): int {
            // tempnam wiche bei fehlendem Ordner still ins System-Temp aus.
            $target = is_dir($this->temporaryDirectory) && is_writable($this->temporaryDirectory)
                ? tempnam($this->temporaryDirectory, 'gradmesser-dwd-')
                : false;
            if ($target === false) {
                throw new StationException('Zwischendatei für den Abruf ließ sich nicht anlegen.');
            }
            try {
                $this->dwd->download($directory, $file, $target);
                $archive = new DwdArchive($target);

                return $this->transactions->run(static fn (): int => $work($archive));
            } finally {
                unset($archive);
                unlink($target);
            }
        };
    }

    private function rename(DwdArchive $archive): void
    {
        $name = $archive->stationName();
        if ($name !== null) {
            $this->setting->setName($name);
        }
    }

    /**
     * @return array<string, true> UTC-Tage, an denen eine Ablesung mit Uhrzeit liegt
     */
    private function hourlyDates(): array
    {
        $dates = [];
        foreach ($this->values->readMoments() as $moment) {
            $dates[StationHour::nearest($moment['read_on'], $moment['reading_time'])->format('Y-m-d')] = true;
        }

        return $dates;
    }
}
