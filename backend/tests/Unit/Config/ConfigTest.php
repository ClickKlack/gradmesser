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
    private const VALID = ['log_path' => '/tmp/logs', 'database_path' => '/tmp/db.sqlite'];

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
            "<?php return ['log_path' => '/tmp/logs', 'database_path' => '/tmp/db.sqlite',"
            . " 'database_journal_mode' => 'WAL', 'repository_url' => 'https://example.org/repo'];"
        );

        $config = Config::fromFile($path);

        self::assertSame('/tmp/logs', $config->logPath());
        self::assertSame('https://example.org/repo', $config->repositoryUrl());
        self::assertSame('/tmp/db.sqlite', $config->databasePath());
        self::assertSame('WAL', $config->databaseJournalMode());
    }

    public function testJournalModeDefaultsToDelete(): void
    {
        foreach ([null, '', ' ', 5] as $value) {
            $config = Config::fromArray(self::VALID + ['database_journal_mode' => $value]);

            self::assertSame('DELETE', $config->databaseJournalMode());
        }
    }

    public function testAllMissingKeysAreNamedTogether(): void
    {
        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage('log_path, database_path');

        Config::fromArray([]);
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
     * @return iterable<string, array{string, mixed}>
     */
    public static function incompleteConfigurations(): iterable
    {
        foreach (Config::REQUIRED_KEYS as $key) {
            yield $key . ' fehlt' => [$key, null];
            yield $key . ' Leerzeichen' => [$key, '   '];
            yield $key . ' kein Text' => [$key, 42];
        }
    }

    #[DataProvider('incompleteConfigurations')]
    public function testMissingRequiredValueIsReportedByKey(string $key, mixed $value): void
    {
        $values = self::VALID;
        $values[$key] = $value;

        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage($key);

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
        $config = Config::fromArray(self::VALID + ['repository_url' => $value]);

        self::assertNull($config->repositoryUrl());
    }

    public function testSubtitleIsTrimmed(): void
    {
        $config = Config::fromArray(self::VALID + ['subtitle' => '  Ein Temperaturarchiv  ']);

        self::assertSame('Ein Temperaturarchiv', $config->subtitle());
    }

    #[DataProvider('emptyRepositoryUrls')]
    public function testEmptySubtitleMeansStandardText(mixed $value): void
    {
        self::assertNull(Config::fromArray(self::VALID + ['subtitle' => $value])->subtitle());
    }

    public function testBackupPathAndCronTokenAreOptional(): void
    {
        $config = Config::fromArray(self::VALID);

        self::assertNull($config->backupPath());
        self::assertNull($config->cronToken());
    }

    #[DataProvider('emptyRepositoryUrls')]
    public function testEmptyBackupPathAndCronTokenMeanNotConfigured(mixed $value): void
    {
        $config = Config::fromArray(self::VALID + ['backup_path' => $value, 'cron_token' => $value]);

        self::assertNull($config->backupPath());
        self::assertNull($config->cronToken());
    }

    public function testBackupPathAndCronTokenAreTrimmed(): void
    {
        $config = Config::fromArray(self::VALID + ['backup_path' => ' /srv/backups ', 'cron_token' => ' geheim ']);

        self::assertSame('/srv/backups', $config->backupPath());
        self::assertSame('geheim', $config->cronToken());
    }

    public function testCookiesAreSecureByDefault(): void
    {
        self::assertTrue(Config::fromArray(['log_path' => '/l', 'database_path' => '/d.sqlite'])->secureCookies());
    }

    /**
     * @return iterable<string, array{mixed, bool}>
     */
    public static function secureCookieValues(): iterable
    {
        yield 'false schaltet ab' => [false, false];
        yield 'true' => [true, true];
        yield 'Text bleibt sicher' => ['false', true];
        yield '0 bleibt sicher' => [0, true];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('secureCookieValues')]
    public function testOnlyFalseDisablesSecureCookies(mixed $value, bool $expected): void
    {
        $config = Config::fromArray(['log_path' => '/l', 'database_path' => '/d.sqlite', 'secure_cookies' => $value]);

        self::assertSame($expected, $config->secureCookies());
    }
}
