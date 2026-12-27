<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Deploy;

use Gradmesser\Deploy\GitRepository;
use Gradmesser\Tooling\CommandResult;
use Gradmesser\Tooling\SemanticVersion;
use PHPUnit\Framework\TestCase;

final class GitRepositoryTest extends TestCase
{
    public function testReadsBranchCleanStateAndCommits(): void
    {
        $git = new GitRepository(new ScriptedRunner([
            'git rev-parse --abbrev-ref HEAD' => new CommandResult(0, "main\n"),
            'git status --porcelain' => new CommandResult(0, ''),
            'git rev-parse --verify --quiet HEAD^{commit}' => new CommandResult(0, "abc\n"),
        ]));

        self::assertSame('main', $git->branch());
        self::assertTrue($git->isClean());
        self::assertSame('abc', $git->resolve('HEAD'));
        self::assertNull($git->resolve('gibt-es-nicht'));
    }

    public function testFailingGitCountsAsUnknownOrDirty(): void
    {
        $git = new GitRepository(new ScriptedRunner([
            'git status --porcelain' => new CommandResult(0, " M VERSION\n"),
        ]));

        self::assertSame('', $git->branch());
        self::assertFalse($git->isClean());
        self::assertFalse((new GitRepository(new ScriptedRunner()))->isClean());
    }

    public function testSortsVersionTagsAndSkipsOthers(): void
    {
        $git = new GitRepository(new ScriptedRunner([
            'git tag --list v*' => new CommandResult(0, "v0.10.0\nv0.9.0\nvorab\nv0.9.1\n"),
        ]));

        self::assertSame(
            ['0.9.0', '0.9.1', '0.10.0'],
            array_map(static fn (SemanticVersion $v): string => (string) $v, $git->versionTags()),
        );
        self::assertSame([], (new GitRepository(new ScriptedRunner()))->versionTags());
    }

    public function testListsCommitsBetweenTwoStates(): void
    {
        $git = new GitRepository(new ScriptedRunner([
            'git log --oneline --no-merges old..new' => new CommandResult(0, "b2 Zweiter\na1 Erster\n"),
            'git log --oneline --no-merges same..same' => new CommandResult(0, ''),
        ]));

        self::assertSame(['b2 Zweiter', 'a1 Erster'], $git->commitsBetween('old', 'new'));
        self::assertSame([], $git->commitsBetween('same', 'same'));
        self::assertNull($git->commitsBetween('unbekannt', 'new'));
    }

    public function testListsMigrationsOfACommit(): void
    {
        $git = new GitRepository(new ScriptedRunner([
            'git ls-tree --name-only abc:backend/migrations' => new CommandResult(
                0,
                "0002_b.sql\n0001_a.sql\nREADME.md\n",
            ),
        ]));

        self::assertSame(['0001_a', '0002_b'], $git->migrationsAt('abc'));
        self::assertNull($git->migrationsAt('unbekannt'));
    }

    public function testResolvesTreeOfACommit(): void
    {
        $git = new GitRepository(new ScriptedRunner([
            'git rev-parse --verify --quiet v1.0.0^{tree}' => new CommandResult(0, "t123\n"),
        ]));

        self::assertSame('t123', $git->tree('v1.0.0'));
        self::assertNull($git->tree('unbekannt'));
    }
}
