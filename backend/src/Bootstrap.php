<?php

declare(strict_types=1);

namespace Gradmesser;

use DateTimeZone;
use DI\Container;
use Gradmesser\Build\BuildInfo;
use Gradmesser\Config\Config;
use Gradmesser\Http\AppFactory;
use Monolog\Handler\StreamHandler;
use Monolog\Logger;
use Monolog\LogRecord;
use Psr\Log\LoggerInterface;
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
        $config = Config::fromFile($this->configPath());
        $buildInfo = BuildInfo::fromFile($this->projectRoot . '/build-info.json');

        return AppFactory::create($config, $buildInfo, self::createLogger($config, $buildInfo));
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
