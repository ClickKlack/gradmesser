<?php

declare(strict_types=1);

namespace Gradmesser\Deploy;

use Gradmesser\Tooling\CommandRunner;
use Gradmesser\Tooling\SemanticVersion;

/**
 * Prüfungen vor dem Deployment (SPEC 13.7, Schritt 1). Laufen alle durch, damit
 * auf einen Blick zu sehen ist, was fehlt.
 */
final class Preflight
{
    public function __construct(
        private readonly GitRepository $git,
        private readonly CommandRunner $runner,
    ) {
    }

    /**
     * @return list<Check>
     */
    public function run(Release $release, ?SemanticVersion $serverVersion, bool $resuming = false): array
    {
        $branch = $this->git->branch();
        $headTree = $this->git->tree('HEAD');
        $tag = $this->git->resolve('refs/tags/v' . $release->version);

        return [
            new Check('Auf main', $branch === 'main', $branch === 'main' ? '' : 'aktuell ' . $branch),
            new Check('Arbeitsstand sauber', $this->git->isClean()),
            // Verglichen werden die Dateien, nicht die Commits: Auf main steht nach dem
            // Merge ein Merge-Commit, der Tag aber auf dem Versionscommit (CLAUDE.md, Kapitel 6).
            new Check(
                'Arbeitsstand entspricht dem Commit ' . $release->commit,
                $headTree !== null && $headTree === $this->git->tree($release->revision),
            ),
            new Check(
                'Tag v' . $release->version . ' zeigt auf diesen Commit',
                $tag === $release->revision,
                $tag === null ? 'Tag fehlt' : '',
            ),
            $this->versionCheck($release->version, $serverVersion, $resuming),
            new Check('Backend-Prüfungen grün (composer check)', $this->runner->stream(['composer', 'check']) === 0),
            new Check('Frontend-Prüfungen grün (npm run check)', $this->runner->stream(['npm', 'run', 'check']) === 0),
        ];
    }

    /**
     * @param list<Check> $checks
     */
    public static function passed(array $checks): bool
    {
        foreach ($checks as $check) {
            if (!$check->passed) {
                return false;
            }
        }

        return true;
    }

    private function versionCheck(SemanticVersion $version, ?SemanticVersion $serverVersion, bool $resuming): Check
    {
        if ($serverVersion === null) {
            return new Check('Version ' . $version, true, 'erstes Deployment');
        }
        if ($resuming) {
            return new Check('Version ' . $version, true, 'abgebrochenes Deployment wird fortgesetzt');
        }

        return new Check(
            'Version ' . $version . ' höher als auf dem Server',
            $version->isNewerThan($serverVersion),
            'Server hat ' . $serverVersion,
        );
    }
}
