<?php

declare(strict_types=1);

namespace Gradmesser\Deploy;

use Closure;
use Gradmesser\Clock\Clock;
use Gradmesser\Tooling\CommandRunner;
use Gradmesser\Tooling\ProcessCommandRunner;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Verdrahtet den Deployer mit echten Befehlen, für bin/deploy und bin/deploy-check.
 */
final class DeployerFactory
{
    /**
     * @param Closure(string): void $write
     * @param Closure(string): bool $confirm
     */
    public static function create(
        string $projectRoot,
        HttpClientInterface $http,
        Clock $clock,
        Closure $write,
        Closure $confirm,
    ): Deployer {
        $environment = DeployEnvironment::fromFile($projectRoot . '/local/deploy.env');
        $runnerIn = static fn (string $directory): CommandRunner => new ProcessCommandRunner($directory);
        $runner = $runnerIn($projectRoot);
        $git = new GitRepository($runner);
        $remote = new RemoteShell($runner, $environment);

        return new Deployer(
            new ReleaseBuilder($projectRoot, $runnerIn, $clock, $write),
            new Preflight($git, $runner),
            $git,
            new StatusPage($http, $environment),
            $remote,
            new Rsync($runner, $environment),
            new BackupFetcher($remote, $projectRoot),
            $write,
            $confirm,
        );
    }
}
