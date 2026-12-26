<?php

declare(strict_types=1);

namespace Gradmesser\Repository;

use Gradmesser\Clock\Clock;
use Gradmesser\Database\Timestamp;
use PDO;

/**
 * Zugriff auf die Tabelle settings: Werte, die der Admin in der App ändert.
 */
final class SettingsRepository
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly Clock $clock,
    ) {
    }

    public function get(string $key): ?string
    {
        $statement = $this->pdo->prepare('SELECT value FROM settings WHERE key = ?');
        $statement->execute([$key]);
        $value = $statement->fetchColumn();

        return is_string($value) ? $value : null;
    }

    public function set(string $key, string $value): void
    {
        $this->pdo->prepare(
            'INSERT INTO settings (key, value, updated_at) VALUES (?, ?, ?)
             ON CONFLICT (key) DO UPDATE SET value = excluded.value, updated_at = excluded.updated_at'
        )->execute([$key, $value, Timestamp::format($this->clock->now())]);
    }
}
