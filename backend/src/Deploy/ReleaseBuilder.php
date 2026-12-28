<?php

declare(strict_types=1);

namespace Gradmesser\Deploy;

use Closure;
use DateTimeZone;
use Gradmesser\Bootstrap;
use Gradmesser\Build\BuildInfo;
use Gradmesser\Clock\Clock;
use Gradmesser\Tooling\CommandRunner;
use Gradmesser\Tooling\SemanticVersion;

/**
 * Baut einen Commit in einem frischen Ordner (SPEC 13.7, Schritt 2): Quelltext
 * aus git archive statt aus dem Arbeitsordner, damit nichts Ungeprüftes mitgeht,
 * dazu vendor/ ohne Entwicklungspakete und das gebaute Frontend.
 */
final class ReleaseBuilder
{
    /** Skripte, die auf dem Server gebraucht werden; Entwicklerwerkzeuge bleiben lokal. */
    public const SERVER_SCRIPTS = [
        'check-environment',
        'create-user',
        'cron.php',
        'deploy-backup',
        'generate-vapid-keys',
        'import',
        'maintenance',
        'migrate',
        'restore',
        'send-reminder',
    ];

    /** Was aus dem gebauten Stand auf den Server geht, neben bin/. */
    public const SERVER_PATHS = [
        'public',
        'backend/src',
        'backend/resources',
        'backend/migrations',
        'vendor',
        'build-info.json',
        'LICENSE',
    ];

    /**
     * @param Closure(string): CommandRunner $runnerIn führt Befehle in einem Ordner aus
     * @param Closure(string): void $write
     */
    public function __construct(
        private readonly string $projectRoot,
        private readonly Closure $runnerIn,
        private readonly Clock $clock,
        private readonly Closure $write,
    ) {
    }

    public function build(string $revision): Release
    {
        $git = ($this->runnerIn)($this->projectRoot);
        $full = $this->capture(
            $git,
            ['git', 'rev-parse', '--verify', '--quiet', $revision . '^{commit}'],
            'Unbekannter Commit: ' . $revision,
        );
        $commit = $this->capture($git, ['git', 'rev-parse', '--short=7', $full], 'Commit-Kürzel fehlt.');
        $version = SemanticVersion::parse(
            $this->capture($git, ['git', 'show', $full . ':VERSION'], 'VERSION fehlt im Commit ' . $commit . '.'),
        );
        ($this->write)("Baue {$version} ({$commit}) …\n");

        $work = $this->projectRoot . '/build/deploy/' . $commit;
        Files::remove($work);
        $source = $work . '/source';
        Files::ensureDirectory($source);
        $archive = ['git', 'archive', '--format=tar', '--output=' . $work . '/source.tar', $full];
        $this->capture($git, $archive, 'git archive schlug fehl.');
        $this->capture($git, ['tar', '-xf', $work . '/source.tar', '-C', $source], 'Entpacken schlug fehl.');

        $inSource = ($this->runnerIn)($source);
        $this->stream($inSource, [
            'composer',
            'install',
            '--no-dev',
            '--optimize-autoloader',
            '--no-interaction',
            '--no-progress',
            '--no-scripts',
        ], 'composer install');
        $this->stream($inSource, ['npm', 'ci', '--no-audit', '--no-fund'], 'npm ci');
        $this->writeBuildInfo($source, $version, $commit);
        $this->stream($inSource, ['npx', 'vite', 'build'], 'vite build');

        $release = $work . '/release';
        foreach (self::SERVER_PATHS as $path) {
            Files::copy($source . '/' . $path, $release . '/' . $path);
        }
        foreach (self::SERVER_SCRIPTS as $script) {
            Files::copy($source . '/bin/' . $script, $release . '/bin/' . $script);
        }

        return new Release($release, $version, $full, $commit, self::migrations($release));
    }

    /**
     * @return list<string>
     */
    private static function migrations(string $release): array
    {
        $labels = array_map(
            static fn (string $file): string => basename($file, '.sql'),
            glob($release . '/backend/migrations/*.sql') ?: [],
        );
        sort($labels);

        return $labels;
    }

    private function writeBuildInfo(string $source, SemanticVersion $version, string $commit): void
    {
        $info = BuildInfo::fromArray([
            'version' => (string) $version,
            'build_date' => $this->clock->now()->setTimezone(new DateTimeZone(Bootstrap::TIMEZONE))->format('Y-m-d'),
            'commit' => $commit,
        ]);
        file_put_contents(
            $source . '/build-info.json',
            json_encode($info->toArray(), JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n",
        );
    }

    /**
     * @param list<string> $command
     */
    private function capture(CommandRunner $runner, array $command, string $failure): string
    {
        $result = $runner->capture($command);
        if (!$result->succeeded()) {
            throw new DeployException($failure);
        }

        return trim($result->output);
    }

    /**
     * @param list<string> $command
     */
    private function stream(CommandRunner $runner, array $command, string $step): void
    {
        if ($runner->stream($command) !== 0) {
            throw new DeployException($step . ' schlug fehl. Nichts auf dem Server geändert.');
        }
    }
}
