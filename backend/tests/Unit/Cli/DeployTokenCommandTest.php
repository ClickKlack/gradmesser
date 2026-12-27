<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Cli;

use Gradmesser\Cli\DeployTokenCommand;
use Gradmesser\Config\Config;
use Gradmesser\Deploy\DeployToken;
use Gradmesser\Tests\Support\SequenceRandomSource;
use PHPUnit\Framework\TestCase;

final class DeployTokenCommandTest extends TestCase
{
    public function testPrintsTokenForDeployEnvAndHashThatConfigAccepts(): void
    {
        $output = '';
        $write = static function (string $text) use (&$output): void {
            $output .= $text;
        };
        $command = new DeployTokenCommand(new SequenceRandomSource(), $write);

        self::assertSame(0, $command->run());

        $token = str_repeat('00000001', 8);
        self::assertStringContainsString("DEPLOY_TOKEN=$token\n", $output);
        self::assertMatchesRegularExpression("/^'deploy_token_hash' => '[0-9a-f]{64}',$/m", $output);
        $configLine = (string) preg_replace('/^(?!\'deploy_token_hash\').*$/m', '', $output);
        $values = eval('return [' . $configLine . '];');
        self::assertIsArray($values);
        $hash = Config::fromArray(['log_path' => '/l', 'database_path' => '/d.sqlite'] + $values)->deployTokenHash();
        self::assertNotNull($hash);
        self::assertTrue(DeployToken::matches($token, $hash));
        self::assertStringContainsString('Geheim halten', $output);
    }
}
