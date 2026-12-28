<?php

declare(strict_types=1);

namespace Gradmesser\Deploy;

use Closure;
use Gradmesser\Tooling\SemanticVersion;

/**
 * Ablauf von bin/deploy-check, bin/deploy und bin/deploy --rollback (SPEC 13.7).
 * Bis zum Setzen des Aktualisierungsmodus ändert nichts den Server. Scheitert
 * danach etwas, bleibt der Modus stehen, damit niemand einen halben Stand nutzt.
 */
final class Deployer
{
    /** Ältere Versionen kennen den Aktualisierungsmodus nicht; dorthin geht kein Rollback. */
    public const FIRST_DEPLOYABLE = '0.9.0';

    private const LOCKED_HINT = "Gradmesser bleibt im Aktualisierungsmodus. Ursache beheben und\n"
        . 'bin/deploy erneut ausführen oder mit bin/deploy --rollback zur vorigen Version zurückkehren.';

    /**
     * @param Closure(string): void $write
     * @param Closure(string): bool $confirm
     */
    public function __construct(
        private readonly ReleaseBuilder $builder,
        private readonly Preflight $preflight,
        private readonly GitRepository $git,
        private readonly StatusPage $status,
        private readonly RemoteShell $remote,
        private readonly Rsync $rsync,
        private readonly BackupFetcher $backups,
        private readonly Closure $write,
        private readonly Closure $confirm,
    ) {
    }

    /** Schritt 1 und 2 mit Vorschau, ohne den Server zu ändern. */
    public function check(string $revision): int
    {
        $status = $this->status->read();
        $this->say($status === null ? 'Server: noch keine App erreichbar' : 'Server: ' . self::describe($status));
        $release = $this->builder->build($revision);
        $checks = $this->preflight->run($release, self::versionOf($status), self::resumes($status, $release));

        if ($status !== null) {
            $this->showChanges($status['commit'], $release);
            $this->say('Datenbank auf dem Server: ' . $this->remote->migrationStatus());
        }
        $changes = $this->rsync->preview($release);
        $this->say(count($changes) . ' Dateien würden sich ändern:');
        foreach ($changes as $change) {
            $this->say('  ' . $change);
        }

        return $this->report($checks, 'Bereit für bin/deploy ' . $release->commit . '.');
    }

    public function deploy(string $revision, bool $first): int
    {
        $status = $this->status->read();
        $this->assertServerFits($status, $first);
        $release = $this->builder->build($revision);
        $resuming = self::resumes($status, $release);
        if ($first && $status !== null) {
            $this->assertDatabaseEmpty($status, $release);
        }
        if ($this->report($this->preflight->run($release, self::versionOf($status), $resuming), '') !== 0) {
            $this->say('Abgebrochen, auf dem Server hat sich nichts geändert.');

            return 1;
        }
        if ($status !== null) {
            $this->assertServerReadable();
        }
        if ($status !== null && $status['updating']) {
            $this->say('Hinweis: Der Aktualisierungsmodus war noch gesetzt, ein früheres Deployment brach ab.');
        }

        $this->remote->lock();
        $this->say('Aktualisierungsmodus gesetzt.');
        if (!$first) {
            $this->backUp();
        }
        $this->guarded(fn () => $this->rsync->upload($release));
        $this->say('Dateien abgeglichen.');
        $this->say($this->guarded(fn (): string => $this->remote->migrate()));
        $this->remote->unlock();
        $this->say('Aktualisierungsmodus aufgehoben.');

        return $this->verify($release);
    }

    public function rollback(bool $restoreDatabase): int
    {
        $status = $this->status->read();
        if ($status === null) {
            throw new DeployException('Der Server antwortet nicht mit einem Stand; ein Rollback braucht ihn.');
        }
        $current = SemanticVersion::parse($status['version']);
        $target = $this->previousVersion($current);
        $backup = $restoreDatabase ? $this->confirmRestore($this->remote->deployBackups()) : null;
        if ($restoreDatabase && $backup === null) {
            $this->say('Abgebrochen, auf dem Server hat sich nichts geändert.');

            return 1;
        }
        $release = $this->builder->build('v' . $target);
        if ($backup === null) {
            $this->warnAboutNewerMigrations($status['commit'], $release);
        }

        $this->remote->lock();
        $this->say("Aktualisierungsmodus gesetzt. Zurück von {$current} auf {$target}.");
        $this->backUp();
        if ($backup !== null) {
            $this->guarded(fn () => $this->say($this->remote->restore($backup)));
        }
        $this->guarded(fn () => $this->rsync->upload($release));
        $this->say('Dateien abgeglichen.');
        $this->remote->unlock();
        $this->say('Aktualisierungsmodus aufgehoben.');

        return $this->verify($release);
    }

    /**
     * @param array{version: string, commit: string, updating: bool}|null $status
     */
    private function assertServerFits(?array $status, bool $first): void
    {
        if ($first && $status !== null && !$status['updating']) {
            throw self::notFirst($status);
        }
        if (!$first && $status === null) {
            throw new DeployException(
                'Der Server antwortet nicht mit einem Stand. Erreichbar? Beim ersten Deployment --first angeben.',
            );
        }
        if ($first && !$this->remote->hasServerConfig()) {
            throw new DeployException('Auf dem Server fehlt local/config.php. Erst einrichten, siehe README.');
        }
    }

    /**
     * Brach das erste Deployment nach dem Hochladen ab, meldet der Server schon
     * einen Stand. --first gilt dann weiter, solange keine Migration gelaufen ist.
     *
     * @param array{version: string, commit: string, updating: bool} $status
     */
    private function assertDatabaseEmpty(array $status, Release $release): void
    {
        if (array_diff($release->migrations, $this->remote->pendingMigrations()) !== []) {
            throw self::notFirst($status);
        }
    }

    /**
     * Liest der Server Konfiguration und Datenbank nicht, scheitert sonst erst die
     * Migration nach dem Hochladen. So bricht es ab, bevor sich etwas ändert.
     */
    private function assertServerReadable(): void
    {
        try {
            $this->remote->migrationStatus();
        } catch (DeployException $exception) {
            throw new DeployException($exception->getMessage() . "\nAuf dem Server hat sich nichts geändert.");
        }
    }

    /**
     * @param array{version: string, commit: string, updating: bool} $status
     */
    private static function notFirst(array $status): DeployException
    {
        return new DeployException(
            'Auf dem Server läuft schon ' . self::describe($status) . '. --first gilt nur beim ersten Deployment.',
        );
    }

    /**
     * Ein abgebrochenes Deployment desselben Commits darf wiederholt werden, obwohl
     * die Version nicht höher ist; sonst käme der Server nie aus dem Aktualisierungsmodus.
     *
     * @param array{version: string, commit: string, updating: bool}|null $status
     */
    private static function resumes(?array $status, Release $release): bool
    {
        return $status !== null && $status['updating'] && $status['commit'] === $release->commit;
    }

    private function previousVersion(SemanticVersion $current): SemanticVersion
    {
        $floor = SemanticVersion::parse(self::FIRST_DEPLOYABLE);
        $candidates = array_filter(
            $this->git->versionTags(),
            static fn (SemanticVersion $tag): bool => $current->isNewerThan($tag) && !$floor->isNewerThan($tag),
        );
        if ($candidates === []) {
            $floorText = self::FIRST_DEPLOYABLE;
            throw new DeployException("Keine Version vor {$current} ab {$floorText}, zu der ein Rollback möglich ist.");
        }

        return end($candidates);
    }

    /**
     * Sichert auf dem Server und holt eine Kopie nach local/prod-backups/. Scheitert
     * nur die Kopie, geht es weiter: Die Sicherung auf dem Server ist ja da.
     */
    private function backUp(): void
    {
        $name = $this->guarded(fn (): string => $this->remote->backup(), unlock: true);
        $this->say('Gesichert: ' . $name);
        try {
            $this->say('Kopie: ' . $this->backups->fetch($name)['file']);
        } catch (DeployException $exception) {
            $this->say('Warnung: Kopie nach ' . BackupFetcher::LOCAL_DIRECTORY . ' fehlgeschlagen. '
                . $exception->getMessage() . ' Später mit bin/prod-backup ' . $name . ' nachholen.');
        }
    }

    /**
     * @param list<string> $backups neueste zuerst
     */
    private function confirmRestore(array $backups): ?string
    {
        $backup = $backups[0] ?? null;
        if ($backup === null) {
            throw new DeployException('Auf dem Server liegt keine Sicherung von einem Deployment.');
        }
        $confirmed = ($this->confirm)(
            "Die Datenbank wird auf {$backup} zurückgesetzt. Alles, was seitdem eingetragen wurde, fehlt danach\n"
            . "(der jetzige Stand wird vorher gesichert). Zum Bestätigen „ja“ eingeben: ",
        );

        return $confirmed ? $backup : null;
    }

    private function warnAboutNewerMigrations(string $serverCommit, Release $release): void
    {
        $onServer = $this->git->migrationsAt($serverCommit) ?? [];
        $newer = array_values(array_diff($onServer, $release->migrations));
        if ($newer !== []) {
            $this->say(
                'Hinweis: Die Datenbank hat Migrationen, die ' . $release->version . ' nicht kennt: '
                . implode(', ', $newer) . '. Sie bleiben erhalten; zum Zurücksetzen --restore-db angeben.',
            );
        }
    }

    private function showChanges(string $serverCommit, Release $release): void
    {
        $commits = $this->git->commitsBetween($serverCommit, $release->revision);
        $this->say($commits === null
            ? 'Änderungen: Stand des Servers ist in Git unbekannt.'
            : count($commits) . ' Commits seit dem Stand des Servers:');
        foreach ($commits ?? [] as $commit) {
            $this->say('  ' . $commit);
        }
        $onServer = $this->git->migrationsAt($serverCommit);
        if ($onServer !== null) {
            $new = array_values(array_diff($release->migrations, $onServer));
            $this->say($new === [] ? 'Keine neuen Migrationen.' : 'Neue Migrationen: ' . implode(', ', $new));
        }
    }

    /**
     * Führt einen Schritt nach dem Setzen des Aktualisierungsmodus aus. Vor dem
     * Hochladen darf der Modus bei einem Fehler wieder weg, danach nicht mehr.
     *
     * @template T
     * @param Closure(): T $step
     * @return T
     */
    private function guarded(Closure $step, bool $unlock = false): mixed
    {
        try {
            return $step();
        } catch (DeployException $exception) {
            if ($unlock) {
                $this->remote->unlock();
                throw new DeployException(
                    $exception->getMessage() . ' Aktualisierungsmodus wieder aufgehoben, nichts geändert.',
                );
            }
            throw new DeployException($exception->getMessage() . "\n" . self::LOCKED_HINT);
        }
    }

    private function verify(Release $release): int
    {
        $status = $this->status->read();
        if (
            $status === null
            || $status['version'] !== (string) $release->version
            || $status['commit'] !== $release->commit
            || $status['updating']
        ) {
            $reported = $status === null ? 'keinen Stand' : self::describe($status);
            $expected = "{$release->version} ({$release->commit})";
            $this->say("Kontrolle fehlgeschlagen: Erwartet {$expected}, der Server meldet {$reported}.");

            return 1;
        }
        $this->say('Fertig: ' . self::describe($status) . ' läuft.');

        return 0;
    }

    /**
     * @param list<Check> $checks
     */
    private function report(array $checks, string $success): int
    {
        $this->say('Prüfungen:');
        foreach ($checks as $check) {
            ($this->write)($check->line());
        }
        if (!Preflight::passed($checks)) {
            return 1;
        }
        if ($success !== '') {
            $this->say($success);
        }

        return 0;
    }

    /**
     * @param array{version: string, commit: string, updating: bool}|null $status
     */
    private static function versionOf(?array $status): ?SemanticVersion
    {
        return $status === null ? null : SemanticVersion::parse($status['version']);
    }

    /**
     * @param array{version: string, commit: string, updating: bool} $status
     */
    private static function describe(array $status): string
    {
        $suffix = $status['updating'] ? ', im Aktualisierungsmodus' : '';

        return 'Version ' . $status['version'] . ' (' . $status['commit'] . ')' . $suffix;
    }

    private function say(string $line): void
    {
        ($this->write)($line . "\n");
    }
}
