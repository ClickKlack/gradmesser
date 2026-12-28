<?php

declare(strict_types=1);

namespace Gradmesser\Cli;

use Closure;
use Gradmesser\Maintenance\MaintenanceException;
use Gradmesser\Maintenance\MaintenanceReader;
use Gradmesser\Maintenance\ReadRequest;

/**
 * Logik von bin/maintenance auf dem Server (SPEC 13.8). bin/prod-read ruft es per
 * SSH auf und bekommt JSON zurück; Meldungen bei Fehlern gehen als Text zurück.
 */
final class MaintenanceCommand
{
    public const USAGE = 'Aufruf: bin/maintenance read <bereich> [--from=JJJJ-MM-TT] [--to=JJJJ-MM-TT] [--limit=N]';

    /**
     * @param Closure(): MaintenanceReader $reader erst bei Bedarf, weil es die Datenbank öffnet
     * @param Closure(string): void $write
     */
    public function __construct(
        private readonly Closure $reader,
        private readonly Closure $write,
    ) {
    }

    /**
     * @param list<string> $arguments ohne Programmnamen
     */
    public function run(array $arguments): int
    {
        $action = array_shift($arguments);
        if ($action !== 'read') {
            ($this->write)(self::USAGE . "\n");

            return 2;
        }
        try {
            $request = ReadRequest::fromArguments($arguments);
        } catch (MaintenanceException $exception) {
            ($this->write)($exception->getMessage() . "\n" . self::USAGE . "\n");

            return 2;
        }
        $data = ($this->reader)()->read($request);
        ($this->write)(json_encode(
            ['resource' => $request->resource, 'data' => $data],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        ) . "\n");

        return 0;
    }
}
