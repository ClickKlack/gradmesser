<?php

declare(strict_types=1);

namespace Gradmesser\Tooling;

use InvalidArgumentException;

/**
 * Was bin/dev-server startet: Schnittstelle per PHP-Server und Oberfläche per Vite.
 *
 * Mit --preview läuft statt des Entwicklungsservers der gebaute Stand, nur dort
 * gibt es den Service Worker. Mit --lan und einem Zertifikat in local/certs/
 * läuft die Oberfläche über HTTPS, weil Service Worker und Zwischenablage auf dem
 * Handy einen sicheren Kontext brauchen (docs/dev-https.md).
 *
 * Getrennt vom Starten der Prozesse, damit Optionen, Ports und die Prüfung der
 * Konfiguration ohne echte Server testbar sind.
 */
final class DevServerPlan
{
    public const DEFAULT_API_PORT = 8080;
    public const DEFAULT_WEB_PORT = 5173;
    public const TLS_CERT = 'local/certs/dev-cert.pem';
    public const TLS_KEY = 'local/certs/dev-key.pem';

    /**
     * @param list<string> $apiCommand
     * @param list<string> $webCommand
     * @param array<string, string> $environment zusätzliche Umgebungsvariablen für beide Prozesse
     * @param list<string>|null $buildCommand läuft vor dem Start, nur mit --preview
     */
    private function __construct(
        public readonly array $apiCommand,
        public readonly array $webCommand,
        public readonly array $environment,
        public readonly int $apiPort,
        public readonly int $webPort,
        public readonly bool $lan,
        public readonly bool $https = false,
        public readonly ?array $buildCommand = null,
    ) {
    }

    public function webUrl(string $host = 'localhost'): string
    {
        return ($this->https ? 'https' : 'http') . '://' . $host . ':' . $this->webPort;
    }

    /**
     * @param list<string> $arguments Kommandozeilenargumente ohne Skriptnamen
     * @param \Closure(string): bool $fileExists
     */
    public static function create(
        string $projectRoot,
        array $arguments,
        ?string $configPathFromEnvironment,
        string $phpBinary,
        \Closure $fileExists,
    ): self {
        $options = self::parseOptions($arguments);
        $apiPort = $options['api-port'] ?? self::DEFAULT_API_PORT;
        $webPort = $options['web-port'] ?? self::DEFAULT_WEB_PORT;
        $lan = isset($options['lan']);
        $preview = isset($options['preview']);
        if ($apiPort === $webPort) {
            throw new InvalidArgumentException('Schnittstelle und Oberfläche brauchen verschiedene Ports.');
        }

        $configPath = $configPathFromEnvironment !== null && $configPathFromEnvironment !== ''
            ? $configPathFromEnvironment
            : $projectRoot . '/local/config.php';
        if (!$fileExists($configPath)) {
            throw new InvalidArgumentException(
                'Die Konfiguration fehlt. Bitte anlegen: cp config.example.php local/config.php'
            );
        }

        $webCommand = $preview
            ? ['node_modules/.bin/vite', 'preview', '--port', (string) $webPort, '--strictPort']
            : ['node_modules/.bin/vite', '--port', (string) $webPort, '--strictPort'];
        if ($lan) {
            // Nur die Oberfläche wird im WLAN sichtbar. Die Schnittstelle bleibt auf
            // 127.0.0.1, Vite leitet /api auf dem Rechner selbst weiter.
            array_push($webCommand, '--host', '0.0.0.0');
        }

        $environment = ['GRADMESSER_CONFIG' => $configPath, 'GRADMESSER_API_PORT' => (string) $apiPort];
        $cert = $projectRoot . '/' . self::TLS_CERT;
        $key = $projectRoot . '/' . self::TLS_KEY;
        $https = $lan && $fileExists($cert) && $fileExists($key);
        if ($https) {
            $environment['GRADMESSER_TLS_CERT'] = $cert;
            $environment['GRADMESSER_TLS_KEY'] = $key;
        }

        return new self(
            [$phpBinary, '-S', '127.0.0.1:' . $apiPort, '-t', 'public', 'public/index.php'],
            $webCommand,
            $environment,
            $apiPort,
            $webPort,
            $lan,
            $https,
            $preview ? ['npm', 'run', 'build'] : null,
        );
    }

    /**
     * @param list<string> $arguments
     * @return array<string, int>
     */
    private static function parseOptions(array $arguments): array
    {
        $options = [];
        foreach ($arguments as $argument) {
            if ($argument === '--lan' || $argument === '--preview') {
                $options[substr($argument, 2)] = 1;
                continue;
            }
            if (preg_match('/^--(api-port|web-port)=(.*)$/', $argument, $matches) !== 1) {
                throw new InvalidArgumentException(
                    'Unbekannte Option: ' . $argument
                    . '. Erlaubt: --api-port=<Port> --web-port=<Port> --lan --preview'
                );
            }
            $options[$matches[1]] = self::parsePort($matches[2]);
        }

        return $options;
    }

    private static function parsePort(string $value): int
    {
        $port = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1024, 'max_range' => 65535]]);
        if ($port === false) {
            throw new InvalidArgumentException('Ungültiger Port: ' . $value . ' (erlaubt 1024 bis 65535)');
        }

        return $port;
    }
}
