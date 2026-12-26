<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Tooling;

use Gradmesser\Tooling\CommandResult;
use Gradmesser\Tooling\Denylist;
use Gradmesser\Tooling\GitHooks;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class GitHooksTest extends TestCase
{
    private const GITLEAKS = 'gitleaks git --pre-commit --staged --redact --no-banner';
    private const VALID_MESSAGE = "0.2.0: Datenbank ergänzt\n\nTests: grün\nSmoke-Test: bestanden\n";

    public function testPreCommitRefusesMain(): void
    {
        $runner = $this->runner(['git symbolic-ref --short HEAD' => self::ok("main\n")]);
        $hooks = $this->hooks($runner);

        self::assertFalse($hooks->preCommit());
        self::assertStringContainsString('Auf main wird nicht committet', $hooks->messages()[0]);
        self::assertNotContains(self::GITLEAKS, $runner->calls);
    }

    public function testPreCommitRunsAllChecksOnCleanBranch(): void
    {
        $runner = $this->branchRunner(['README.md' => 'Hallo']);
        $hooks = $this->hooks($runner);

        self::assertTrue($hooks->preCommit());
        self::assertSame([], $hooks->messages());
        self::assertSame(
            [self::GITLEAKS, 'composer check', 'npm run check'],
            array_slice($runner->calls, -3)
        );
    }

    public function testPreCommitStopsOnDenylistedContent(): void
    {
        $runner = $this->branchRunner(['README.md' => 'Gruß, Mustermann', 'ok.txt' => 'sauber']);
        $hooks = $this->hooks($runner);

        self::assertFalse($hooks->preCommit());
        self::assertSame(
            ['README.md:1 enthält „Mustermann“', 'Verbotene Begriffe aus local/denylist.txt gefunden.'],
            $hooks->messages()
        );
        self::assertNotContains(self::GITLEAKS, $runner->calls);
    }

    public function testPreCommitStopsWithoutDenylist(): void
    {
        $hooks = new GitHooks(
            $this->branchRunner([]),
            static fn (): Denylist => throw new RuntimeException('local/denylist.txt fehlt.'),
        );

        self::assertFalse($hooks->preCommit());
        self::assertSame(['local/denylist.txt fehlt.'], $hooks->messages());
    }

    public function testPreCommitStopsAtFirstFailingCheck(): void
    {
        $runner = $this->branchRunner([]);
        $runner->streamResults[self::GITLEAKS] = 1;
        $hooks = $this->hooks($runner);

        self::assertFalse($hooks->preCommit());
        self::assertSame(['Secret-Scan fehlgeschlagen.'], $hooks->messages());
        self::assertNotContains('composer check', $runner->calls);
    }

    public function testPreCommitReportsFailingFrontendChecks(): void
    {
        $runner = $this->branchRunner([]);
        $runner->streamResults['npm run check'] = 1;
        $hooks = $this->hooks($runner);

        self::assertFalse($hooks->preCommit());
        self::assertSame(['Frontend-Prüfungen fehlgeschlagen.'], $hooks->messages());
    }

    public function testCommitMessageAcceptsValidMessage(): void
    {
        $hooks = $this->hooks($this->messageRunner(headVersion: '0.1.0'));

        self::assertTrue($hooks->commitMessage(self::VALID_MESSAGE, false));
        self::assertSame([], $hooks->messages());
    }

    public function testCommitMessageAcceptsIntermediateCommit(): void
    {
        $runner = $this->messageRunner(headVersion: '0.2.0', tags: "v0.1.0\nv0.2.0\n");
        $message = "Kopplung ergänzt\n\nTests: grün\nSmoke-Test: bestanden\n";

        self::assertTrue($this->hooks($runner)->commitMessage($message, false));
    }

    public function testFirstVersionIsComparedWithZero(): void
    {
        $message = str_replace('0.2.0', '0.1.0', self::VALID_MESSAGE);
        $runner = $this->messageRunner(headVersion: null, stagedVersion: '0.1.0', changelog: "## 0.1.0\n", tags: "");

        self::assertTrue($this->hooks($runner)->commitMessage($message, false));
    }

    public function testCommitMessageReportsErrors(): void
    {
        $hooks = $this->hooks($this->messageRunner(headVersion: '0.1.0'));

        self::assertFalse($hooks->commitMessage("Irgendwas\n", false));
        self::assertNotEmpty($hooks->messages());
    }

    public function testCommitMessageSeesExistingTags(): void
    {
        $runner = $this->messageRunner(headVersion: '0.1.0', tags: "v0.1.0\nv0.2.0\n");
        $hooks = $this->hooks($runner);

        self::assertFalse($hooks->commitMessage(self::VALID_MESSAGE, false));
        self::assertSame(['Die Version 0.2.0 ist schon vergeben (Tag v0.2.0).'], $hooks->messages());
    }

    public function testMergeCommitsAreNotChecked(): void
    {
        $runner = new FakeCommandRunner();

        self::assertTrue($this->hooks($runner)->commitMessage('Merge branch', true));
        self::assertSame([], $runner->calls);
    }

    public function testCommitMessageStopsWithoutDenylist(): void
    {
        $hooks = new GitHooks(
            $this->messageRunner(headVersion: '0.1.0'),
            static fn (): Denylist => throw new RuntimeException('local/denylist.txt ist leer.'),
        );

        self::assertFalse($hooks->commitMessage(self::VALID_MESSAGE, false));
        self::assertSame(['local/denylist.txt ist leer.'], $hooks->messages());
    }

    public function testPostCommitSetsAnnotatedTag(): void
    {
        $runner = new FakeCommandRunner([
            'git show HEAD:VERSION' => self::ok("0.2.0\n"),
            'git tag -a v0.2.0 -m Version 0.2.0' => self::ok(''),
        ]);
        $hooks = $this->hooks($runner);

        self::assertTrue($hooks->postCommit());
        self::assertContains('git tag -a v0.2.0 -m Version 0.2.0', $runner->calls);
        self::assertSame(['Tag v0.2.0 gesetzt.'], $hooks->messages());
    }

    public function testPostCommitKeepsExistingTag(): void
    {
        $runner = new FakeCommandRunner([
            'git show HEAD:VERSION' => self::ok("0.2.0\n"),
            'git rev-parse --verify --quiet refs/tags/v0.2.0' => self::ok('abc'),
        ]);

        self::assertTrue($this->hooks($runner)->postCommit());
        self::assertNotContains('git tag -a v0.2.0 -m Version 0.2.0', $runner->calls);
    }

    public function testPostCommitWithoutVersionFileDoesNothing(): void
    {
        $runner = new FakeCommandRunner();

        self::assertTrue($this->hooks($runner)->postCommit());
        self::assertSame(['git show HEAD:VERSION'], $runner->calls);
    }

    public function testPostCommitReportsFailedTag(): void
    {
        $runner = new FakeCommandRunner(['git show HEAD:VERSION' => self::ok("0.2.0\n")]);
        $hooks = $this->hooks($runner);

        self::assertFalse($hooks->postCommit());
        self::assertSame(['Tag v0.2.0 ließ sich nicht setzen.'], $hooks->messages());
    }

    private static function ok(string $output): CommandResult
    {
        return new CommandResult(0, $output);
    }

    private function hooks(FakeCommandRunner $runner): GitHooks
    {
        return new GitHooks($runner, static fn (): Denylist => new Denylist(['Mustermann']));
    }

    /**
     * @param array<string, CommandResult> $results
     */
    private function runner(array $results): FakeCommandRunner
    {
        return new FakeCommandRunner($results);
    }

    /**
     * @param array<string, string> $stagedFiles
     */
    private function branchRunner(array $stagedFiles): FakeCommandRunner
    {
        $staged = implode("\0", array_keys($stagedFiles)) . "\0";
        $results = [
            'git symbolic-ref --short HEAD' => self::ok("bundle/foundation\n"),
            'git diff --cached --name-only --diff-filter=ACMR -z' => self::ok($staged),
        ];
        foreach ($stagedFiles as $path => $content) {
            $results['git show :' . $path] = self::ok($content);
        }

        return new FakeCommandRunner($results);
    }

    private function messageRunner(
        ?string $headVersion,
        string $stagedVersion = '0.2.0',
        string $changelog = "## 0.2.0\n\n## 0.1.0\n",
        string $tags = "v0.1.0\n",
    ): FakeCommandRunner {
        $results = [
            'git show :VERSION' => self::ok($stagedVersion . "\n"),
            'git show :CHANGELOG.md' => self::ok($changelog),
            'git tag --list v*' => self::ok($tags),
        ];
        if ($headVersion !== null) {
            $results['git show HEAD:VERSION'] = self::ok($headVersion . "\n");
        }

        return new FakeCommandRunner($results);
    }
}
