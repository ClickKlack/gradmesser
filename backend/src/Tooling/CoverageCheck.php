<?php

declare(strict_types=1);

namespace Gradmesser\Tooling;

use RuntimeException;
use SimpleXMLElement;

/**
 * Erzwingt die Mindestabdeckung aus CLAUDE.md, Kapitel 4, anhand eines Clover-Berichts.
 *
 * PHPUnit kennt selbst keine Schwellwerte. Für die strengen Bereiche zählt
 * jede einzelne Datei, damit eine gut getestete Datei keine schlechte ausgleicht.
 */
final class CoverageCheck
{
    /**
     * @param list<string> $strictPaths Pfade relativ zum Projektordner mit 100 % Pflicht
     */
    public function __construct(
        private readonly string $projectRoot,
        private readonly float $overallMinimum,
        private readonly array $strictPaths,
    ) {
    }

    /**
     * @return list<string> Verstöße, leer bei Erfolg
     */
    public function check(string $cloverXml): array
    {
        $files = $this->fileMetrics($cloverXml);
        $total = 0;
        $covered = 0;
        $violations = [];
        foreach ($files as $path => [$statements, $coveredStatements]) {
            $total += $statements;
            $covered += $coveredStatements;
            if ($this->isStrict($path) && $coveredStatements < $statements) {
                $violations[] = sprintf(
                    '%s: %.1f %% statt 100 %%',
                    $path,
                    self::percent($coveredStatements, $statements)
                );
            }
        }

        $overall = self::percent($covered, $total);
        if ($overall < $this->overallMinimum) {
            array_unshift(
                $violations,
                sprintf('Gesamtabdeckung %.1f %% liegt unter %.1f %%', $overall, $this->overallMinimum)
            );
        }

        return $violations;
    }

    /**
     * @return array<string, array{int, int}> Pfad => [Zeilen, abgedeckte Zeilen]
     */
    private function fileMetrics(string $cloverXml): array
    {
        $previous = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($cloverXml);
        libxml_use_internal_errors($previous);
        if (!$xml instanceof SimpleXMLElement) {
            throw new RuntimeException('Der Abdeckungsbericht ist kein gültiges XML.');
        }

        $files = [];
        foreach ($xml->xpath('//file') ?: [] as $file) {
            $metrics = $file->metrics;
            $files[$this->relativePath((string) $file['name'])] = [
                (int) $metrics['statements'],
                (int) $metrics['coveredstatements'],
            ];
        }

        return $files;
    }

    private function relativePath(string $path): string
    {
        $root = rtrim($this->projectRoot, '/') . '/';

        return str_starts_with($path, $root) ? substr($path, strlen($root)) : $path;
    }

    private function isStrict(string $path): bool
    {
        foreach ($this->strictPaths as $strictPath) {
            if (str_starts_with($path, rtrim($strictPath, '/') . '/')) {
                return true;
            }
        }

        return false;
    }

    private static function percent(int $covered, int $total): float
    {
        return $total === 0 ? 100.0 : $covered * 100 / $total;
    }
}
