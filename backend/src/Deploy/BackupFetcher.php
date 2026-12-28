<?php

declare(strict_types=1);

namespace Gradmesser\Deploy;

use Gradmesser\Backup\BackupException;
use Gradmesser\Backup\BackupService;
use JsonException;

/**
 * Holt Sicherungen vom Server nach local/prod-backups/ (SPEC 13.7 und 13.8). So
 * liegt eine Kopie außerhalb des Hosters. Eine Datei kommt erst unter ihrem Namen
 * an, wenn sie sich als vollständige Gradmesser-Datenbank öffnen lässt.
 */
final class BackupFetcher
{
    /** Ablage relativ zum Projektordner; local/ ist nie im Git. */
    public const LOCAL_DIRECTORY = 'local/prod-backups';

    public function __construct(
        private readonly RemoteShell $remote,
        private readonly string $projectRoot,
    ) {
    }

    /**
     * @return array{file: string, fetched: bool} fetched ist false, wenn die Kopie schon da war
     */
    public function fetch(string $name): array
    {
        if (BackupService::kindOf($name) === null) {
            throw new DeployException('Kein Name einer Sicherung: ' . $name);
        }
        $target = $this->directory() . '/' . $name;
        $file = self::LOCAL_DIRECTORY . '/' . $name;
        if (is_file($target) && self::isValid($target)) {
            return ['file' => $file, 'fetched' => false];
        }
        $partial = $target . '.part';
        file_put_contents($partial, $this->remote->backupFile($name));
        if (!self::isValid($partial)) {
            unlink($partial);
            throw new DeployException("Die Kopie von {$name} ist beschädigt und wurde verworfen.");
        }
        rename($partial, $target);

        return ['file' => $file, 'fetched' => true];
    }

    /**
     * Name der neuesten Sicherung auf dem Server, NULL ohne Sicherung.
     */
    public function newest(): ?string
    {
        try {
            $answer = json_decode(
                $this->remote->maintenance(['read', 'backups', '--limit=1']),
                true,
                512,
                JSON_THROW_ON_ERROR,
            );
        } catch (JsonException) {
            throw new DeployException('Der Server hat kein gültiges JSON geliefert.');
        }
        $name = is_array($answer) ? ($answer['data'][0]['name'] ?? null) : null;

        return is_string($name) ? $name : null;
    }

    private function directory(): string
    {
        $directory = rtrim($this->projectRoot, '/') . '/' . self::LOCAL_DIRECTORY;
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new DeployException('Ordner ' . self::LOCAL_DIRECTORY . ' ließ sich nicht anlegen.');
        }

        return $directory;
    }

    private static function isValid(string $file): bool
    {
        try {
            BackupService::verify($file);

            return true;
        } catch (BackupException) {
            return false;
        }
    }
}
