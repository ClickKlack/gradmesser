<?php

declare(strict_types=1);

namespace Gradmesser\Tooling;

use RuntimeException;

/**
 * Begriffe, die nie ins öffentliche Repository dürfen (CLAUDE.md, Kapitel 1).
 *
 * Die Begriffe selbst stehen nur in local/denylist.txt. Gesucht wird ohne
 * Rücksicht auf Groß- und Kleinschreibung in Inhalt, Dateinamen und Commit-Text.
 */
final class Denylist
{
    /** Einzige erlaubte Stelle für den Namen des Autors (CLAUDE.md, Kapitel 1, Regel 3). */
    private const EXEMPT_FILE = 'LICENSE';
    private const EXEMPT_LINE_PREFIX = 'Copyright ';
    /**
     * Widmung auf der Über-Seite (SPEC 6.5), vom Menschen als Ausnahme freigegeben.
     * Nur dieser Satz mit genau einem Wort als Name ist ausgenommen, der Rest der Zeile nicht.
     */
    private const DEDICATION = '/Made with ❤️ für [\p{L}-]+\./u';

    /**
     * @param list<string> $terms
     */
    public function __construct(private readonly array $terms)
    {
        if ($terms === []) {
            throw new RuntimeException('Die Denylist enthält keine Begriffe.');
        }
    }

    public static function fromFile(string $path): self
    {
        if (!is_file($path)) {
            throw new RuntimeException(
                'local/denylist.txt fehlt. Bitte anlegen: je Zeile ein Begriff, der nie ins Git darf.'
            );
        }
        $terms = [];
        foreach (file($path, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            $term = trim($line);
            if ($term !== '' && !str_starts_with($term, '#')) {
                $terms[] = $term;
            }
        }
        if ($terms === []) {
            throw new RuntimeException('local/denylist.txt ist leer. Bitte Begriffe eintragen.');
        }

        return new self($terms);
    }

    /**
     * Durchsucht eine Datei samt Pfad.
     *
     * Binärdateien werden als Ganzes durchsucht, weil Namen auch in
     * Dateieigenschaften stecken können. Die Zeile ist dann 0.
     *
     * @return list<DenylistFinding>
     */
    public function scanFile(string $path, string $content): array
    {
        $findings = $this->scanText($path, $path, 0);
        if (!mb_check_encoding($content, 'UTF-8')) {
            foreach ($this->terms as $term) {
                if (stripos($content, $term) !== false) {
                    $findings[] = new DenylistFinding($path, 0, $term);
                }
            }

            return $findings;
        }
        foreach (explode("\n", $content) as $index => $line) {
            if ($path === self::EXEMPT_FILE && str_starts_with(ltrim($line), self::EXEMPT_LINE_PREFIX)) {
                continue;
            }
            $withoutDedication = preg_replace(self::DEDICATION, '', $line) ?? $line;
            array_push($findings, ...$this->scanText($withoutDedication, $path, $index + 1));
        }

        return $findings;
    }

    /**
     * @return list<DenylistFinding>
     */
    public function scanText(string $text, string $location, int $line): array
    {
        $findings = [];
        foreach ($this->terms as $term) {
            if (mb_stripos($text, $term, 0, 'UTF-8') !== false) {
                $findings[] = new DenylistFinding($location, $line, $term);
            }
        }

        return $findings;
    }
}
