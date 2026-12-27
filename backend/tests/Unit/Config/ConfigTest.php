<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Config;

use Gradmesser\Config\Config;
use Gradmesser\Config\ConfigException;
use Gradmesser\Tests\Support\MailConfig;
use Gradmesser\Tests\Support\PushKeys;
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

    public function testDeployTokenHashIsOptional(): void
    {
        self::assertNull(Config::fromArray(self::VALID)->deployTokenHash());
        self::assertNull(Config::fromArray(self::VALID + ['deploy_token_hash' => ' '])->deployTokenHash());
        $hash = str_repeat('ab', 32);
        self::assertSame($hash, Config::fromArray(self::VALID + ['deploy_token_hash' => " $hash "])->deployTokenHash());
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidDeployTokenHashes(): array
    {
        return [
            'zu kurz' => [str_repeat('a', 63)],
            'Großbuchstaben' => [str_repeat('A', 64)],
            'Schlüssel statt Hash' => ['geheim'],
            'Zahl' => [42],
        ];
    }

    #[DataProvider('invalidDeployTokenHashes')]
    public function testInvalidDeployTokenHashStopsStartup(mixed $value): void
    {
        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage('deploy_token_hash muss der SHA-256-Hash aus bin/generate-deploy-token sein');

        Config::fromArray(self::VALID + ['deploy_token_hash' => $value]);
    }

    public function testMailIsOffWithoutHost(): void
    {
        self::assertNull(Config::fromArray(self::VALID)->mailSettings());
        self::assertNull(Config::fromArray(self::VALID + ['mail_host' => ' ', 'mail_port' => 587])->mailSettings());
    }

    public function testCompleteMailSettings(): void
    {
        $settings = Config::fromArray(['mail_password' => ' mit Rand '] + self::VALID + MailConfig::VALUES)
            ->mailSettings();

        self::assertNotNull($settings);
        self::assertSame('smtp.example.org', $settings->host);
        self::assertSame(587, $settings->port);
        self::assertSame('starttls', $settings->encryption);
        self::assertSame('gradmesser@example.org', $settings->username);
        self::assertSame(' mit Rand ', $settings->password);
        self::assertSame('gradmesser@example.org', $settings->fromAddress);
        self::assertSame('admin@example.org', $settings->adminAddress);
    }

    /**
     * @return iterable<string, array{string, mixed}>
     */
    public static function invalidMailValues(): iterable
    {
        yield 'Port als Text' => ['mail_port', '587'];
        yield 'Port null' => ['mail_port', 0];
        yield 'Port zu groß' => ['mail_port', 70000];
        yield 'unverschlüsselt' => ['mail_encryption', 'none'];
        yield 'ohne Benutzer' => ['mail_username', ''];
        yield 'ohne Passwort' => ['mail_password', ''];
        yield 'Passwort kein Text' => ['mail_password', 123];
        yield 'Absender ungültig' => ['mail_from', 'gradmesser'];
        yield 'Admin fehlt' => ['admin_email', null];
    }

    #[DataProvider('invalidMailValues')]
    public function testIncompleteMailSettingsStopStartupNamingTheKey(string $key, mixed $value): void
    {
        $values = MailConfig::VALUES;
        $values[$key] = $value;

        try {
            Config::fromArray(self::VALID + $values);
            self::fail('Fehler erwartet');
        } catch (ConfigException $exception) {
            self::assertSame(
                'Der Mailversand ist unvollständig oder ungültig eingerichtet: ' . $key,
                $exception->getMessage(),
            );
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function loopbackHosts(): iterable
    {
        yield 'Name' => ['localhost'];
        yield 'IPv4' => ['127.0.0.1'];
        yield 'IPv6' => ['::1'];
    }

    #[DataProvider('loopbackHosts')]
    public function testLocalMailCatcherNeedsNeitherEncryptionNorLogin(string $host): void
    {
        $settings = Config::fromArray(self::VALID + [
            'mail_host' => $host,
            'mail_port' => 1025,
            'mail_encryption' => 'none',
            'mail_from' => 'gradmesser@example.org',
            'admin_email' => 'admin@example.org',
        ])->mailSettings();

        self::assertNotNull($settings);
        self::assertSame('none', $settings->encryption);
        self::assertSame('', $settings->username);
        self::assertSame('', $settings->password);
        self::assertFalse($settings->needsLogin());
    }

    public function testRemoteServerMustNotBeUnencrypted(): void
    {
        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage('eingerichtet: mail_encryption');

        Config::fromArray(self::VALID + ['mail_encryption' => 'none'] + MailConfig::VALUES);
    }

    public function testRemoteServerNeedsLogin(): void
    {
        $values = ['mail_username' => '', 'mail_password' => ''] + MailConfig::VALUES;

        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage('eingerichtet: mail_username, mail_password');

        Config::fromArray(self::VALID + $values);
    }

    public function testLocalLoginNeedsBothValues(): void
    {
        $values = ['mail_host' => 'localhost', 'mail_password' => ''] + MailConfig::VALUES;

        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage('eingerichtet: mail_password');

        Config::fromArray(self::VALID + $values);
    }

    public function testMailErrorNamesAllKeysButNoValues(): void
    {
        try {
            Config::fromArray(self::VALID + ['mail_host' => 'smtp.example.org', 'mail_password' => 'geheim']);
            self::fail('Fehler erwartet');
        } catch (ConfigException $exception) {
            self::assertStringContainsString(
                'mail_port, mail_encryption, mail_username, mail_from, admin_email',
                $exception->getMessage(),
            );
            self::assertStringNotContainsString('geheim', $exception->getMessage());
            self::assertStringNotContainsString('example.org', $exception->getMessage());
        }
    }

    public function testPushIsOffWithoutPublicKey(): void
    {
        self::assertNull(Config::fromArray(self::VALID)->pushSettings());
        self::assertNull(Config::fromArray(self::VALID + ['vapid_public_key' => ' '])->pushSettings());
    }

    public function testCompletePushSettings(): void
    {
        $keys = PushKeys::config();

        $settings = Config::fromArray(self::VALID + $keys)->pushSettings();

        self::assertNotNull($settings);
        self::assertSame($keys['vapid_public_key'], $settings->publicKey);
        self::assertSame($keys['vapid_private_key'], $settings->privateKey);
        self::assertSame('mailto:admin@example.org', $settings->subject);
    }

    public function testHttpsSubjectIsAllowed(): void
    {
        $settings = Config::fromArray(self::VALID + ['vapid_subject' => 'https://example.org'] + PushKeys::config())
            ->pushSettings();

        self::assertSame('https://example.org', $settings?->subject);
    }

    /**
     * @return iterable<string, array{string, mixed}>
     */
    public static function invalidPushValues(): iterable
    {
        yield 'öffentlicher Schlüssel zu kurz' => ['vapid_public_key', 'abc'];
        yield 'privater Schlüssel fehlt' => ['vapid_private_key', ''];
        yield 'privater Schlüssel kein Base64url' => ['vapid_private_key', 'ä+/'];
        yield 'Kontakt ohne mailto' => ['vapid_subject', 'admin@example.org'];
        yield 'Kontakt über http' => ['vapid_subject', 'http://example.org'];
        yield 'Kontakt fehlt' => ['vapid_subject', null];
    }

    #[DataProvider('invalidPushValues')]
    public function testIncompletePushSettingsStopStartupNamingTheKey(string $key, mixed $value): void
    {
        $values = PushKeys::config();
        $values[$key] = $value;

        try {
            Config::fromArray(self::VALID + $values);
            self::fail('Fehler erwartet');
        } catch (ConfigException $exception) {
            self::assertSame('Push ist unvollständig oder ungültig eingerichtet: ' . $key, $exception->getMessage());
        }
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
