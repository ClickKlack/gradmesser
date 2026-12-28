<?php

declare(strict_types=1);

namespace Gradmesser\Deploy;

use Gradmesser\Tooling\CommandRunner;

/**
 * Alles, was die Skripte per SSH auf dem Server tun: Aktualisierungsmodus
 * setzen und aufheben, sichern, migrieren, beim Rollback zurückspielen und den
 * Wartungszugriff (SPEC 13.8) aufrufen. Die PHP-Befehle laufen mit demselben
 * PHP wie der Cron-Eintrag.
 */
final class RemoteShell
{
    public function __construct(
        private readonly CommandRunner $runner,
        private readonly DeployEnvironment $environment,
    ) {
    }

    public function lock(): void
    {
        $this->run(
            'mkdir -p ' . $this->path(UpdateLock::DIRECTORY)
                . ' && touch ' . $this->path(UpdateLock::DIRECTORY . '/' . UpdateLock::FILE),
            'Aktualisierungsmodus ließ sich nicht setzen.',
        );
    }

    public function unlock(): void
    {
        $this->run(
            'rm -f ' . $this->path(UpdateLock::DIRECTORY . '/' . UpdateLock::FILE),
            'Aktualisierungsmodus ließ sich nicht aufheben.',
        );
    }

    public function hasServerConfig(): bool
    {
        return $this->runner->capture($this->ssh('test -f ' . $this->path('local/config.php')))->succeeded();
    }

    /** Legt die Sicherung vor dem Deployment an und liefert ihren Dateinamen. */
    public function backup(): string
    {
        return $this->php(['bin/deploy-backup'], 'Sicherung auf dem Server schlug fehl');
    }

    /**
     * @return list<string> Sicherungen vor Deployments, neueste zuerst
     */
    public function deployBackups(): array
    {
        $output = $this->php(['bin/deploy-backup', '--list'], 'Sicherungen ließen sich nicht auflisten');

        return array_values(array_filter(explode("\n", $output)));
    }

    public function restore(string $file): string
    {
        return $this->php(['bin/deploy-backup', '--restore', $file], 'Zurückspielen schlug fehl');
    }

    public function migrate(): string
    {
        return $this->php(['bin/migrate'], 'Migration schlug fehl');
    }

    public function migrationStatus(): string
    {
        return $this->php(['bin/migrate', '--status'], 'Stand der Migrationen ließ sich nicht lesen');
    }

    /**
     * @return list<string> Namen der ausstehenden Migrationen aus bin/migrate --status
     */
    public function pendingMigrations(): array
    {
        $lines = explode("\n", $this->migrationStatus());

        return array_values(array_map('trim', array_filter(
            $lines,
            static fn (string $line): bool => str_starts_with($line, '  '),
        )));
    }

    /**
     * Wartungszugriff für bin/prod-read (SPEC 13.8); liefert die JSON-Antwort.
     *
     * @param list<string> $arguments
     */
    public function maintenance(array $arguments): string
    {
        return $this->php(['bin/maintenance', ...$arguments], 'Wartung auf dem Server schlug fehl');
    }

    /**
     * Inhalt einer Sicherung, Byte für Byte. Ohne 2>&1, damit eine Warnung von PHP
     * die Datei nicht verdirbt; Fehler meldet bin/maintenance auf der Standardausgabe.
     */
    public function backupFile(string $name): string
    {
        $result = $this->runner->capture($this->ssh($this->phpCommand(['bin/maintenance', 'backup', $name])));
        if (!$result->succeeded()) {
            $output = trim($result->output);
            throw new DeployException('Sicherung ließ sich nicht holen' . ($output === '' ? '.' : ': ' . $output));
        }

        return $result->output;
    }

    /**
     * Führt ein PHP-Skript der App im Basisordner aus. Fehlermeldungen gehen mit
     * in die Ausgabe, damit sie hier ankommen.
     *
     * @param list<string> $arguments
     */
    private function php(array $arguments, string $failure): string
    {
        $result = $this->runner->capture($this->ssh($this->phpCommand($arguments) . ' 2>&1'));
        $output = trim($result->output);
        if (!$result->succeeded()) {
            throw new DeployException($failure . ($output === '' ? '.' : ': ' . $output));
        }

        return $output;
    }

    /**
     * @param list<string> $arguments
     */
    private function phpCommand(array $arguments): string
    {
        return 'cd ' . escapeshellarg($this->environment->remoteDirectory)
            . ' && ' . escapeshellarg($this->environment->php)
            . ' ' . implode(' ', array_map('escapeshellarg', $arguments));
    }

    private function run(string $command, string $failure): void
    {
        if (!$this->runner->capture($this->ssh($command))->succeeded()) {
            throw new DeployException($failure);
        }
    }

    /**
     * @return list<string>
     */
    private function ssh(string $command): array
    {
        return ['ssh', '-o', 'BatchMode=yes', $this->environment->sshHost, $command];
    }

    private function path(string $relative): string
    {
        return escapeshellarg($this->environment->remoteDirectory . '/' . $relative);
    }
}
