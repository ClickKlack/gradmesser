<?php

declare(strict_types=1);

namespace Gradmesser\Backup;

use DateTimeImmutable;
use PDO;
use Throwable;

/**
 * Tägliche Sicherung der Datenbank (SPEC 9a). Konsistent über VACUUM INTO, das
 * auch bei laufender App einen in sich stimmigen Stand schreibt. Aufbewahrt
 * werden 30 Tages- und 12 Monatsstände.
 */
final class BackupService
{
    public const DAILY_KEEP = 30;
    public const MONTHLY_KEEP = 12;
    public const DAILY_PATTERN = '/^gradmesser-(\d{4}-\d{2}-\d{2})\.sqlite$/';
    public const DEPLOY_PATTERN = '/^gradmesser-deploy-\d{4}-\d{2}-\d{2}-\d{6}\.sqlite$/';
    public const MAINTENANCE_PATTERN = '/^gradmesser-maintenance-\d{4}-\d{2}-\d{2}-\d{6}\.sqlite$/';

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Schreibt den Stand des Tages $date (Ortszeit) und prüft ihn. Ein zweiter
     * Lauf am selben Tag ersetzt den ersten.
     */
    public function create(string $directory, string $date): string
    {
        return $this->write($directory, 'gradmesser-' . $date . '.sqlite');
    }

    /**
     * Eigene Sicherung vor einem Deployment (SPEC 13.7). Der Name passt nicht zum
     * Muster der Tagesstände, deshalb räumt prune() sie nie weg.
     */
    public function createBeforeDeploy(string $directory, DateTimeImmutable $localNow): string
    {
        return $this->write($directory, 'gradmesser-deploy-' . $localNow->format('Y-m-d-His') . '.sqlite');
    }

    /**
     * Sicherung vor einer Korrektur per bin/prod-write (SPEC 13.8). Auch sie fällt
     * nicht unter das Muster der Tagesstände und bleibt beim Aufräumen liegen.
     */
    public function createBeforeMaintenance(string $directory, DateTimeImmutable $localNow): string
    {
        return $this->write($directory, 'gradmesser-maintenance-' . $localNow->format('Y-m-d-His') . '.sqlite');
    }

    /**
     * Art einer Sicherung nach ihrem Namen; NULL für jede andere Datei.
     *
     * @return 'daily'|'deploy'|'maintenance'|null
     */
    public static function kindOf(string $file): ?string
    {
        return match (true) {
            preg_match(self::DAILY_PATTERN, $file) === 1 => 'daily',
            preg_match(self::DEPLOY_PATTERN, $file) === 1 => 'deploy',
            preg_match(self::MAINTENANCE_PATTERN, $file) === 1 => 'maintenance',
            default => null,
        };
    }

    /**
     * Sicherungen vor Deployments, neueste zuerst. Ein Rollback bietet die neueste an.
     *
     * @return list<string> Dateinamen
     */
    public static function deployBackups(string $directory): array
    {
        $files = array_values(array_filter(
            scandir($directory) ?: [],
            static fn (string $file): bool => preg_match(self::DEPLOY_PATTERN, $file) === 1,
        ));
        rsort($files);

        return $files;
    }

    private function write(string $directory, string $fileName): string
    {
        self::assertDirectory($directory);
        $target = rtrim($directory, '/') . '/' . $fileName;
        $temporary = $target . '.tmp';
        if (is_file($temporary)) {
            unlink($temporary);
        }
        try {
            $this->pdo->prepare('VACUUM INTO ?')->execute([$temporary]);
            self::verify($temporary);
        } catch (Throwable $exception) {
            if (is_file($temporary)) {
                unlink($temporary);
            }
            throw $exception instanceof BackupException
                ? $exception
                : new BackupException('Sicherung fehlgeschlagen: ' . $exception->getMessage(), 0, $exception);
        }
        // Die PHP-Warnung ersetzt eine eigene Meldung mit dem Pfad.
        if (!@rename($temporary, $target)) {
            unlink($temporary);
            throw new BackupException('Sicherung ließ sich nicht ablegen: ' . $target);
        }

        return $target;
    }

    /**
     * Entfernt Stände außerhalb der Aufbewahrung. Behalten werden die 30 neuesten
     * Tage und für die 12 neuesten Monate jeweils der erste Stand des Monats.
     *
     * @return list<string> gelöschte Dateinamen
     */
    public function prune(string $directory): array
    {
        self::assertDirectory($directory);
        $dates = [];
        foreach (scandir($directory) ?: [] as $file) {
            if (preg_match(self::DAILY_PATTERN, $file, $match) === 1) {
                $dates[$match[1]] = $file;
            }
        }
        krsort($dates);
        $keep = array_slice(array_keys($dates), 0, self::DAILY_KEEP);
        $firstOfMonth = [];
        foreach (array_keys($dates) as $date) {
            $firstOfMonth[substr($date, 0, 7)] = $date;
        }
        krsort($firstOfMonth);
        $keep = [...$keep, ...array_slice(array_values($firstOfMonth), 0, self::MONTHLY_KEEP)];
        $deleted = [];
        foreach ($dates as $date => $file) {
            if (!in_array($date, $keep, true)) {
                unlink(rtrim($directory, '/') . '/' . $file);
                $deleted[] = $file;
            }
        }
        sort($deleted);

        return $deleted;
    }

    /**
     * Öffnet eine Sicherung und prüft, ob sie lesbar und vollständig ist.
     */
    public static function verify(string $file): void
    {
        if (!is_file($file)) {
            throw new BackupException('Sicherung nicht gefunden: ' . $file);
        }
        try {
            $copy = new PDO('sqlite:' . $file, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $check = $copy->query('PRAGMA integrity_check');
            $result = $check === false ? null : $check->fetchColumn();
            $tables = $copy->query("SELECT count(*) FROM sqlite_master WHERE type = 'table' AND name = 'readings'");
            $hasReadings = $tables !== false && (int) $tables->fetchColumn() === 1;
        } catch (Throwable $exception) {
            throw new BackupException('Sicherung ist nicht lesbar: ' . $file, 0, $exception);
        }
        if ($result !== 'ok' || !$hasReadings) {
            throw new BackupException('Sicherung ist beschädigt oder keine Gradmesser-Datenbank: ' . $file);
        }
    }

    /** Lokaler Tag als „YYYY-MM-DD“ für den Dateinamen. */
    public static function dateOf(DateTimeImmutable $localNow): string
    {
        return $localNow->format('Y-m-d');
    }

    private static function assertDirectory(string $directory): void
    {
        if (!is_dir($directory) || !is_writable($directory)) {
            throw new BackupException('Ordner für Sicherungen fehlt oder ist nicht beschreibbar: ' . $directory);
        }
    }
}
