<?php

declare(strict_types=1);

namespace Gradmesser;

use DateTimeZone;
use DI\Container;
use Gradmesser\Build\BuildInfo;
use Gradmesser\Config\Config;
use Gradmesser\Database\ConnectionFactory;
use Gradmesser\Http\AppFactory;
use Monolog\Handler\StreamHandler;
use Monolog\Logger;
use Monolog\LogRecord;
use PDO;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Slim\App;

/**
 * Startet die Anwendung aus den Dateien im Projektordner.
 *
 * Der Pfad zur Konfiguration kommt aus GRADMESSER_CONFIG. Fehlt die Variable,
 * gilt local/config.php neben dem Webroot. So braucht der Code keine Angaben
 * zur Zielumgebung.
 */
final class Bootstrap
{
    public const TIMEZONE = 'Europe/Berlin';

    public function __construct(
        private readonly string $projectRoot,
        private readonly ?string $configPathFromEnvironment,
    ) {
    }

    public function configPath(): string
    {
        if ($this->configPathFromEnvironment !== null && $this->configPathFromEnvironment !== '') {
            return $this->configPathFromEnvironment;
        }

        return $this->projectRoot . '/local/config.php';
    }

    /**
     * @return App<Container>
     */
    public function createApp(): App
    {
        $config = $this->loadConfig();
        $buildInfo = BuildInfo::fromFile($this->projectRoot . '/build-info.json');

        return AppFactory::create(
            $config,
            $buildInfo,
            self::createLogger($config, $buildInfo),
            $this->openDatabase($config),
        );
    }

    /**
     * Container ohne Web-Anwendung, etwa für den Cron.
     */
    public function createContainer(): Container
    {
        $config = $this->loadConfig();
        $buildInfo = BuildInfo::fromFile($this->projectRoot . '/build-info.json');

        return ContainerFactory::create(
            $config,
            $buildInfo,
            self::createLogger($config, $buildInfo),
            $this->openDatabase($config),
        );
    }

    /**
     * Lädt die Konfiguration und prüft dabei die Lage der Datenbank, damit ein
     * Fehler schon beim Start auffällt und nicht erst beim ersten Zugriff.
     */
    public function loadConfig(): Config
    {
        $config = Config::fromFile($this->configPath());
        $this->assertOutsideWebroot($config->databasePath());

        return $config;
    }

    public function openDatabase(Config $config): PDO
    {
        $this->assertOutsideWebroot($config->databasePath());

        return ConnectionFactory::create($config->databasePath(), $config->databaseJournalMode());
    }

    /**
     * Die Datenbankdatei darf nie über den Webserver abrufbar sein (SPEC 3.2).
     */
    private function assertOutsideWebroot(string $databasePath): void
    {
        $webroot = realpath($this->projectRoot . '/public');
        $directory = realpath(dirname($databasePath));
        if ($webroot === false || $directory === false) {
            return;
        }
        if ($directory === $webroot || str_starts_with($directory . '/', $webroot . '/')) {
            throw new RuntimeException('Die Datenbank darf nicht im Webroot liegen. Bitte database_path ändern.');
        }
    }

    public static function createLogger(Config $config, BuildInfo $buildInfo): LoggerInterface
    {
        $logger = new Logger('gradmesser');
        $logger->setTimezone(new DateTimeZone(self::TIMEZONE));
        $logger->pushHandler(new StreamHandler(rtrim($config->logPath(), '/') . '/gradmesser.log'));
        // Jede Logzeile nennt die Version, damit sich Fehler einem Stand zuordnen lassen.
        $logger->pushProcessor(static function (LogRecord $record) use ($buildInfo): LogRecord {
            $record->extra['version'] = $buildInfo->version;

            return $record;
        });

        return $logger;
    }
}
