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
    /**
     * Ab 3.38 sind die JSON-Funktionen immer eingebaut; Upsert (3.24) und VACUUM INTO
     * (3.27) für die Sicherung kommen damit sicher mit. Manche Hoster linken ihr PHP
     * noch gegen SQLite 3.7, dann scheitert sonst erst die erste Migration.
     */
    public const MINIMUM_SQLITE = '3.38.0';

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
        $version = $pdo->query('SELECT sqlite_version()');
        self::assertSupportedSqlite($version === false ? '0' : (string) $version->fetchColumn());
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA busy_timeout = ' . self::BUSY_TIMEOUT_MS);
        if ($path !== self::IN_MEMORY) {
            // Eine Datenbank im Speicher kennt nur MEMORY, dort ist die Einstellung bedeutungslos.
            $pdo->exec('PRAGMA journal_mode = ' . $journalMode);
        }

        return $pdo;
    }

    /**
     * Öffnet die Datenbank nur lesend, für bin/maintenance read (SPEC 13.8). SQLite
     * selbst verweigert dann jeden Schreibversuch, nicht erst der Code darüber.
     */
    public static function openReadOnly(string $path): PDO
    {
        if (!is_file($path)) {
            throw new RuntimeException('Die Datenbank fehlt: ' . $path . '. Bitte database_path prüfen.');
        }
        // Die URI-Form statt PDO::SQLITE_ATTR_OPEN_FLAGS: Die Konstante ist ab PHP 8.5
        // veraltet, ihr Ersatz Pdo\Sqlite fehlt vor 8.4.
        $uri = 'file:' . strtr($path, ['%' => '%25', '?' => '%3f', '#' => '%23']) . '?mode=ro';
        $pdo = new PDO('sqlite:' . $uri, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_STRINGIFY_FETCHES => false,
        ]);
        $version = $pdo->query('SELECT sqlite_version()');
        self::assertSupportedSqlite($version === false ? '0' : (string) $version->fetchColumn());
        $pdo->exec('PRAGMA busy_timeout = ' . self::BUSY_TIMEOUT_MS);

        return $pdo;
    }

    public static function supportsSqlite(string $version): bool
    {
        return version_compare($version, self::MINIMUM_SQLITE, '>=');
    }

    public static function assertSupportedSqlite(string $version): void
    {
        if (!self::supportsSqlite($version)) {
            throw new RuntimeException(
                'Gradmesser braucht SQLite ab ' . self::MINIMUM_SQLITE . ', dieses PHP hat ' . $version
                . '. Bitte ein PHP mit neuerer SQLite wählen.'
            );
        }
    }
}
