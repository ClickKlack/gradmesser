<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Cli;

use Gradmesser\Cli\VapidKeysCommand;
use Gradmesser\Config\Config;
use Gradmesser\Tests\Support\PushKeys;
use Gradmesser\Push\VapidKeys;
use PHPUnit\Framework\TestCase;

final class VapidKeysCommandTest extends TestCase
{
    public function testPrintsConfigLinesThatConfigAccepts(): void
    {
        $output = '';
        $command = new VapidKeysCommand(
            static fn (): array => VapidKeys::create(),
            static function (string $text) use (&$output): void {
                $output .= $text;
            },
        );

        self::assertSame(0, $command->run());

        $values = eval('return [' . $output . '];');
        self::assertIsArray($values);
        $settings = Config::fromArray(['log_path' => '/l', 'database_path' => '/d.sqlite'] + $values)->pushSettings();
        self::assertNotNull($settings);
        self::assertSame('mailto:admin@example.org', $settings->subject);
        self::assertStringContainsString('geheim', $output);
    }

    public function testUsesGivenKeys(): void
    {
        $keys = PushKeys::config();
        $output = '';
        (new VapidKeysCommand(
            static fn (): array => [
                'publicKey' => $keys['vapid_public_key'],
                'privateKey' => $keys['vapid_private_key'],
            ],
            static function (string $text) use (&$output): void {
                $output .= $text;
            },
        ))->run();

        self::assertStringContainsString("'vapid_public_key' => '{$keys['vapid_public_key']}'", $output);
    }
}
