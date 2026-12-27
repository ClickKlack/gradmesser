<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Deploy;

use Gradmesser\Deploy\DeployException;
use Gradmesser\Deploy\Files;
use Gradmesser\Deploy\Release;
use Gradmesser\Tooling\CommandResult;
use PHPUnit\Framework\TestCase;

final class ReleaseBuilderTest extends TestCase
{
    private DeployFixture $fixture;

    protected function setUp(): void
    {
        $this->fixture = new DeployFixture();
    }

    protected function tearDown(): void
    {
        $this->fixture->root->remove();
    }

    private function build(string $revision = 'HEAD'): Release
    {
        return $this->fixture->builder()->build($revision);
    }

    public function testBuildsCommitFromArchiveWithOnlyServerFiles(): void
    {
        $work = $this->fixture->root->path . '/build/deploy/' . DeployFixture::COMMIT;
        mkdir($work . '/release/alt', 0o755, true);

        $release = $this->build();

        self::assertSame($work . '/release', $release->directory);
        self::assertSame('0.10.0', (string) $release->version);
        self::assertSame(DeployFixture::REVISION, $release->revision);
        self::assertSame(DeployFixture::COMMIT, $release->commit);
        self::assertSame(['0001_a', '0002_b'], $release->migrations);
        self::assertFileExists($release->directory . '/public/index.html');
        self::assertFileExists($release->directory . '/backend/resources/lang/de.php');
        self::assertFileExists($release->directory . '/vendor/autoload.php');
        self::assertFileExists($release->directory . '/bin/cron.php');
        self::assertFileExists($release->directory . '/bin/deploy-backup');
        self::assertFileDoesNotExist($release->directory . '/bin/git-hook');
        self::assertFileDoesNotExist($release->directory . '/backend/tests');
        self::assertFileDoesNotExist($release->directory . '/frontend');
        self::assertFileDoesNotExist($release->directory . '/alt');
        self::assertSame(
            ['version' => '0.10.0', 'build_date' => '2027-03-14', 'commit' => DeployFixture::COMMIT],
            json_decode((string) file_get_contents($release->directory . '/build-info.json'), true),
        );
        self::assertSame(
            ['git archive --format=tar --output=' . $work . '/source.tar ' . DeployFixture::REVISION],
            $this->fixture->runner->callsStartingWith('git archive'),
        );
        self::assertSame([
            'composer install --no-dev --optimize-autoloader --no-interaction --no-progress --no-scripts',
            'npm ci --no-audit --no-fund',
            'npx vite build',
        ], array_values(array_filter(
            $this->fixture->runner->calls,
            static fn (string $call): bool => preg_match('/^(composer|npm|npx) /', $call) === 1,
        )));
    }

    public function testUnknownCommitStopsBeforeBuilding(): void
    {
        $this->fixture->runner->captures['git rev-parse --verify --quiet nix^{commit}'] = new CommandResult(1, '');

        $this->expectException(DeployException::class);
        $this->expectExceptionMessage('Unbekannter Commit: nix');

        $this->build('nix');
    }

    public function testFailingBuildStepNamesTheStep(): void
    {
        $this->fixture->runner->streams['npm ci'] = 1;

        $this->expectException(DeployException::class);
        $this->expectExceptionMessage('npm ci schlug fehl. Nichts auf dem Server geändert.');

        $this->build();
    }

    public function testFailingArchiveStopsTheBuild(): void
    {
        $this->fixture->runner->captures['git archive '] = new CommandResult(128, '');

        $this->expectExceptionMessage('git archive schlug fehl.');

        $this->build();
    }

    public function testFilesCopyAndRemove(): void
    {
        $root = $this->fixture->root->path;
        $this->fixture->root->write('a/b/c.txt', 'x');
        symlink($root . '/a/b/c.txt', $root . '/a/link');

        Files::copy($root . '/a', $root . '/copy');
        Files::copy($root . '/a/b/c.txt', $root . '/single/c.txt');
        Files::remove($root . '/a');
        Files::remove($root . '/gibt-es-nicht');
        Files::remove($root . '/single/c.txt');

        self::assertFileExists($root . '/copy/b/c.txt');
        self::assertFileDoesNotExist($root . '/a');
        self::assertFileDoesNotExist($root . '/single/c.txt');

        $this->expectException(DeployException::class);
        $this->expectExceptionMessage('Im gebauten Stand fehlt fehlt.txt.');
        Files::copy($root . '/fehlt.txt', $root . '/x');
    }
}
