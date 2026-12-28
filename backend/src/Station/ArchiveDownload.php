<?php

declare(strict_types=1);

namespace Gradmesser\Station;

/**
 * Lädt ein ZIP des DWD in eine Zwischendatei, gibt es zur Verarbeitung weiter und
 * löscht die Datei danach in jedem Fall.
 */
final class ArchiveDownload
{
    /**
     * @param string $temporaryDirectory für die geladenen ZIP-Dateien, nie im Webroot
     */
    public function __construct(
        private readonly DwdClient $dwd,
        private readonly string $temporaryDirectory,
    ) {
    }

    /**
     * @template T
     * @param callable(DwdArchive): T $work
     * @return T
     */
    public function open(string $directory, string $file, callable $work): mixed
    {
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

            return $work($archive);
        } finally {
            unset($archive);
            unlink($target);
        }
    }
}
