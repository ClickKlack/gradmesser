<?php

declare(strict_types=1);

namespace Gradmesser\Backup;

use DateTimeImmutable;
use PDO;

/**
 * Spielt eine Sicherung zurück. Vorher wird der aktuelle Stand gesichert, damit
 * sich auch eine Rücksicherung rückgängig machen lässt.
 */
final class RestoreService
{
    /**
     * @return string Datei mit dem Stand vor der Rücksicherung
     */
    public function restore(
        string $backupFile,
        string $databasePath,
        string $backupDirectory,
        DateTimeImmutable $now,
    ): string {
        BackupService::verify($backupFile);
        if (!is_dir($backupDirectory) || !is_writable($backupDirectory)) {
            throw new BackupException('Ordner für Sicherungen fehlt oder ist nicht beschreibbar: ' . $backupDirectory);
        }
        $safety = rtrim($backupDirectory, '/') . '/before-restore-' . $now->format('Y-m-d\THis') . '.sqlite';
        if (is_file($databasePath)) {
            $current = new PDO('sqlite:' . $databasePath, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $current->prepare('VACUUM INTO ?')->execute([$safety]);
            unset($current);
        }
        // Erst daneben kopieren, dann umbenennen: Die Datenbank ist nie halb geschrieben.
        $temporary = $databasePath . '.restore';
        // Die PHP-Warnung ersetzt eine eigene Meldung mit dem Pfad.
        if (!@copy($backupFile, $temporary) || !@rename($temporary, $databasePath)) {
            if (is_file($temporary)) {
                unlink($temporary);
            }
            throw new BackupException('Rücksicherung ließ sich nicht schreiben: ' . $databasePath);
        }
        BackupService::verify($databasePath);

        return $safety;
    }
}
