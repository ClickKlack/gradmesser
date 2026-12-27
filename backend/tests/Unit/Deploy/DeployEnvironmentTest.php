<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Deploy;

use Gradmesser\Deploy\DeployEnvironment;
use Gradmesser\Deploy\DeployException;
use Gradmesser\Tests\Support\TemporaryDirectory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DeployEnvironmentTest extends TestCase
{
    public const VALID = <<<'ENV'
        # Kommentar
        DEPLOY_SSH_HOST=example-host
        DEPLOY_REMOTE_DIR="/srv/example/gradmesser/"
        DEPLOY_SITE_URL='https://gradmesser.example.org/'

        DEPLOY_PHP = php
        ENV;

    public function testReadsAndNormalisesValues(): void
    {
        $environment = DeployEnvironment::fromString(self::VALID);

        self::assertSame('example-host', $environment->sshHost);
        self::assertSame('/srv/example/gradmesser', $environment->remoteDirectory);
        self::assertSame('https://gradmesser.example.org', $environment->siteUrl);
        self::assertSame('php', $environment->php);
        self::assertSame('example-host:/srv/example/gradmesser/', $environment->rsyncTarget());
    }

    public function testReadsFile(): void
    {
        $directory = new TemporaryDirectory();
        try {
            $file = $directory->write('deploy.env', self::VALID);

            self::assertSame('example-host', DeployEnvironment::fromFile($file)->sshHost);
        } finally {
            $directory->remove();
        }
    }

    public function testMissingFileNamesTheTemplate(): void
    {
        $this->expectException(DeployException::class);
        $this->expectExceptionMessage('local/deploy.env fehlt. Vorlage: deploy.env.example.');

        DeployEnvironment::fromFile('/gibt/es/nicht/deploy.env');
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function invalidValues(): iterable
    {
        yield 'Host fehlt' => ['DEPLOY_SSH_HOST', '', 'DEPLOY_SSH_HOST fehlt.'];
        yield 'Host mit Option' => ['DEPLOY_SSH_HOST', '-oProxyCommand=x', 'DEPLOY_SSH_HOST muss'];
        yield 'Host mit Leerzeichen' => ['DEPLOY_SSH_HOST', 'a b', 'DEPLOY_SSH_HOST muss'];
        yield 'Pfad relativ' => ['DEPLOY_REMOTE_DIR', 'srv/app', 'DEPLOY_REMOTE_DIR muss ein absoluter Pfad sein'];
        yield 'Pfad nach oben' => ['DEPLOY_REMOTE_DIR', '/srv/../etc', 'DEPLOY_REMOTE_DIR muss'];
        yield 'Pfad mit Shell-Zeichen' => ['DEPLOY_REMOTE_DIR', '/srv/a;rm', 'DEPLOY_REMOTE_DIR muss'];
        yield 'Adresse ohne https' => ['DEPLOY_SITE_URL', 'http://example.org', 'DEPLOY_SITE_URL muss eine https'];
        yield 'PHP mit Leerzeichen' => ['DEPLOY_PHP', 'php -d x=1', 'DEPLOY_PHP muss'];
        yield 'PHP fehlt' => ['DEPLOY_PHP', '', 'DEPLOY_PHP fehlt.'];
    }

    #[DataProvider('invalidValues')]
    public function testRejectsInvalidValuesByKeyOnly(string $key, string $value, string $message): void
    {
        $content = (string) preg_replace('/^\s*' . $key . '\s*=.*$/m', $key . '=' . $value, self::VALID);

        try {
            DeployEnvironment::fromString($content);
            self::fail('Keine Ausnahme');
        } catch (DeployException $exception) {
            self::assertStringContainsString($message, $exception->getMessage());
            if ($value !== '') {
                self::assertStringNotContainsString($value, $exception->getMessage());
            }
        }
    }
}
