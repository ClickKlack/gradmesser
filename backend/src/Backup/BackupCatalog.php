<?php

declare(strict_types=1);

namespace Gradmesser\Backup;

use DateTimeImmutable;
use Gradmesser\Database\Timestamp;

/**
 * Die Sicherungen im Ordner backup_path, für bin/prod-read backups und
 * bin/prod-backup (SPEC 13.8). Herausgegeben wird nur, was nach Name eine
 * Sicherung ist; andere Dateien im Ordner bleiben unsichtbar.
 */
final class BackupCatalog
{
    public function __construct(private readonly ?string $directory)
    {
    }

    /**
     * Neueste zuerst. Der Zeitraum gilt für den Tag der letzten Änderung (UTC).
     *
     * @return list<array{name: string, kind: string, size_bytes: int, modified: string}>
     */
    public function entries(?string $from, ?string $to, int $limit): array
    {
        $entries = [];
        foreach (scandir($this->directory()) ?: [] as $name) {
            $kind = BackupService::kindOf($name);
            $path = $this->directory() . '/' . $name;
            if ($kind === null || !is_file($path)) {
                continue;
            }
            $modified = Timestamp::format(new DateTimeImmutable('@' . (int) filemtime($path)));
            $day = substr($modified, 0, 10);
            if (($from === null || $day >= $from) && ($to === null || $day <= $to)) {
                $entries[] = ['name' => $name, 'kind' => $kind, 'size_bytes' => (int) filesize($path),
                    'modified' => $modified];
            }
        }
        usort($entries, static fn (array $a, array $b): int
            => [$b['modified'], $b['name']] <=> [$a['modified'], $a['name']]);

        return array_slice($entries, 0, $limit);
    }

    /**
     * Pfad einer vorhandenen Sicherung. Der Name muss einem der Muster entsprechen,
     * damit kein Aufruf an andere Dateien kommt.
     */
    public function path(string $name): string
    {
        $path = $this->directory() . '/' . $name;
        if (BackupService::kindOf($name) === null || !is_file($path)) {
            throw new BackupException("Keine Sicherung: {$name}");
        }

        return $path;
    }

    private function directory(): string
    {
        if ($this->directory === null || !is_dir($this->directory)) {
            throw new BackupException('Ordner für Sicherungen fehlt. Bitte backup_path in config.php prüfen.');
        }

        return rtrim($this->directory, '/');
    }
}
