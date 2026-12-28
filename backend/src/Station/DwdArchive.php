<?php

declare(strict_types=1);

namespace Gradmesser\Station;

use Generator;
use ZipArchive;

/**
 * Ein ZIP-Archiv des DWD. Gelesen wird zeilenweise direkt aus dem Archiv, damit
 * nichts entpackt wird und auch große Stundenwerte wenig Speicher brauchen.
 */
final class DwdArchive
{
    private readonly ZipArchive $zip;

    public function __construct(string $file)
    {
        $this->zip = new ZipArchive();
        if ($this->zip->open($file, ZipArchive::RDONLY) !== true) {
            throw new StationException('Das Archiv des DWD ließ sich nicht öffnen.');
        }
    }

    public function __destruct()
    {
        $this->zip->close();
    }

    /**
     * Zeilen der Produktdatei, Spalten nach den Namen der Kopfzeile.
     *
     * @return Generator<int, array<string, string>>
     */
    public function rows(): Generator
    {
        $header = null;
        foreach ($this->lines($this->entry('produkt_'), false) as $fields) {
            if ($header === null) {
                $header = $fields;
            } elseif (count($fields) === count($header)) {
                yield array_combine($header, $fields);
            }
        }
    }

    /** Aktueller Name laut Metadaten: die Zeile ohne Enddatum. */
    public function stationName(): ?string
    {
        $name = null;
        // Die Datei enthält danach eine zweite Tabelle mit den Betreibern.
        $inNames = false;
        foreach ($this->lines($this->entry('Metadaten_Stationsname'), true) as $fields) {
            if ($fields[0] === 'Stations_ID') {
                $inNames = ($fields[1] ?? '') === 'Stationsname';
            } elseif ($inNames && count($fields) >= 4 && $fields[3] === '') {
                $name = $fields[1];
            }
        }

        return $name;
    }

    /**
     * Zeitbezug der Stundenwerte je Zeitraum laut Metadaten. MEZ liegt eine Stunde
     * vor UTC; ältere Werte des DWD sind so angegeben.
     *
     * @return list<array{from: string, to: string, offset_hours: ?int}> offset_hours NULL bei unbekanntem Bezug
     */
    public function timeReferences(string $parameter): array
    {
        $references = [];
        foreach ($this->lines($this->entry('Metadaten_Parameter'), true) as $fields) {
            if (count($fields) < 9 || $fields[4] !== $parameter) {
                continue;
            }
            $references[] = ['from' => $fields[1], 'to' => $fields[2], 'offset_hours' => match (true) {
                str_contains($fields[8], 'MEZ') => 1,
                str_contains($fields[8], 'UTC') => 0,
                default => null,
            }];
        }

        return $references;
    }

    private function entry(string $prefix): string
    {
        for ($index = 0; $index < $this->zip->numFiles; $index++) {
            $name = (string) $this->zip->getNameIndex($index);
            if (str_starts_with($name, $prefix) && str_ends_with($name, '.txt')) {
                return $name;
            }
        }
        throw new StationException("Im Archiv des DWD fehlt {$prefix}….txt.");
    }

    /**
     * Felder je Zeile ohne Leerzeichen. Das Zeilenende „eor“ fällt weg, leere Felder
     * davor bleiben: Ein leeres Enddatum bedeutet „bis heute“.
     *
     * @return Generator<int, list<string>>
     */
    private function lines(string $entry, bool $latin1): Generator
    {
        $stream = $this->zip->getStream($entry);
        if ($stream === false) {
            throw new StationException("{$entry} ließ sich im Archiv nicht lesen.");
        }
        try {
            while (($line = fgets($stream)) !== false) {
                // Die Metadaten schreibt der DWD in Latin-1, die Produktdateien in ASCII.
                $line = trim($latin1 ? mb_convert_encoding($line, 'UTF-8', 'ISO-8859-1') : $line);
                if ($line !== '') {
                    yield self::fields($line);
                }
            }
        } finally {
            fclose($stream);
        }
    }

    /**
     * @return list<string>
     */
    private static function fields(string $line): array
    {
        $fields = array_map('trim', explode(';', $line));
        if (end($fields) === '' && prev($fields) === 'eor') {
            array_pop($fields);
        }
        if (end($fields) === 'eor') {
            array_pop($fields);
        }

        return $fields;
    }
}
