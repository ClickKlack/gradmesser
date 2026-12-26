<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Support;

use Gradmesser\Database\ConnectionFactory;
use Gradmesser\Database\Migrator;
use PDO;

/**
 * SQLite im Speicher mit den echten Migrationen (CLAUDE.md, Kapitel 4).
 */
final class TestDatabase
{
    public static function create(): PDO
    {
        $pdo = ConnectionFactory::create(ConnectionFactory::IN_MEMORY);
        (new Migrator($pdo, dirname(__DIR__, 2) . '/migrations', FixedClock::at('2026-01-01T00:00:00Z')))->migrate();

        return $pdo;
    }
}
