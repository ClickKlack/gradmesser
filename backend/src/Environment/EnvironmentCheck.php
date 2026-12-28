<?php

declare(strict_types=1);

namespace Gradmesser\Environment;

use Closure;
use Gradmesser\Config\Config;
use Gradmesser\Database\ConnectionFactory;
use Throwable;

/**
 * Prüft, ob der Server alles bietet, was Gradmesser braucht (SPEC 3.2, Umgebungsprüfung).
 *
 * Alle Zugriffe auf PHP, Dateisystem, Datenbank und Netz kommen von außen,
 * damit jeder Fall ohne echten Server testbar ist.
 */
final class EnvironmentCheck
{
    public const MINIMUM_PHP = '8.2.0';
    public const REQUIRED_EXTENSIONS = ['pdo_sqlite', 'zip', 'mbstring', 'gd', 'xml', 'intl', 'curl', 'openssl'];
    public const DWD_URL = 'https://opendata.dwd.de/climate_environment/CDC/observations_germany/climate/';
    private const DWD_TIMEOUT_SECONDS = 20;

    /**
     * @param ?string $sqliteVersion null, wenn pdo_sqlite fehlt
     * @param Closure(string): bool $extensionLoaded
     * @param Closure(string): bool $isWritableDirectory
     * @param Closure(): list<string> $pendingMigrations Namen ausstehender Migrationen
     */
    public function __construct(
        private readonly string $phpVersion,
        private readonly ?string $sqliteVersion,
        private readonly Closure $extensionLoaded,
        private readonly Closure $isWritableDirectory,
        private readonly Closure $pendingMigrations,
        private readonly HttpProbe $httpProbe,
    ) {
    }

    /**
     * @return list<CheckResult>
     */
    public function run(Config $config): array
    {
        return [
            $this->phpVersion(),
            ...$this->extensions(),
            $this->sqlite(),
            $this->writable('Logordner beschreibbar', rtrim($config->logPath(), '/')),
            $this->writable('Datenbankordner beschreibbar', dirname($config->databasePath())),
            $this->migrations(),
            $this->dwd(),
            CheckResult::skipped('HTTPS', 'nur im Browser prüfbar, kommt mit der Admin-Seite'),
            CheckResult::skipped('Letzter Cronlauf', 'steht auf der Admin-Seite'),
            CheckResult::skipped('Mailversand', 'Testmail über die Admin-Seite'),
        ];
    }

    /**
     * @param list<CheckResult> $results
     */
    public static function allPassed(array $results): bool
    {
        foreach ($results as $result) {
            if ($result->status === CheckResult::FAILED) {
                return false;
            }
        }

        return true;
    }

    private function phpVersion(): CheckResult
    {
        $label = 'PHP ab ' . self::MINIMUM_PHP;

        return version_compare($this->phpVersion, self::MINIMUM_PHP, '>=')
            ? CheckResult::ok($label, $this->phpVersion)
            : CheckResult::failed($label, 'vorhanden ist ' . $this->phpVersion);
    }

    /**
     * @return list<CheckResult>
     */
    private function extensions(): array
    {
        return array_map(
            fn (string $extension): CheckResult => ($this->extensionLoaded)($extension)
                ? CheckResult::ok('Erweiterung ' . $extension)
                : CheckResult::failed('Erweiterung ' . $extension, 'fehlt'),
            self::REQUIRED_EXTENSIONS
        );
    }

    private function sqlite(): CheckResult
    {
        $label = 'SQLite ab ' . ConnectionFactory::MINIMUM_SQLITE;
        if ($this->sqliteVersion === null) {
            return CheckResult::failed($label, 'nicht ermittelbar, pdo_sqlite fehlt');
        }

        return ConnectionFactory::supportsSqlite($this->sqliteVersion)
            ? CheckResult::ok($label, $this->sqliteVersion)
            : CheckResult::failed($label, 'vorhanden ist ' . $this->sqliteVersion);
    }

    private function writable(string $label, string $directory): CheckResult
    {
        return ($this->isWritableDirectory)($directory)
            ? CheckResult::ok($label)
            : CheckResult::failed($label, $directory . ' fehlt oder ist schreibgeschützt');
    }

    private function migrations(): CheckResult
    {
        try {
            $pending = ($this->pendingMigrations)();
        } catch (Throwable $exception) {
            return CheckResult::failed('Datenbank aktuell', $exception->getMessage());
        }

        return $pending === []
            ? CheckResult::ok('Datenbank aktuell')
            : CheckResult::failed('Datenbank aktuell', 'ausstehend: ' . implode(', ', $pending) . ' (bin/migrate)');
    }

    private function dwd(): CheckResult
    {
        $error = $this->httpProbe->check(self::DWD_URL, self::DWD_TIMEOUT_SECONDS);

        return $error === null
            ? CheckResult::ok('Verbindung zu opendata.dwd.de')
            : CheckResult::failed('Verbindung zu opendata.dwd.de', $error);
    }
}
