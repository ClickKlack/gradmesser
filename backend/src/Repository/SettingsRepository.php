<?php

declare(strict_types=1);

namespace Gradmesser\Repository;

use PDO;

/**
 * Zugriff auf die Tabelle settings: Werte, die der Admin in der App ändert.
 */
final class SettingsRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function get(string $key): ?string
    {
        $statement = $this->pdo->prepare('SELECT value FROM settings WHERE key = ?');
        $statement->execute([$key]);
        $value = $statement->fetchColumn();

        return is_string($value) ? $value : null;
    }
}
