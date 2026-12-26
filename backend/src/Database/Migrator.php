<?php

declare(strict_types=1);

namespace Gradmesser\Database;

use Gradmesser\Clock\Clock;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Führt die Migrationen aus backend/migrations der Reihe nach aus.
 *
 * Jede Migration läuft in einer eigenen Transaktion und wird mit Prüfsumme
 * vermerkt. Migrationen sind nach dem Merge unveränderlich (CLAUDE.md, Kapitel 5),
 * deshalb bricht der Lauf ab, wenn eine bereits ausgeführte Datei sich geändert
 * hat oder fehlt.
 */
final class Migrator
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly string $directory,
        private readonly Clock $clock,
    ) {
    }

    /**
     * @return list<Migration> ausgeführte Migrationen dieses Laufs
     */
    public function migrate(): array
    {
        $this->ensureMigrationTable();
        $applied = [];
        foreach ($this->pending() as $migration) {
            $this->apply($migration);
            $applied[] = $migration;
        }

        return $applied;
    }

    /**
     * @return list<Migration>
     */
    public function pending(): array
    {
        $this->ensureMigrationTable();
        $done = $this->appliedChecksums();
        $available = $this->available();

        foreach ($done as $version => $checksum) {
            if (!isset($available[$version])) {
                throw new RuntimeException(sprintf('Die ausgeführte Migration %04d fehlt im Ordner.', $version));
            }
            if ($available[$version]->checksum() !== $checksum) {
                throw new RuntimeException(sprintf(
                    'Die Migration %s wurde nach dem Ausführen geändert. Korrekturen bitte als neue Migration.',
                    $available[$version]->label()
                ));
            }
        }

        return array_values(array_filter(
            $available,
            static fn (Migration $migration): bool => !isset($done[$migration->version])
        ));
    }

    /**
     * @return array<int, Migration> nach Version sortiert
     */
    private function available(): array
    {
        $migrations = [];
        foreach (glob($this->directory . '/*.sql') ?: [] as $path) {
            $migration = Migration::fromFile($path);
            if (isset($migrations[$migration->version])) {
                throw new RuntimeException(sprintf('Die Nummer %04d ist doppelt vergeben.', $migration->version));
            }
            $migrations[$migration->version] = $migration;
        }
        ksort($migrations);

        return $migrations;
    }

    /**
     * @return array<int, string> Version => Prüfsumme
     */
    private function appliedChecksums(): array
    {
        $rows = $this->pdo->query('SELECT version, checksum FROM schema_migrations ORDER BY version');
        $checksums = [];
        foreach ($rows ?: [] as $row) {
            /** @var array{version: int, checksum: string} $row */
            $checksums[(int) $row['version']] = $row['checksum'];
        }

        return $checksums;
    }

    private function apply(Migration $migration): void
    {
        $this->pdo->beginTransaction();
        try {
            $this->pdo->exec($migration->sql);
            $statement = $this->pdo->prepare(
                'INSERT INTO schema_migrations (version, name, checksum, applied_at) VALUES (?, ?, ?, ?)'
            );
            $statement->execute([
                $migration->version,
                $migration->name,
                $migration->checksum(),
                Timestamp::format($this->clock->now()),
            ]);
            $this->pdo->commit();
        } catch (Throwable $exception) {
            $this->pdo->rollBack();
            throw new RuntimeException(
                'Die Migration ' . $migration->label() . ' ist fehlgeschlagen: ' . $exception->getMessage(),
                0,
                $exception
            );
        }
    }

    private function ensureMigrationTable(): void
    {
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS schema_migrations (
                version    INTEGER PRIMARY KEY,
                name       TEXT NOT NULL,
                checksum   TEXT NOT NULL,
                applied_at TEXT NOT NULL
            )'
        );
    }
}
