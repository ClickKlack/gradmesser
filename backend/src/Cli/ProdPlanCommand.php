<?php

declare(strict_types=1);

namespace Gradmesser\Cli;

use Closure;
use Gradmesser\Deploy\DeployException;
use Gradmesser\Deploy\RemoteShell;
use Gradmesser\Maintenance\PlanFormatter;
use JsonException;

/**
 * Logik von bin/prod-plan (SPEC 13.8): schickt eine gewünschte Korrektur an
 * bin/maintenance plan und zeigt die Vorher/Nachher-Liste. Ändert keine Fachdaten.
 * Geprüft wird auf dem Server; hier nur, ob die Datei lesbares JSON ist.
 */
final class ProdPlanCommand
{
    public const USAGE = "Aufruf: bin/prod-plan <datei.json> [--json]\n"
        . '        bin/prod-plan --revert <prüfsumme> [--json]';

    /**
     * @param Closure(): RemoteShell $remote erst bei Bedarf, weil es local/deploy.env liest
     * @param Closure(string): (string|false) $readFile
     * @param Closure(string): void $write
     */
    public function __construct(
        private readonly Closure $remote,
        private readonly Closure $readFile,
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
            $request = $this->request($arguments);
        } catch (UsageException $exception) {
            ($this->write)($exception->getMessage() . "\n" . self::USAGE . "\n");

            return 2;
        }
        try {
            $answer = json_decode(($this->remote)()->maintenance($request), true, 512, JSON_THROW_ON_ERROR);
        } catch (DeployException $exception) {
            ($this->write)('Abbruch: ' . $exception->getMessage() . "\n");

            return 1;
        } catch (JsonException) {
            ($this->write)("Abbruch: Der Server hat kein gültiges JSON geliefert.\n");

            return 1;
        }
        $plan = is_array($answer) && is_array($answer['plan'] ?? null) ? $answer['plan'] : [];
        $flags = JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
        ($this->write)($json ? json_encode($plan, $flags) . "\n" : PlanFormatter::render($plan)
            . "\nAusführen nach Freigabe: bin/prod-write " . (is_string($plan['hash'] ?? null) ? $plan['hash'] : '?')
            . "\n");

        return 0;
    }

    /**
     * @param list<string> $arguments
     * @return list<string> Argumente für bin/maintenance
     */
    private function request(array $arguments): array
    {
        if (count($arguments) === 2 && $arguments[0] === '--revert') {
            return ['revert', $arguments[1]];
        }
        if (count($arguments) !== 1 || str_starts_with($arguments[0], '--')) {
            throw new UsageException('Genau eine Plandatei oder --revert mit Prüfsumme erwartet.');
        }
        $content = ($this->readFile)($arguments[0]);
        if ($content === false) {
            throw new UsageException('Datei nicht lesbar: ' . $arguments[0]);
        }
        try {
            $plan = json_decode($content, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new UsageException('Die Datei ist kein gültiges JSON: ' . $exception->getMessage());
        }
        if (!is_array($plan) || array_is_list($plan)) {
            throw new UsageException('Die Datei muss ein JSON-Objekt mit reason und changes enthalten.');
        }

        // Base64, damit Anführungszeichen und Umlaute die Shell auf dem Server unbeschadet passieren.
        return ['plan', base64_encode(json_encode($plan, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE))];
    }
}
