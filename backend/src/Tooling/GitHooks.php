<?php

declare(strict_types=1);

namespace Gradmesser\Tooling;

use RuntimeException;

/**
 * Logik der Git-Hooks aus CLAUDE.md, Kapitel 6.
 *
 * Die Skripte in .githooks rufen nur bin/git-hook auf. Alles Prüfbare steht
 * hier, damit es per Unittest abgedeckt ist.
 */
final class GitHooks
{
    private const PROTECTED_BRANCH = 'main';

    /** @var list<string> */
    private array $messages = [];

    /**
     * @param \Closure(): Denylist $denylistLoader
     */
    public function __construct(
        private readonly CommandRunner $runner,
        private readonly \Closure $denylistLoader,
    ) {
    }

    /**
     * @return list<string> Meldungen des letzten Laufs
     */
    public function messages(): array
    {
        return $this->messages;
    }

    public function preCommit(): bool
    {
        $this->messages = [];
        if ($this->currentBranch() === self::PROTECTED_BRANCH) {
            return $this->fail('Auf main wird nicht committet. Bitte einen Branch anlegen, etwa bundle/<thema>.');
        }

        $denylist = $this->loadDenylist();
        if ($denylist === null) {
            return false;
        }
        foreach ($this->stagedFiles() as $path) {
            $content = $this->git(['show', ':' . $path])->output;
            foreach ($denylist->scanFile($path, $content) as $finding) {
                $this->messages[] = $finding->describe();
            }
        }
        if ($this->messages !== []) {
            return $this->fail('Verbotene Begriffe aus local/denylist.txt gefunden.');
        }

        $checks = [
            'Secret-Scan' => ['gitleaks', 'git', '--pre-commit', '--staged', '--redact', '--no-banner'],
            'Backend-Prüfungen' => ['composer', 'check'],
            'Frontend-Prüfungen' => ['npm', 'run', 'check'],
        ];
        foreach ($checks as $label => $command) {
            if ($this->runner->stream($command) !== 0) {
                return $this->fail($label . ' fehlgeschlagen.');
            }
        }

        return true;
    }

    public function commitMessage(string $message, bool $isMerge): bool
    {
        $this->messages = [];
        if ($isMerge) {
            return true;
        }
        $denylist = $this->loadDenylist();
        if ($denylist === null) {
            return false;
        }

        $headVersion = $this->git(['show', 'HEAD:VERSION']);
        $previous = $headVersion->succeeded() ? trim($headVersion->output) : (string) SemanticVersion::initial();
        $tags = array_values(array_filter(explode("\n", $this->git(['tag', '--list', 'v*'])->output)));

        $errors = (new CommitMessageValidator($denylist))->validate(
            $message,
            trim($this->git(['show', ':VERSION'])->output),
            $previous,
            $this->git(['show', ':CHANGELOG.md'])->output,
            $tags,
        );
        $this->messages = $errors;

        return $errors === [];
    }

    public function postCommit(): bool
    {
        $this->messages = [];
        $version = $this->git(['show', 'HEAD:VERSION']);
        if (!$version->succeeded()) {
            return true;
        }
        $tag = 'v' . trim($version->output);
        if ($this->git(['rev-parse', '--verify', '--quiet', 'refs/tags/' . $tag])->succeeded()) {
            // Merge-Commits und Commits ohne Versionsänderung bekommen keinen eigenen Tag.
            return true;
        }
        if (!$this->git(['tag', '-a', $tag, '-m', 'Version ' . trim($version->output)])->succeeded()) {
            return $this->fail('Tag ' . $tag . ' ließ sich nicht setzen.');
        }
        $this->messages[] = 'Tag ' . $tag . ' gesetzt.';

        return true;
    }

    private function currentBranch(): string
    {
        return trim($this->git(['symbolic-ref', '--short', 'HEAD'])->output);
    }

    /**
     * @return list<string>
     */
    private function stagedFiles(): array
    {
        $output = $this->git(['diff', '--cached', '--name-only', '--diff-filter=ACMR', '-z'])->output;

        return array_values(array_filter(explode("\0", $output), static fn (string $path): bool => $path !== ''));
    }

    private function loadDenylist(): ?Denylist
    {
        try {
            return ($this->denylistLoader)();
        } catch (RuntimeException $exception) {
            $this->fail($exception->getMessage());

            return null;
        }
    }

    /**
     * @param list<string> $arguments
     */
    private function git(array $arguments): CommandResult
    {
        return $this->runner->capture(['git', ...$arguments]);
    }

    private function fail(string $message): bool
    {
        $this->messages[] = $message;

        return false;
    }
}
