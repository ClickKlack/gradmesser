<?php

declare(strict_types=1);

namespace Gradmesser\Tooling;

use InvalidArgumentException;

/**
 * Was bin/dev-server startet: Schnittstelle per PHP-Server und Oberfläche per Vite.
 *
 * Getrennt vom Starten der Prozesse, damit Optionen, Ports und die Prüfung der
 * Konfiguration ohne echte Server testbar sind.
 */
final class DevServerPlan
{
    public const DEFAULT_API_PORT = 8080;
    public const DEFAULT_WEB_PORT = 5173;

    /**
     * @param list<string> $apiCommand
     * @param list<string> $webCommand
     * @param array<string, string> $environment zusätzliche Umgebungsvariablen für beide Prozesse
     */
    private function __construct(
        public readonly array $apiCommand,
        public readonly array $webCommand,
        public readonly array $environment,
        public readonly int $apiPort,
        public readonly int $webPort,
        public readonly bool $lan,
    ) {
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

        $webCommand = ['node_modules/.bin/vite', '--port', (string) $webPort, '--strictPort'];
        if ($lan) {
            // Nur die Oberfläche wird im WLAN sichtbar. Die Schnittstelle bleibt auf
            // 127.0.0.1, Vite leitet /api auf dem Rechner selbst weiter.
            array_push($webCommand, '--host', '0.0.0.0');
        }

        return new self(
            [$phpBinary, '-S', '127.0.0.1:' . $apiPort, '-t', 'public', 'public/index.php'],
            $webCommand,
            ['GRADMESSER_CONFIG' => $configPath, 'GRADMESSER_API_PORT' => (string) $apiPort],
            $apiPort,
            $webPort,
            $lan,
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
            if ($argument === '--lan') {
                $options['lan'] = 1;
                continue;
            }
            if (preg_match('/^--(api-port|web-port)=(.*)$/', $argument, $matches) !== 1) {
                throw new InvalidArgumentException(
                    'Unbekannte Option: ' . $argument . '. Erlaubt: --api-port=<Port> --web-port=<Port> --lan'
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
