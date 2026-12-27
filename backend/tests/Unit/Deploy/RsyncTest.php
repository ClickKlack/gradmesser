<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Deploy;

use Gradmesser\Deploy\DeployEnvironment;
use Gradmesser\Deploy\DeployException;
use Gradmesser\Deploy\Release;
use Gradmesser\Deploy\Rsync;
use Gradmesser\Tooling\CommandResult;
use Gradmesser\Tooling\SemanticVersion;
use PHPUnit\Framework\TestCase;

final class RsyncTest extends TestCase
{
    private static function environment(): DeployEnvironment
    {
        return DeployEnvironment::fromString(DeployEnvironmentTest::VALID);
    }

    private static function release(): Release
    {
        return new Release('/tmp/build/release', SemanticVersion::parse('0.9.0'), str_repeat('a', 40), 'aaaaaaa', []);
    }

    public function testProtectsServerFoldersAndSwapsFilesAtTheEnd(): void
    {
        $arguments = Rsync::arguments(self::environment(), '/tmp/build/release/', false);

        self::assertSame('rsync', $arguments[0]);
        self::assertSame(['/tmp/build/release/', 'example-host:/srv/example/gradmesser/'], array_slice($arguments, -2));
        $flags = ['--checksum', '--delay-updates', '--delete-delay', '--filter=P /local/', '--filter=P /.deploy/'];
        foreach ($flags as $flag) {
            self::assertContains($flag, $arguments);
        }
        self::assertNotContains('--dry-run', $arguments);
        self::assertNotContains('--delete-excluded', $arguments);
        // Erst schützen, dann gezielt aufnehmen, zuletzt alles andere ausschließen.
        self::assertLessThan(
            array_search('--include=/public/***', $arguments, true),
            array_search('--filter=P /local/', $arguments, true),
        );
        self::assertSame('--exclude=*', $arguments[array_search('-e', $arguments, true) - 1]);
        self::assertContains('--dry-run', Rsync::arguments(self::environment(), '/tmp/r', true));
    }

    public function testReadsItemizedChanges(): void
    {
        $output = implode("\n", [
            'cd+++++++++ public/assets/',
            '>f+++++++++ public/assets/app-1234.js',
            '>fcst...... public/index.html',
            '<f.st...... bin/cron.php',
            '.d..t...... backend/src/',
            '*deleting   public/assets/app-0000.js',
            '>f+++++++ build-info.json',
            '>fc.t.... backend/src/App.php',
            '',
        ]);

        self::assertSame([
            '+ public/assets/app-1234.js',
            '~ public/index.html',
            '~ bin/cron.php',
            '- public/assets/app-0000.js',
            '+ build-info.json',
            '~ backend/src/App.php',
        ], Rsync::changes($output));
    }

    public function testPreviewRunsDryRun(): void
    {
        $runner = new ScriptedRunner(['rsync' => new CommandResult(0, ">f+++++++++ LICENSE\n")]);

        self::assertSame(['+ LICENSE'], (new Rsync($runner, self::environment()))->preview(self::release()));
        self::assertStringContainsString('--dry-run', $runner->calls[0]);
    }

    public function testPreviewFailureNamesTheHost(): void
    {
        $this->expectException(DeployException::class);
        $this->expectExceptionMessage('Ist der Host-Eintrag erreichbar?');

        (new Rsync(new ScriptedRunner(), self::environment()))->preview(self::release());
    }

    public function testUploadStreamsAndReportsFailure(): void
    {
        $runner = new ScriptedRunner();
        (new Rsync($runner, self::environment()))->upload(self::release());
        self::assertStringNotContainsString('--dry-run', $runner->calls[0]);

        $this->expectExceptionMessage('rsync schlug fehl.');
        (new Rsync(new ScriptedRunner(streams: ['rsync' => 23]), self::environment()))->upload(self::release());
    }
}
