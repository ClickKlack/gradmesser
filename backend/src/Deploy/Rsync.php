<?php

declare(strict_types=1);

namespace Gradmesser\Deploy;

use Gradmesser\Tooling\CommandRunner;

/**
 * Abgleich des Releases mit dem Server per rsync über SSH (SPEC 13.7). rsync
 * ersetzt geänderte Dateien erst am Ende alle auf einmal und löscht nur in den
 * Ordnern, die das Skript pflegt.
 */
final class Rsync
{
    public function __construct(
        private readonly CommandRunner $runner,
        private readonly DeployEnvironment $environment,
    ) {
    }

    /**
     * Zeigt, was sich ändern würde, ohne etwas zu ändern.
     *
     * @return list<string> Zeilen wie "+ public/index.html", "~ …" oder "- …"
     */
    public function preview(Release $release): array
    {
        $result = $this->runner->capture(self::arguments($this->environment, $release->directory, true));
        if (!$result->succeeded()) {
            throw new DeployException('rsync konnte den Server nicht vergleichen. Ist der Host-Eintrag erreichbar?');
        }

        return self::changes($result->output);
    }

    public function upload(Release $release): void
    {
        if ($this->runner->stream(self::arguments($this->environment, $release->directory, false)) !== 0) {
            throw new DeployException('rsync schlug fehl.');
        }
    }

    /**
     * @return list<string>
     */
    public static function arguments(DeployEnvironment $environment, string $directory, bool $dryRun): array
    {
        return [
            'rsync',
            '--recursive',
            '--links',
            '--perms',
            '--times',
            '--omit-dir-times',
            // Jeder Bau erzeugt neue Zeitstempel; verglichen wird deshalb der Inhalt.
            '--checksum',
            '--compress',
            '--delete-delay',
            '--delay-updates',
            '--chmod=Du=rwx,Dgo=rx,Fu=rw,Fgo=r',
            '--itemize-changes',
            ...($dryRun ? ['--dry-run'] : []),
            // Diese Pfade gehören dem Menschen, dem Hoster oder dem Skript selbst.
            '--filter=P /local/',
            '--filter=P /.deploy/',
            '--filter=P /public/.well-known/',
            '--include=/public/***',
            '--include=/backend/',
            '--include=/backend/src/***',
            '--include=/backend/resources/***',
            '--include=/backend/migrations/***',
            '--include=/vendor/***',
            '--include=/bin/***',
            '--include=/build-info.json',
            '--include=/LICENSE',
            '--exclude=*',
            '-e',
            'ssh -o BatchMode=yes',
            rtrim($directory, '/') . '/',
            $environment->rsyncTarget(),
        ];
    }

    /**
     * @return list<string>
     */
    public static function changes(string $itemized): array
    {
        $changes = [];
        foreach (preg_split('/\R/', $itemized) ?: [] as $line) {
            if (preg_match('/^\*deleting\s+(.+)$/', $line, $match) === 1) {
                $changes[] = '- ' . $match[1];
            // rsync 3 schreibt neun Zeichen, openrsync von macOS sieben.
            } elseif (preg_match('/^[<>]f(\S{7,9})\s+(.+)$/', $line, $match) === 1) {
                $changes[] = (str_starts_with($match[1], '+') ? '+ ' : '~ ') . $match[2];
            }
        }

        return $changes;
    }
}
