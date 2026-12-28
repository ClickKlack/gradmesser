<?php

declare(strict_types=1);

namespace Gradmesser\Cli;

use Closure;
use Gradmesser\Backup\BackupCatalog;
use Gradmesser\Backup\BackupException;
use Gradmesser\Backup\BackupService;
use Gradmesser\Maintenance\MaintenanceApplier;
use Gradmesser\Maintenance\MaintenanceException;
use Gradmesser\Maintenance\MaintenancePlanner;
use Gradmesser\Maintenance\MaintenanceReader;
use Gradmesser\Maintenance\ReadRequest;
use JsonException;

/**
 * Logik von bin/maintenance auf dem Server (SPEC 13.8). bin/prod-read, bin/prod-plan
 * und bin/prod-write rufen es per SSH auf und bekommen JSON zurück; Meldungen bei
 * Fehlern gehen als Text zurück.
 */
final class MaintenanceCommand
{
    public const USAGE = "Aufruf: bin/maintenance read <bereich> [--from=JJJJ-MM-TT] [--to=JJJJ-MM-TT] [--limit=N]\n"
        . "        bin/maintenance plan <plan als Base64-JSON>\n"
        . "        bin/maintenance apply <prüfsumme>\n"
        . "        bin/maintenance revert <prüfsumme>\n"
        . '        bin/maintenance backup <datei>';
    public const HASH_PATTERN = '/^[0-9a-f]{16}$/';

    /**
     * Die Fabriken laufen erst bei Bedarf, weil sie die Datenbank öffnen.
     *
     * @param Closure(): MaintenanceReader $reader
     * @param Closure(): MaintenancePlanner $planner
     * @param Closure(): MaintenanceApplier $applier
     * @param Closure(): BackupCatalog $backups
     * @param Closure(string): void $write
     */
    public function __construct(
        private readonly Closure $reader,
        private readonly Closure $planner,
        private readonly Closure $applier,
        private readonly Closure $backups,
        private readonly Closure $write,
    ) {
    }

    /**
     * @param list<string> $arguments ohne Programmnamen
     */
    public function run(array $arguments): int
    {
        $action = array_shift($arguments);
        try {
            // Erst die Argumente prüfen, dann die Datenbank öffnen.
            $output = match ($action) {
                'read' => self::json($this->read($arguments)),
                'plan' => self::json($this->plan(self::decodePlan(self::single($arguments)))),
                'revert' => self::json($this->revert(self::hash($arguments))),
                'apply' => self::json($this->apply(self::hash($arguments))),
                'backup' => $this->backupContent(self::backupName($arguments)),
                default => throw new UsageException(''),
            };
        } catch (UsageException $exception) {
            $message = $exception->getMessage();
            ($this->write)(($message === '' ? '' : $message . "\n") . self::USAGE . "\n");

            return 2;
        } catch (MaintenanceException | BackupException $exception) {
            ($this->write)($exception->getMessage() . "\n");

            return 1;
        }
        ($this->write)($output);

        return 0;
    }

    private static function json(mixed $result): string
    {
        return json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
    }

    /**
     * Die Datei unverändert, damit bin/prod-backup sie Byte für Byte ablegen kann.
     */
    private function backupContent(string $name): string
    {
        $content = file_get_contents(($this->backups)()->path($name));
        if ($content === false) {
            throw new BackupException("Sicherung nicht lesbar: {$name}");
        }

        return $content;
    }

    /**
     * @param list<string> $arguments
     */
    private static function backupName(array $arguments): string
    {
        $name = self::single($arguments);
        if (BackupService::kindOf($name) === null) {
            throw new UsageException('Kein Name einer Sicherung: ' . $name);
        }

        return $name;
    }

    /**
     * @param list<string> $arguments
     * @return array{resource: string, data: mixed}
     */
    private function read(array $arguments): array
    {
        try {
            $request = ReadRequest::fromArguments($arguments);
        } catch (MaintenanceException $exception) {
            throw new UsageException($exception->getMessage());
        }

        return ['resource' => $request->resource, 'data' => ($this->reader)()->read($request)];
    }

    /**
     * @param array<mixed> $request
     * @return array{plan: mixed}
     */
    private function plan(array $request): array
    {
        return ['plan' => ($this->planner)()->plan($request)];
    }

    /**
     * @return array{plan: mixed}
     */
    private function revert(string $hash): array
    {
        return ['plan' => ($this->planner)()->revert($hash)];
    }

    /**
     * @return array{applied: mixed}
     */
    private function apply(string $hash): array
    {
        return ['applied' => ($this->applier)()->apply($hash)];
    }

    /**
     * @param list<string> $arguments
     */
    private static function single(array $arguments): string
    {
        if (count($arguments) !== 1) {
            throw new UsageException('Genau ein Argument erwartet.');
        }

        return $arguments[0];
    }

    /**
     * @param list<string> $arguments
     */
    private static function hash(array $arguments): string
    {
        $hash = self::single($arguments);
        if (preg_match(self::HASH_PATTERN, $hash) !== 1) {
            throw new UsageException('Ungültige Prüfsumme: 16 Zeichen aus 0-9 und a-f erwartet.');
        }

        return $hash;
    }

    /**
     * @return array<mixed>
     */
    private static function decodePlan(string $encoded): array
    {
        $json = base64_decode($encoded, true);
        try {
            $plan = $json === false ? null : json_decode($json, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $plan = null;
        }
        if (!is_array($plan)) {
            throw new UsageException('Der Plan ist kein gültiges JSON-Objekt.');
        }

        return $plan;
    }
}
