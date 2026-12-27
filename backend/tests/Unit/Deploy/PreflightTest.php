<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Deploy;

use Gradmesser\Deploy\Check;
use Gradmesser\Deploy\GitRepository;
use Gradmesser\Deploy\Preflight;
use Gradmesser\Deploy\Release;
use Gradmesser\Tooling\CommandResult;
use Gradmesser\Tooling\SemanticVersion;
use PHPUnit\Framework\TestCase;

final class PreflightTest extends TestCase
{
    private const REVISION = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    /**
     * @return array<string, CommandResult>
     */
    public static function greenGit(): array
    {
        return [
            'git rev-parse --abbrev-ref HEAD' => new CommandResult(0, "main\n"),
            'git status --porcelain' => new CommandResult(0, ''),
            'git rev-parse --verify --quiet HEAD^{commit}' => new CommandResult(0, self::REVISION . "\n"),
            'git rev-parse --verify --quiet HEAD^{tree}' => new CommandResult(0, "tree1\n"),
            'git rev-parse --verify --quiet ' . self::REVISION . '^{tree}' => new CommandResult(0, "tree1\n"),
            'git rev-parse --verify --quiet refs/tags/v0.9.0^{commit}' => new CommandResult(0, self::REVISION . "\n"),
        ];
    }

    private static function preflight(ScriptedRunner $runner): Preflight
    {
        return new Preflight(new GitRepository($runner), $runner);
    }

    private static function release(): Release
    {
        return new Release('/tmp/r', SemanticVersion::parse('0.9.0'), self::REVISION, 'aaaaaaa', []);
    }

    /**
     * @param list<Check> $checks
     * @return list<string>
     */
    private static function lines(array $checks): array
    {
        return array_map(static fn (Check $check): string => $check->line(), $checks);
    }

    public function testAllGreenRunsBothTestSuites(): void
    {
        $runner = new ScriptedRunner(self::greenGit());

        $checks = self::preflight($runner)->run(self::release(), SemanticVersion::parse('0.8.0'));

        self::assertTrue(Preflight::passed($checks));
        self::assertSame([
            "  ✓ Auf main\n",
            "  ✓ Arbeitsstand sauber\n",
            "  ✓ Arbeitsstand entspricht dem Commit aaaaaaa\n",
            "  ✓ Tag v0.9.0 zeigt auf diesen Commit\n",
            "  ✓ Version 0.9.0 höher als auf dem Server: Server hat 0.8.0\n",
            "  ✓ Backend-Prüfungen grün (composer check)\n",
            "  ✓ Frontend-Prüfungen grün (npm run check)\n",
        ], self::lines($checks));
        self::assertSame(['composer check', 'npm run check'], array_slice($runner->calls, -2));
    }

    public function testFirstDeploymentHasNoServerVersion(): void
    {
        $runner = new ScriptedRunner(self::greenGit());

        $checks = self::preflight($runner)->run(self::release(), null);

        self::assertContains("  ✓ Version 0.9.0: erstes Deployment\n", self::lines($checks));
    }

    public function testReportsEveryProblem(): void
    {
        $runner = new ScriptedRunner([
            'git rev-parse --abbrev-ref HEAD' => new CommandResult(0, "bundle/x\n"),
            'git status --porcelain' => new CommandResult(0, "?? neu.txt\n"),
            'git rev-parse --verify --quiet HEAD^{commit}' => new CommandResult(0, "bbbb\n"),
        ], ['composer check' => 1, 'npm run check' => 1]);

        $checks = self::preflight($runner)->run(self::release(), SemanticVersion::parse('0.9.0'));

        self::assertFalse(Preflight::passed($checks));
        self::assertSame([
            "  ✗ Auf main: aktuell bundle/x\n",
            "  ✗ Arbeitsstand sauber\n",
            "  ✗ Arbeitsstand entspricht dem Commit aaaaaaa\n",
            "  ✗ Tag v0.9.0 zeigt auf diesen Commit: Tag fehlt\n",
            "  ✗ Version 0.9.0 höher als auf dem Server: Server hat 0.9.0\n",
            "  ✗ Backend-Prüfungen grün (composer check)\n",
            "  ✗ Frontend-Prüfungen grün (npm run check)\n",
        ], self::lines($checks));
    }

    public function testTagOnOtherCommitFails(): void
    {
        $runner = new ScriptedRunner(self::greenGit());
        $runner->captures['git rev-parse --verify --quiet refs/tags/v0.9.0^{commit}'] = new CommandResult(0, "cccc\n");

        $checks = self::preflight($runner)->run(self::release(), null);

        self::assertContains("  ✗ Tag v0.9.0 zeigt auf diesen Commit\n", self::lines($checks));
    }

    public function testMergeCommitWithSameFilesMatchesTheTaggedCommit(): void
    {
        // Auf main steht der Merge-Commit, der Tag auf dem Versionscommit; die Dateien sind gleich.
        $runner = new ScriptedRunner(self::greenGit());
        $runner->captures['git rev-parse --verify --quiet HEAD^{commit}'] = new CommandResult(0, "mmmm\n");
        $runner->captures['git rev-parse --verify --quiet HEAD^{tree}'] = new CommandResult(0, "tree1\n");
        $revisionTree = 'git rev-parse --verify --quiet ' . self::REVISION . '^{tree}';
        $runner->captures[$revisionTree] = new CommandResult(0, "tree1\n");

        $checks = self::preflight($runner)->run(self::release(), null);

        self::assertContains("  ✓ Arbeitsstand entspricht dem Commit aaaaaaa\n", self::lines($checks));
    }

    public function testDifferentFilesDoNotMatch(): void
    {
        $runner = new ScriptedRunner(self::greenGit());
        $runner->captures['git rev-parse --verify --quiet HEAD^{tree}'] = new CommandResult(0, "tree2\n");
        $revisionTree = 'git rev-parse --verify --quiet ' . self::REVISION . '^{tree}';
        $runner->captures[$revisionTree] = new CommandResult(0, "tree1\n");

        $checks = self::preflight($runner)->run(self::release(), null);

        self::assertContains("  ✗ Arbeitsstand entspricht dem Commit aaaaaaa\n", self::lines($checks));
    }

    public function testUnknownTreesDoNotMatch(): void
    {
        $runner = new ScriptedRunner(self::greenGit());
        unset($runner->captures['git rev-parse --verify --quiet HEAD^{tree}']);
        unset($runner->captures['git rev-parse --verify --quiet ' . self::REVISION . '^{tree}']);

        $checks = self::preflight($runner)->run(self::release(), null);

        self::assertContains("  ✗ Arbeitsstand entspricht dem Commit aaaaaaa\n", self::lines($checks));
    }

    public function testSameVersionPassesWhenAnInterruptedDeploymentResumes(): void
    {
        $checks = self::preflight(new ScriptedRunner(self::greenGit()))
            ->run(self::release(), SemanticVersion::parse('0.9.0'), resuming: true);

        self::assertTrue(Preflight::passed($checks));
        self::assertContains(
            "  ✓ Version 0.9.0: abgebrochenes Deployment wird fortgesetzt\n",
            self::lines($checks),
        );
    }
}
