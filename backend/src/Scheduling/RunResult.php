<?php

declare(strict_types=1);

namespace Gradmesser\Scheduling;

/**
 * Ergebnis eines Cronlaufs für Kommandozeile und Aufruf per URL.
 */
final readonly class RunResult
{
    /**
     * @param list<string> $ran erfolgreich ausgeführte Aufgaben
     * @param list<string> $failed fehlgeschlagene Aufgaben
     */
    public function __construct(
        public bool $skipped,
        public array $ran,
        public array $failed,
    ) {
    }

    /**
     * @return array{skipped: bool, ran: list<string>, failed: list<string>}
     */
    public function toArray(): array
    {
        return ['skipped' => $this->skipped, 'ran' => $this->ran, 'failed' => $this->failed];
    }
}
