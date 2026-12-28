<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Deploy;

use Gradmesser\Deploy\BackupFetcher;
use Gradmesser\Deploy\DeployEnvironment;
use Gradmesser\Deploy\DeployException;
use Gradmesser\Deploy\RemoteShell;
use Gradmesser\Tests\Support\BackupBytes;
use Gradmesser\Tests\Support\TemporaryDirectory;
use Gradmesser\Tooling\CommandResult;
use PHPUnit\Framework\TestCase;

final class BackupFetcherTest extends TestCase
{
    private const NAME = 'gradmesser-deploy-2026-12-28-185431.sqlite';
    private const BACKUP = DeployFixture::PHP . "'bin/maintenance' 'backup'";
    private const READ = DeployFixture::PHP . "'bin/maintenance' 'read' 'backups' '--limit=1' 2>&1";

    private TemporaryDirectory $root;
    private ScriptedRunner $runner;

    protected function setUp(): void
    {
        $this->root = new TemporaryDirectory();
        $this->runner = new ScriptedRunner([self::BACKUP => new CommandResult(0, BackupBytes::valid())]);
    }

    protected function tearDown(): void
    {
        $this->root->remove();
    }

    private function fetcher(): BackupFetcher
    {
        return new BackupFetcher(
            new RemoteShell($this->runner, DeployEnvironment::fromString(DeployEnvironmentTest::VALID)),
            $this->root->path,
        );
    }

    private function local(): string
    {
        return $this->root->path . '/local/prod-backups/' . self::NAME;
    }

    public function testFetchesIntoPrivateFolderAndChecksTheCopy(): void
    {
        self::assertSame(
            ['file' => 'local/prod-backups/' . self::NAME, 'fetched' => true],
            $this->fetcher()->fetch(self::NAME),
        );

        self::assertSame(BackupBytes::valid(), file_get_contents($this->local()));
        self::assertSame(0700, fileperms($this->root->path . '/local/prod-backups') & 0777);
        self::assertSame([self::BACKUP . " '" . self::NAME . "'"], $this->runner->calls);
    }

    public function testKeepsAValidCopyWithoutFetchingAgain(): void
    {
        $this->fetcher()->fetch(self::NAME);
        $this->runner->calls = [];

        self::assertSame(
            ['file' => 'local/prod-backups/' . self::NAME, 'fetched' => false],
            $this->fetcher()->fetch(self::NAME),
        );
        self::assertSame([], $this->runner->calls);
    }

    public function testReplacesABrokenCopy(): void
    {
        $this->root->write('local/prod-backups/' . self::NAME, 'kaputt');

        self::assertTrue($this->fetcher()->fetch(self::NAME)['fetched']);
        self::assertSame(BackupBytes::valid(), file_get_contents($this->local()));
    }

    public function testDiscardsABrokenDownload(): void
    {
        $this->runner->captures[self::BACKUP] = new CommandResult(0, 'PHP Warning: abgeschnitten');

        try {
            $this->fetcher()->fetch(self::NAME);
            self::fail('Ausnahme erwartet');
        } catch (DeployException $exception) {
            self::assertSame(
                'Die Kopie von ' . self::NAME . ' ist beschädigt und wurde verworfen.',
                $exception->getMessage(),
            );
        }
        self::assertSame([], array_values(array_diff(
            scandir($this->root->path . '/local/prod-backups') ?: [],
            ['.', '..'],
        )));
    }

    public function testRefusesOtherFiles(): void
    {
        $this->expectExceptionMessage('Kein Name einer Sicherung: ../config.php');

        $this->fetcher()->fetch('../config.php');
    }

    public function testServerFailureIsPassedOn(): void
    {
        $this->runner->captures[self::BACKUP] = new CommandResult(1, 'Keine Sicherung: ' . self::NAME);

        $this->expectExceptionMessage('Sicherung ließ sich nicht holen: Keine Sicherung: ' . self::NAME);

        $this->fetcher()->fetch(self::NAME);
    }

    public function testFindsTheNewestBackup(): void
    {
        $this->runner->captures[self::READ] = new CommandResult(
            0,
            '{"resource":"backups","data":[{"name":"' . self::NAME . '","kind":"deploy"}]}',
        );

        self::assertSame(self::NAME, $this->fetcher()->newest());
    }

    public function testNoBackupOnTheServer(): void
    {
        $this->runner->captures[self::READ] = new CommandResult(0, '{"resource":"backups","data":[]}');

        self::assertNull($this->fetcher()->newest());
    }

    public function testBrokenListIsReported(): void
    {
        $this->runner->captures[self::READ] = new CommandResult(0, 'Fatal error');

        $this->expectExceptionMessage('Der Server hat kein gültiges JSON geliefert.');

        $this->fetcher()->newest();
    }
}
