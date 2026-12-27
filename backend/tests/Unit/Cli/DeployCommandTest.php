<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Cli;

use Gradmesser\Cli\DeployCommand;
use Gradmesser\Clock\SystemClock;
use Gradmesser\Deploy\Deployer;
use Gradmesser\Deploy\DeployerFactory;
use Gradmesser\Deploy\DeployException;
use Gradmesser\Tests\Support\TemporaryDirectory;
use Gradmesser\Tests\Unit\Deploy\DeployEnvironmentTest;
use Gradmesser\Tests\Unit\Deploy\DeployFixture;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;

final class DeployCommandTest extends TestCase
{
    private DeployFixture $fixture;
    private int $created = 0;

    protected function setUp(): void
    {
        $this->fixture = new DeployFixture();
    }

    protected function tearDown(): void
    {
        $this->fixture->root->remove();
    }

    private function command(): DeployCommand
    {
        return new DeployCommand(
            function (): Deployer {
                $this->created++;

                return $this->fixture->deployer();
            },
            $this->fixture->write(...),
        );
    }

    /**
     * @return iterable<string, array{list<string>}>
     */
    public static function wrongDeployArguments(): iterable
    {
        yield 'ohne Commit' => [[]];
        yield 'zwei Commits' => [['a', 'b']];
        yield 'unbekannte Option' => [['abc', '--force']];
        yield 'Rollback mit Commit' => [['--rollback', 'abc']];
        yield 'Rollback mit first' => [['--rollback', '--first']];
        yield 'restore ohne Rollback' => [['abc', '--restore-db']];
    }

    /**
     * @param list<string> $arguments
     */
    #[DataProvider('wrongDeployArguments')]
    public function testWrongArgumentsShowUsageWithoutReadingConfig(array $arguments): void
    {
        self::assertSame(2, $this->command()->deploy($arguments));

        self::assertSame(DeployCommand::USAGE . "\n", $this->fixture->output);
        self::assertSame(0, $this->created);
    }

    public function testWrongCheckArgumentsShowUsage(): void
    {
        self::assertSame(2, $this->command()->check(['a', 'b']));
        self::assertSame(2, $this->command()->check(['--first']));

        self::assertSame(str_repeat(DeployCommand::CHECK_USAGE . "\n", 2), $this->fixture->output);
    }

    public function testDeploysTheGivenCommit(): void
    {
        $this->fixture->statuses = [
            ['version' => '0.9.1', 'commit' => 'bbbbbbb'],
            ['version' => '0.10.0', 'commit' => DeployFixture::COMMIT],
        ];

        self::assertSame(0, $this->command()->deploy([DeployFixture::COMMIT]));

        $resolve = 'git rev-parse --verify --quiet ' . DeployFixture::COMMIT . '^{commit}';
        self::assertContains($resolve, $this->fixture->runner->calls);
    }

    public function testFirstAndRollbackOptionsReachTheDeployer(): void
    {
        $this->fixture->statuses = [['version' => '0.9.1', 'commit' => 'bbbbbbb']];
        self::assertSame(1, $this->command()->deploy(['HEAD', '--first']));
        self::assertStringContainsString('Abbruch: Auf dem Server läuft schon', $this->fixture->output);

        $this->fixture->statuses = [['version' => '0.10.0', 'commit' => 'bbbbbbb']];
        $this->fixture->confirmAnswer = false;
        self::assertSame(1, $this->command()->deploy(['--restore-db', '--rollback']));
        self::assertCount(1, $this->fixture->questions);
    }

    public function testCheckUsesHeadByDefault(): void
    {
        $this->fixture->statuses = [null];

        self::assertSame(0, $this->command()->check([]));

        self::assertContains('git rev-parse --verify --quiet HEAD^{commit}', $this->fixture->runner->calls);
    }

    public function testDeployErrorsBecomeAbort(): void
    {
        $command = new DeployCommand(
            static fn (): Deployer => throw new DeployException('local/deploy.env fehlt.'),
            $this->fixture->write(...),
        );

        self::assertSame(1, $command->check([]));
        self::assertSame("Abbruch: local/deploy.env fehlt.\n", $this->fixture->output);
    }

    public function testFactoryReadsDeployEnvOfTheProject(): void
    {
        $root = new TemporaryDirectory();
        try {
            $root->write('local/deploy.env', DeployEnvironmentTest::VALID);
            $noop = static function (string $text): void {
            };

            $no = static fn (): bool => false;
            $deployer = DeployerFactory::create($root->path, new MockHttpClient(), new SystemClock(), $noop, $no);

            self::assertInstanceOf(Deployer::class, $deployer);
            $this->expectException(DeployException::class);
            DeployerFactory::create('/gibt/es/nicht', new MockHttpClient(), new SystemClock(), $noop, $no);
        } finally {
            $root->remove();
        }
    }
}
