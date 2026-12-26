<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Config;

use Gradmesser\Config\Config;
use Gradmesser\Config\ConfigException;
use Gradmesser\Tests\Support\TemporaryDirectory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ConfigTest extends TestCase
{
    private TemporaryDirectory $directory;

    protected function setUp(): void
    {
        $this->directory = new TemporaryDirectory();
    }

    protected function tearDown(): void
    {
        $this->directory->remove();
    }

    public function testLoadsValuesFromFile(): void
    {
        $path = $this->directory->write(
            'config.php',
            "<?php return ['log_path' => '/tmp/logs', 'repository_url' => 'https://example.org/repo'];"
        );

        $config = Config::fromFile($path);

        self::assertSame('/tmp/logs', $config->logPath());
        self::assertSame('https://example.org/repo', $config->repositoryUrl());
    }

    public function testMissingFileNamesTemplateButNotPath(): void
    {
        $path = $this->directory->path . '/missing.php';

        try {
            Config::fromFile($path);
            self::fail('Ausnahme erwartet');
        } catch (ConfigException $exception) {
            self::assertStringContainsString('config.example.php', $exception->getMessage());
            self::assertStringNotContainsString($path, $exception->getMessage());
        }
    }

    public function testFileMustReturnArray(): void
    {
        $path = $this->directory->write('config.php', "<?php return 'kein Array';");

        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage('Array');

        Config::fromFile($path);
    }

    /**
     * @return iterable<string, array{array<mixed>}>
     */
    public static function incompleteConfigurations(): iterable
    {
        yield 'leer' => [[]];
        yield 'Leerzeichen' => [['log_path' => '   ']];
        yield 'kein Text' => [['log_path' => 42]];
        yield 'null' => [['log_path' => null]];
    }

    /**
     * @param array<mixed> $values
     */
    #[DataProvider('incompleteConfigurations')]
    public function testMissingRequiredValueIsReportedByKey(array $values): void
    {
        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage('log_path');

        Config::fromArray($values);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function emptyRepositoryUrls(): iterable
    {
        yield 'fehlt' => [null];
        yield 'leer' => [''];
        yield 'Leerzeichen' => ['  '];
        yield 'kein Text' => [false];
    }

    #[DataProvider('emptyRepositoryUrls')]
    public function testEmptyRepositoryUrlMeansNoLink(mixed $value): void
    {
        $config = Config::fromArray(['log_path' => '/tmp/logs', 'repository_url' => $value]);

        self::assertNull($config->repositoryUrl());
    }
}
