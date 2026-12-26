<?php

declare(strict_types=1);

namespace Gradmesser\Database;

use PDO;
use RuntimeException;

/**
 * Öffnet die SQLite-Datenbank mit den Vorgaben aus SPEC 3.2.
 */
final class ConnectionFactory
{
    /** WAL ist auf Netzlaufwerken mancher Hoster unsicher, deshalb DELETE als Standard. */
    public const DEFAULT_JOURNAL_MODE = 'DELETE';
    public const JOURNAL_MODES = ['DELETE', 'TRUNCATE', 'PERSIST', 'WAL'];
    public const IN_MEMORY = ':memory:';

    private const BUSY_TIMEOUT_MS = 5000;

    public static function create(string $path, string $journalMode = self::DEFAULT_JOURNAL_MODE): PDO
    {
        $journalMode = strtoupper($journalMode);
        if (!in_array($journalMode, self::JOURNAL_MODES, true)) {
            throw new RuntimeException(
                'Ungültiger journal_mode: ' . $journalMode . '. Erlaubt: ' . implode(', ', self::JOURNAL_MODES)
            );
        }
        if ($path !== self::IN_MEMORY && !is_dir(dirname($path))) {
            // Der Pfad hilft beim Einrichten. Im Browser erscheint die Meldung nie,
            // public/index.php schreibt sie nur ins Server-Log.
            throw new RuntimeException(
                'Der Ordner für die Datenbank fehlt: ' . dirname($path) . '. Bitte database_path prüfen.'
            );
        }

        $pdo = new PDO('sqlite:' . $path, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_STRINGIFY_FETCHES => false,
        ]);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA busy_timeout = ' . self::BUSY_TIMEOUT_MS);
        if ($path !== self::IN_MEMORY) {
            // Eine Datenbank im Speicher kennt nur MEMORY, dort ist die Einstellung bedeutungslos.
            $pdo->exec('PRAGMA journal_mode = ' . $journalMode);
        }

        return $pdo;
    }
}
