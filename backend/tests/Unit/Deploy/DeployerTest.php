<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Deploy;

use Gradmesser\Deploy\DeployException;
use Gradmesser\Tooling\CommandResult;
use PHPUnit\Framework\TestCase;

final class DeployerTest extends TestCase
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

    /**
     * @return array{version: string, commit: string, updating?: bool}
     */
    private static function server(string $version, string $commit = 'bbbbbbb', bool $updating = false): array
    {
        return ['version' => $version, 'commit' => $commit, 'updating' => $updating];
    }

    private function expectDeployFailure(string $message): void
    {
        $this->expectException(DeployException::class);
        $this->expectExceptionMessage($message);
    }

    public function testCheckShowsEverythingWithoutChangingTheServer(): void
    {
        $this->fixture->statuses = [self::server('0.9.1', 'ccccccc')];

        $exit = $this->fixture->deployer()->check('HEAD');

        self::assertSame(0, $exit);
        self::assertSame([], $this->fixture->serverChanges());
        $output = $this->fixture->output;
        self::assertStringContainsString('Server: Version 0.9.1 (ccccccc)', $output);
        self::assertStringContainsString("1 Commits seit dem Stand des Servers:\n  a1 Neu", $output);
        self::assertStringContainsString('Neue Migrationen: 0002_b', $output);
        self::assertStringContainsString('Datenbank auf dem Server: Datenbank ist aktuell.', $output);
        self::assertStringContainsString("1 Dateien würden sich ändern:\n  + public/index.html", $output);
        self::assertStringContainsString('Bereit für bin/deploy aaaaaaa.', $output);
    }

    public function testCheckBeforeFirstDeploymentAndWithFailedChecks(): void
    {
        $this->fixture->statuses = [null];
        $this->fixture->runner->streams['npm run check'] = 1;
        $this->fixture->runner->captures['git log --oneline --no-merges '] = new CommandResult(128, '');

        $exit = $this->fixture->deployer()->check('HEAD');

        self::assertSame(1, $exit);
        self::assertStringContainsString('Server: noch keine App erreichbar', $this->fixture->output);
        self::assertStringContainsString('  ✗ Frontend-Prüfungen grün', $this->fixture->output);
        self::assertStringNotContainsString('Bereit', $this->fixture->output);
        self::assertStringNotContainsString('Datenbank auf dem Server', $this->fixture->output);
    }

    public function testCheckWithServerStateUnknownToGit(): void
    {
        $this->fixture->statuses = [self::server('0.9.1', 'fremd00')];
        $this->fixture->runner->captures['git log --oneline --no-merges '] = new CommandResult(128, '');
        $this->fixture->runner->captures['git ls-tree --name-only '] = new CommandResult(128, '');

        $this->fixture->deployer()->check('HEAD');

        self::assertStringContainsString('Änderungen: Stand des Servers ist in Git unbekannt.', $this->fixture->output);
        self::assertStringNotContainsString('Keine neuen Migrationen', $this->fixture->output);
        self::assertStringNotContainsString('Migrationen:', $this->fixture->output);
    }

    public function testDeploysInSafeOrderAndVerifies(): void
    {
        $this->fixture->statuses = [self::server('0.9.1'), self::server('0.10.0', DeployFixture::COMMIT)];

        $exit = $this->fixture->deployer()->deploy('HEAD', false);

        self::assertSame(0, $exit);
        self::assertSame(['lock', 'backup', 'upload', 'migrate', 'unlock'], $this->fixture->serverChanges());
        self::assertStringContainsString(
            'Gesichert: gradmesser-deploy-2027-03-14-160000.sqlite',
            $this->fixture->output,
        );
        self::assertStringContainsString('Ausgeführt: 0002_b', $this->fixture->output);
        self::assertStringContainsString('Fertig: Version 0.10.0 (aaaaaaa) läuft.', $this->fixture->output);
    }

    public function testCopiesTheBackupRightAfterCreatingIt(): void
    {
        $this->fixture->statuses = [self::server('0.9.1'), self::server('0.10.0', DeployFixture::COMMIT)];

        $this->fixture->deployer()->deploy('HEAD', false);

        self::assertStringContainsString(
            "Gesichert: gradmesser-deploy-2027-03-14-160000.sqlite\n"
            . "Kopie: local/prod-backups/gradmesser-deploy-2027-03-14-160000.sqlite\n",
            $this->fixture->output,
        );
        self::assertFileExists(
            $this->fixture->root->path . '/local/prod-backups/gradmesser-deploy-2027-03-14-160000.sqlite',
        );
    }

    public function testFailedCopyOnlyWarns(): void
    {
        $this->fixture->statuses = [self::server('0.9.1'), self::server('0.10.0', DeployFixture::COMMIT)];
        $this->fixture->runner->captures[DeployFixture::PHP . "'bin/maintenance' 'backup'"] = new CommandResult(
            1,
            'Keine Sicherung',
        );

        self::assertSame(0, $this->fixture->deployer()->deploy('HEAD', false));

        self::assertSame(['lock', 'backup', 'upload', 'migrate', 'unlock'], $this->fixture->serverChanges());
        self::assertStringContainsString(
            'Warnung: Kopie nach local/prod-backups fehlgeschlagen. Sicherung ließ sich nicht holen: Keine'
            . ' Sicherung Später mit bin/prod-backup gradmesser-deploy-2027-03-14-160000.sqlite nachholen.',
            $this->fixture->output,
        );
    }

    public function testFailedChecksStopBeforeTheServerChanges(): void
    {
        $this->fixture->statuses = [self::server('0.10.0')];

        $exit = $this->fixture->deployer()->deploy('HEAD', false);

        self::assertSame(1, $exit);
        self::assertSame([], $this->fixture->serverChanges());
        self::assertStringContainsString('✗ Version 0.10.0 höher als auf dem Server', $this->fixture->output);
        self::assertStringContainsString(
            'Abgebrochen, auf dem Server hat sich nichts geändert.',
            $this->fixture->output,
        );
    }

    public function testNotesAnInterruptedEarlierDeployment(): void
    {
        $this->fixture->statuses = [self::server(
            '0.9.1',
            updating: true,
        ), self::server('0.10.0', DeployFixture::COMMIT)];

        self::assertSame(0, $this->fixture->deployer()->deploy('HEAD', false));

        self::assertStringContainsString('ein früheres Deployment brach ab', $this->fixture->output);
    }

    public function testWithoutAnsweringServerOnlyFirstDeploymentGoesOn(): void
    {
        $this->fixture->statuses = [null];

        $this->expectDeployFailure('Beim ersten Deployment --first angeben.');

        $this->fixture->deployer()->deploy('HEAD', false);
    }

    public function testFirstDeploymentSkipsBackupButMigrates(): void
    {
        $this->fixture->statuses = [null, self::server('0.10.0', DeployFixture::COMMIT)];

        self::assertSame(0, $this->fixture->deployer()->deploy('HEAD', true));

        self::assertSame(['lock', 'upload', 'migrate', 'unlock'], $this->fixture->serverChanges());
        self::assertStringContainsString('✓ Version 0.10.0: erstes Deployment', $this->fixture->output);
    }

    public function testFirstDeploymentRefusesARunningApp(): void
    {
        $this->fixture->statuses = [self::server('0.9.1')];

        $this->expectDeployFailure('Auf dem Server läuft schon Version 0.9.1 (bbbbbbb). --first gilt nur beim');

        $this->fixture->deployer()->deploy('HEAD', true);
    }

    public function testFirstDeploymentNeedsServerConfig(): void
    {
        $this->fixture->statuses = [null];
        $this->fixture->runner->captures[DeployFixture::SSH . 'test -f'] = new CommandResult(1, '');

        try {
            $this->fixture->deployer()->deploy('HEAD', true);
            self::fail('Keine Ausnahme');
        } catch (DeployException $exception) {
            self::assertStringContainsString('Auf dem Server fehlt local/config.php.', $exception->getMessage());
        }
        self::assertSame([], $this->fixture->serverChanges());
    }

    public function testFailedBackupLiftsTheLockAgain(): void
    {
        $this->fixture->statuses = [self::server('0.9.1')];
        $this->fixture->runner->captures[DeployFixture::PHP . "'bin/deploy-backup' 2>&1"] = new CommandResult(
            1,
            'Platte voll',
        );

        try {
            $this->fixture->deployer()->deploy('HEAD', false);
            self::fail('Keine Ausnahme');
        } catch (DeployException $exception) {
            self::assertSame(
                'Sicherung auf dem Server schlug fehl: Platte voll Aktualisierungsmodus wieder'
                . ' aufgehoben, nichts geändert.',
                $exception->getMessage(),
            );
        }
        self::assertSame(['lock', 'backup', 'unlock'], $this->fixture->serverChanges());
    }

    public function testFailedUploadKeepsTheLock(): void
    {
        $this->fixture->statuses = [self::server('0.9.1')];
        $this->fixture->runner->streams['rsync'] = 12;

        try {
            $this->fixture->deployer()->deploy('HEAD', false);
            self::fail('Keine Ausnahme');
        } catch (DeployException $exception) {
            self::assertStringContainsString(
                "rsync schlug fehl.\nGradmesser bleibt im Aktualisierungsmodus.",
                $exception->getMessage(),
            );
            self::assertStringContainsString('bin/deploy --rollback', $exception->getMessage());
        }
        self::assertSame(['lock', 'backup', 'upload'], $this->fixture->serverChanges());
    }

    public function testFailedMigrationKeepsTheLock(): void
    {
        $this->fixture->statuses = [self::server('0.9.1')];
        $this->fixture->runner->captures[DeployFixture::PHP . "'bin/migrate' 2>&1"] = new CommandResult(1, 'kaputt');

        try {
            $this->fixture->deployer()->deploy('HEAD', false);
            self::fail('Keine Ausnahme');
        } catch (DeployException $exception) {
            self::assertStringContainsString('Migration schlug fehl: kaputt', $exception->getMessage());
        }
        self::assertSame(['lock', 'backup', 'upload', 'migrate'], $this->fixture->serverChanges());
    }

    /**
     * @return iterable<string, array{array{version: string, commit: string, updating?: bool}|null, string}>
     */
    public static function wrongResults(): iterable
    {
        yield 'keine Antwort' => [null, 'der Server meldet keinen Stand'];
        yield 'alte Version' => [['version' => '0.9.1', 'commit' => 'bbbbbbb'], 'meldet Version 0.9.1 (bbbbbbb)'];
        yield 'anderer Commit' => [['version' => '0.10.0', 'commit' => 'ccccccc'], 'meldet Version 0.10.0 (ccccccc)'];
        yield 'noch im Modus' => [
            ['version' => '0.10.0', 'commit' => DeployFixture::COMMIT, 'updating' => true],
            'im Aktualisierungsmodus',
        ];
    }

    /**
     * @param array{version: string, commit: string, updating?: bool}|null $after
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('wrongResults')]
    public function testVerificationCatchesWrongResult(?array $after, string $message): void
    {
        $this->fixture->statuses = [self::server('0.9.1'), $after];

        self::assertSame(1, $this->fixture->deployer()->deploy('HEAD', false));

        self::assertStringContainsString('Kontrolle fehlgeschlagen: Erwartet 0.10.0 (aaaaaaa)', $this->fixture->output);
        self::assertStringContainsString($message, $this->fixture->output);
    }

    public function testRollbackGoesToPreviousTagAndKeepsDatabase(): void
    {
        $this->fixture = new DeployFixture('0.9.1');
        $this->fixture->statuses = [self::server('0.10.0'), self::server('0.9.1', DeployFixture::COMMIT)];

        self::assertSame(0, $this->fixture->deployer()->rollback(false));

        self::assertSame(['lock', 'backup', 'upload', 'unlock'], $this->fixture->serverChanges());
        self::assertSame([], $this->fixture->questions);
        self::assertContains('git rev-parse --verify --quiet v0.9.1^{commit}', $this->fixture->runner->calls);
        self::assertStringContainsString('Zurück von 0.10.0 auf 0.9.1.', $this->fixture->output);
        self::assertStringContainsString(
            'Die Datenbank hat Migrationen, die 0.9.1 nicht kennt: 0003_c. Sie bleiben erhalten',
            $this->fixture->output,
        );
        self::assertStringContainsString('Fertig: Version 0.9.1', $this->fixture->output);
    }

    public function testRollbackRestoresDatabaseOnlyAfterConfirmation(): void
    {
        $this->fixture = new DeployFixture('0.9.1');
        $this->fixture->statuses = [self::server('0.10.0'), self::server('0.9.1', DeployFixture::COMMIT)];

        self::assertSame(0, $this->fixture->deployer()->rollback(true));

        self::assertSame(['lock', 'backup', 'restore', 'upload', 'unlock'], $this->fixture->serverChanges());
        self::assertStringContainsString('gradmesser-deploy-2027-03-01-120000.sqlite', $this->fixture->questions[0]);
        self::assertContains(
            DeployFixture::PHP . "'bin/deploy-backup' '--restore' 'gradmesser-deploy-2027-03-01-120000.sqlite' 2>&1",
            $this->fixture->runner->calls,
        );
        self::assertStringNotContainsString('Sie bleiben erhalten', $this->fixture->output);
    }

    public function testRollbackWithoutConfirmationChangesNothing(): void
    {
        $this->fixture->statuses = [self::server('0.10.0')];
        $this->fixture->confirmAnswer = false;

        self::assertSame(1, $this->fixture->deployer()->rollback(true));

        self::assertSame([], $this->fixture->serverChanges());
        self::assertStringContainsString('Abgebrochen', $this->fixture->output);
    }

    public function testRollbackRestoreNeedsADeployBackup(): void
    {
        $this->fixture->statuses = [self::server('0.10.0')];
        $this->fixture->runner->captures[DeployFixture::PHP . "'bin/deploy-backup' '--list'"] = new CommandResult(
            0,
            '',
        );

        $this->expectDeployFailure('Auf dem Server liegt keine Sicherung von einem Deployment.');

        $this->fixture->deployer()->rollback(true);
    }

    public function testRollbackNeedsRunningServer(): void
    {
        $this->fixture->statuses = [null];

        $this->expectDeployFailure('ein Rollback braucht ihn');

        $this->fixture->deployer()->rollback(false);
    }

    public function testNoRollbackBelowFirstDeployableVersion(): void
    {
        $this->fixture->statuses = [self::server('0.9.0')];

        $this->expectDeployFailure('Keine Version vor 0.9.0 ab 0.9.0, zu der ein Rollback möglich ist.');

        $this->fixture->deployer()->rollback(false);
    }

    public function testResumesAnInterruptedDeploymentOfTheSameCommit(): void
    {
        $this->fixture->statuses = [
            self::server('0.10.0', DeployFixture::COMMIT, updating: true),
            self::server('0.10.0', DeployFixture::COMMIT),
        ];

        self::assertSame(0, $this->fixture->deployer()->deploy('HEAD', false));

        self::assertSame(['lock', 'backup', 'upload', 'migrate', 'unlock'], $this->fixture->serverChanges());
        self::assertStringContainsString(
            '✓ Version 0.10.0: abgebrochenes Deployment wird fortgesetzt',
            $this->fixture->output,
        );
    }

    public function testSameVersionOfAnotherCommitIsNoResumption(): void
    {
        $this->fixture->statuses = [self::server('0.10.0', 'ccccccc', updating: true)];

        self::assertSame(1, $this->fixture->deployer()->deploy('HEAD', false));

        self::assertSame([], $this->fixture->serverChanges());
        self::assertStringContainsString('✗ Version 0.10.0 höher als auf dem Server', $this->fixture->output);
    }

    public function testCheckShowsAResumption(): void
    {
        $this->fixture->statuses = [self::server('0.10.0', DeployFixture::COMMIT, updating: true)];

        self::assertSame(0, $this->fixture->deployer()->check('HEAD'));

        self::assertStringContainsString(
            '✓ Version 0.10.0: abgebrochenes Deployment wird fortgesetzt',
            $this->fixture->output,
        );
    }

    public function testFirstDeploymentResumesWhileTheDatabaseIsStillEmpty(): void
    {
        $this->fixture->statuses = [
            self::server('0.10.0', DeployFixture::COMMIT, updating: true),
            self::server('0.10.0', DeployFixture::COMMIT),
        ];
        $this->fixture->runner->captures[DeployFixture::PHP . "'bin/migrate' '--status'"] = new CommandResult(
            0,
            "Ausstehend:\n  0001_a\n  0002_b\n",
        );

        self::assertSame(0, $this->fixture->deployer()->deploy('HEAD', true));

        self::assertSame(['lock', 'upload', 'migrate', 'unlock'], $this->fixture->serverChanges());
    }

    public function testFirstDeploymentRefusesADatabaseWithMigrations(): void
    {
        $this->fixture->statuses = [self::server('0.10.0', DeployFixture::COMMIT, updating: true)];
        $this->fixture->runner->captures[DeployFixture::PHP . "'bin/migrate' '--status'"] = new CommandResult(
            0,
            "Ausstehend:\n  0002_b\n",
        );

        try {
            $this->fixture->deployer()->deploy('HEAD', true);
            self::fail('Keine Ausnahme');
        } catch (DeployException $exception) {
            self::assertStringContainsString('--first gilt nur beim ersten Deployment', $exception->getMessage());
        }
        self::assertSame([], $this->fixture->serverChanges());
    }

    public function testUnreadableServerConfigStopsBeforeTheServerChanges(): void
    {
        $this->fixture->statuses = [self::server('0.9.1')];
        $this->fixture->runner->captures[DeployFixture::PHP . "'bin/migrate' '--status'"] = new CommandResult(
            1,
            'Der Mailversand ist unvollständig oder ungültig eingerichtet: mail_encryption',
        );

        try {
            $this->fixture->deployer()->deploy('HEAD', false);
            self::fail('Keine Ausnahme');
        } catch (DeployException $exception) {
            self::assertSame(
                'Stand der Migrationen ließ sich nicht lesen: Der Mailversand ist unvollständig oder ungültig'
                . ' eingerichtet: mail_encryption' . "\nAuf dem Server hat sich nichts geändert.",
                $exception->getMessage(),
            );
        }
        self::assertSame([], $this->fixture->serverChanges());
    }
}
