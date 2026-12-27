<?php

declare(strict_types=1);

namespace Gradmesser\Deploy;

use Gradmesser\Tooling\CommandRunner;
use Gradmesser\Tooling\SemanticVersion;
use InvalidArgumentException;

/**
 * Was das Deployskript aus Git wissen muss: Arbeitsstand, Tags und was sich seit
 * dem Stand auf dem Server geändert hat.
 */
final class GitRepository
{
    public function __construct(private readonly CommandRunner $git)
    {
    }

    public function branch(): string
    {
        return $this->output(['git', 'rev-parse', '--abbrev-ref', 'HEAD']) ?? '';
    }

    public function isClean(): bool
    {
        return $this->output(['git', 'status', '--porcelain']) === '';
    }

    public function resolve(string $revision): ?string
    {
        return $this->output(['git', 'rev-parse', '--verify', '--quiet', $revision . '^{commit}']);
    }

    /** Dateibaum eines Commits; gleiche Bäume heißen gleiche Dateien. */
    public function tree(string $revision): ?string
    {
        return $this->output(['git', 'rev-parse', '--verify', '--quiet', $revision . '^{tree}']);
    }

    /**
     * Versions-Tags, aufsteigend.
     *
     * @return list<SemanticVersion>
     */
    public function versionTags(): array
    {
        $versions = [];
        foreach (explode("\n", $this->output(['git', 'tag', '--list', 'v*']) ?? '') as $tag) {
            try {
                $versions[] = SemanticVersion::parse(substr($tag, 1));
            } catch (InvalidArgumentException) {
                continue;
            }
        }
        usort($versions, static fn (SemanticVersion $a, SemanticVersion $b): int => $a->isNewerThan($b) ? 1 : -1);

        return $versions;
    }

    /**
     * @return list<string>|null Commits als Kurzzeile, oder null, wenn $from unbekannt ist
     */
    public function commitsBetween(string $from, string $to): ?array
    {
        $log = $this->output(['git', 'log', '--oneline', '--no-merges', $from . '..' . $to]);

        return $log === null ? null : array_values(array_filter(explode("\n", $log)));
    }

    /**
     * @return list<string>|null Kennungen der Migrationen in einem Commit
     */
    public function migrationsAt(string $revision): ?array
    {
        $files = $this->output(['git', 'ls-tree', '--name-only', $revision . ':backend/migrations']);
        if ($files === null) {
            return null;
        }
        $labels = [];
        foreach (explode("\n", $files) as $file) {
            if (str_ends_with($file, '.sql')) {
                $labels[] = basename($file, '.sql');
            }
        }
        sort($labels);

        return $labels;
    }

    /**
     * @param list<string> $command
     */
    private function output(array $command): ?string
    {
        $result = $this->git->capture($command);

        return $result->succeeded() ? trim($result->output) : null;
    }
}
