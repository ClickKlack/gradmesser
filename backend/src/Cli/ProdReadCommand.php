<?php

declare(strict_types=1);

namespace Gradmesser\Cli;

use Closure;
use Gradmesser\Deploy\DeployException;
use Gradmesser\Deploy\RemoteShell;
use Gradmesser\Maintenance\MaintenanceException;
use Gradmesser\Maintenance\ReadRequest;
use Gradmesser\Maintenance\TableFormatter;
use JsonException;

/**
 * Logik von bin/prod-read (SPEC 13.8): fragt per SSH bin/maintenance read auf dem
 * Server und zeigt die Antwort als Tabelle oder, mit --json, unverändert als JSON.
 */
final class ProdReadCommand
{
    public const USAGE = 'Aufruf: bin/prod-read <bereich> [--from=JJJJ-MM-TT] [--to=JJJJ-MM-TT] [--limit=N] [--json]';

    /**
     * @param Closure(): RemoteShell $remote erst bei Bedarf, weil es local/deploy.env liest
     * @param Closure(string): void $write
     */
    public function __construct(
        private readonly Closure $remote,
        private readonly Closure $write,
    ) {
    }

    /**
     * @param list<string> $arguments ohne Programmnamen
     */
    public function run(array $arguments): int
    {
        $json = in_array('--json', $arguments, true);
        $arguments = array_values(array_diff($arguments, ['--json']));
        try {
            // Schon hier prüfen, damit ein Tippfehler keine SSH-Verbindung kostet.
            ReadRequest::fromArguments($arguments);
        } catch (MaintenanceException $exception) {
            ($this->write)($exception->getMessage() . "\n" . self::USAGE . "\n");

            return 2;
        }
        try {
            $response = ($this->remote)()->maintenance(['read', ...$arguments]);
            $answer = json_decode($response, true, 512, JSON_THROW_ON_ERROR);
        } catch (DeployException $exception) {
            ($this->write)('Abbruch: ' . $exception->getMessage() . "\n");

            return 1;
        } catch (JsonException) {
            ($this->write)("Abbruch: Der Server hat kein gültiges JSON geliefert.\n");

            return 1;
        }
        $data = is_array($answer) && is_array($answer['data'] ?? null) ? $answer['data'] : [];
        $flags = JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
        ($this->write)($json ? json_encode($data, $flags) . "\n" : TableFormatter::render($data));

        return 0;
    }
}
