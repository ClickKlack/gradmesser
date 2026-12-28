<?php

declare(strict_types=1);

namespace Gradmesser\Maintenance;

/**
 * Die letzten Zeilen des Anwendungslogs. Logs enthalten nach CLAUDE.md, Kapitel 5,
 * keine Tokens oder Zugangsdaten und dürfen deshalb so herausgegeben werden.
 */
final class LogTail
{
    public function __construct(private readonly string $file)
    {
    }

    /**
     * Zeilen beginnen mit [JJJJ-MM-TT…]; danach richtet sich der Zeitraum.
     *
     * @return list<string> älteste zuerst
     */
    public function lines(?string $from, ?string $to, int $limit): array
    {
        if (!is_file($this->file)) {
            return [];
        }
        $lines = file($this->file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $matching = array_filter(
            $lines === false ? [] : $lines,
            static function (string $line) use ($from, $to): bool {
                $date = substr($line, 1, 10);

                return ($from === null || $date >= $from) && ($to === null || $date <= $to);
            },
        );

        return array_slice($matching, -$limit);
    }
}
