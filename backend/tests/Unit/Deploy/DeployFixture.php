<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Deploy;

use Gradmesser\Deploy\BackupFetcher;
use Gradmesser\Deploy\Deployer;
use Gradmesser\Deploy\DeployEnvironment;
use Gradmesser\Deploy\GitRepository;
use Gradmesser\Deploy\Preflight;
use Gradmesser\Deploy\ReleaseBuilder;
use Gradmesser\Deploy\RemoteShell;
use Gradmesser\Deploy\Rsync;
use Gradmesser\Deploy\StatusPage;
use Gradmesser\Tests\Support\BackupBytes;
use Gradmesser\Tests\Support\FixedClock;
use Gradmesser\Tests\Support\TemporaryDirectory;
use Gradmesser\Tooling\CommandResult;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Ein vollständiger Deployer über erfundenen Befehlen: Git kennt die Tags
 * v0.8.0 bis v0.10.0, tar legt einen kleinen Stand an, der Server antwortet
 * nacheinander mit den Ständen aus $statuses.
 */
final class DeployFixture
{
    public const REVISION = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
    public const COMMIT = 'aaaaaaa';
    public const SSH = 'ssh -o BatchMode=yes example-host ';
    public const PHP = self::SSH . "cd '/srv/example/gradmesser' && 'php' ";

    public readonly TemporaryDirectory $root;
    public readonly ScriptedRunner $runner;
    public string $output = '';
    public bool $confirmAnswer = true;
    /** @var list<string> */
    public array $questions = [];
    /** @var list<array{version: string, commit: string, updating?: bool}|null> */
    public array $statuses = [];

    public function __construct(string $version = '0.10.0')
    {
        $this->root = new TemporaryDirectory();
        $this->runner = new ScriptedRunner([
            ...PreflightTest::greenGit(),
            'git rev-parse --verify --quiet refs/tags/v0.9.0^{commit}' => new CommandResult(1, ''),
            'git rev-parse --verify --quiet refs/tags/v' . $version . '^{commit}' => self::ok(self::REVISION),
            'git rev-parse --verify --quiet ' => new CommandResult(0, self::REVISION . "\n"),
            'git rev-parse --short=7 ' => new CommandResult(0, self::COMMIT . "\n"),
            'git show ' . self::REVISION . ':VERSION' => new CommandResult(0, $version . "\n"),
            'git archive ' => new CommandResult(0, ''),
            'tar -xf ' => static function (array $command): CommandResult {
                self::writeSource($command[4]);

                return new CommandResult(0, '');
            },
            'git tag --list v*' => new CommandResult(0, "v0.8.0\nv0.9.0\nv0.9.1\nv0.10.0\n"),
            'git log --oneline --no-merges ' => new CommandResult(0, "a1 Neu\n"),
            'git ls-tree --name-only bbbbbbb:backend/migrations' => self::ok("0001_a.sql\n0002_b.sql\n0003_c.sql\n"),
            'git ls-tree --name-only ' => new CommandResult(0, "0001_a.sql\n"),
            'rsync' => new CommandResult(0, ">f+++++++++ public/index.html\n"),
            self::SSH => new CommandResult(0, ''),
            self::PHP . "'bin/deploy-backup' 2>&1" => self::ok("gradmesser-deploy-2027-03-14-160000.sqlite\n"),
            self::PHP . "'bin/maintenance' 'backup'" => new CommandResult(0, BackupBytes::valid()),
            self::PHP . "'bin/deploy-backup' '--list'" => self::ok("gradmesser-deploy-2027-03-01-120000.sqlite\n"),
            self::PHP . "'bin/deploy-backup' '--restore'" => new CommandResult(0, "Zurückgespielt.\n"),
            self::PHP . "'bin/migrate' 2>&1" => new CommandResult(0, "Ausgeführt: 0002_b\n"),
            self::PHP . "'bin/migrate' '--status'" => new CommandResult(0, "Datenbank ist aktuell.\n"),
        ]);
    }

    private static function ok(string $output): CommandResult
    {
        return new CommandResult(0, $output);
    }

    public function builder(): ReleaseBuilder
    {
        $runner = $this->runner;

        return new ReleaseBuilder(
            $this->root->path,
            static fn (): ScriptedRunner => $runner,
            FixedClock::at('2027-03-14T15:00:00Z'),
            $this->write(...),
        );
    }

    public function write(string $text): void
    {
        $this->output .= $text;
    }

    public function deployer(): Deployer
    {
        $environment = DeployEnvironment::fromString(DeployEnvironmentTest::VALID);
        $runner = $this->runner;
        $git = new GitRepository($runner);
        $remote = new RemoteShell($runner, $environment);
        $http = new MockHttpClient(function (): MockResponse {
            $status = array_shift($this->statuses);

            return $status === null
                ? new MockResponse('', ['http_code' => 404])
                : new MockResponse(json_encode(['updating' => false, ...$status], JSON_THROW_ON_ERROR));
        });

        return new Deployer(
            $this->builder(),
            new Preflight($git, $runner),
            $git,
            new StatusPage($http, $environment),
            $remote,
            new Rsync($runner, $environment),
            new BackupFetcher($remote, $this->root->path),
            $this->write(...),
            function (string $question): bool {
                $this->questions[] = $question;

                return $this->confirmAnswer;
            },
        );
    }

    /**
     * Befehle, die den Server verändern, in ihrer Reihenfolge.
     *
     * @return list<string>
     */
    public function serverChanges(): array
    {
        $changes = [];
        foreach ($this->runner->calls as $call) {
            $changes[] = match (true) {
                str_contains($call, 'touch ') => 'lock',
                str_contains($call, 'rm -f ') => 'unlock',
                str_contains($call, "'bin/deploy-backup' 2>&1") => 'backup',
                str_contains($call, "'--restore'") => 'restore',
                str_contains($call, "'bin/migrate' 2>&1") => 'migrate',
                str_starts_with($call, 'rsync --recursive') && !str_contains($call, '--dry-run') => 'upload',
                default => null,
            };
        }

        return array_values(array_filter($changes));
    }

    public static function writeSource(string $source): void
    {
        $files = [
            'public/index.html' => '<!doctype html>',
            'public/index.php' => '<?php',
            'backend/src/App.php' => '<?php',
            'backend/resources/lang/de.php' => '<?php return [];',
            'backend/migrations/0001_a.sql' => '',
            'backend/migrations/0002_b.sql' => '',
            'backend/tests/AppTest.php' => '<?php',
            'vendor/autoload.php' => '<?php',
            'LICENSE' => 'MIT',
            'bin/git-hook' => '#!',
            'frontend/src/main.ts' => '',
        ];
        foreach (ReleaseBuilder::SERVER_SCRIPTS as $script) {
            $files['bin/' . $script] = '#!';
        }
        foreach ($files as $path => $content) {
            if (!is_dir(dirname($source . '/' . $path))) {
                mkdir(dirname($source . '/' . $path), 0o755, true);
            }
            file_put_contents($source . '/' . $path, $content);
        }
    }
}
