<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Environment;

use Gradmesser\Config\Config;
use Gradmesser\Environment\CheckResult;
use Gradmesser\Environment\CurlHttpProbe;
use Gradmesser\Environment\EnvironmentCheck;
use Gradmesser\Environment\HttpProbe;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class EnvironmentCheckTest extends TestCase
{
    private Config $config;

    protected function setUp(): void
    {
        $this->config = Config::fromArray(['log_path' => '/srv/logs/', 'database_path' => '/srv/data/db.sqlite']);
    }

    public function testEverythingPresentPasses(): void
    {
        $results = $this->check()->run($this->config);

        self::assertTrue(EnvironmentCheck::allPassed($results));
        self::assertSame(
            [
                '✓ PHP ab 8.2.0: 8.2.0',
                '✓ Erweiterung pdo_sqlite', '✓ Erweiterung zip', '✓ Erweiterung mbstring', '✓ Erweiterung gd',
                '✓ Erweiterung xml', '✓ Erweiterung intl', '✓ Erweiterung curl', '✓ Erweiterung openssl',
                '✓ SQLite ab 3.38.0: 3.45.1',
                '✓ Logordner beschreibbar',
                '✓ Datenbankordner beschreibbar',
                '✓ Datenbank aktuell',
                '✓ Verbindung zu opendata.dwd.de',
                '– HTTPS: nur im Browser prüfbar, kommt mit der Admin-Seite',
                '– Letzter Cronlauf: steht auf der Admin-Seite',
                '– Mailversand: Testmail über die Admin-Seite',
            ],
            array_map(static fn (CheckResult $result): string => $result->line(), $results)
        );
    }

    public function testOldPhpFails(): void
    {
        $lines = $this->lines($this->check(phpVersion: '8.1.27'));

        self::assertContains('✗ PHP ab 8.2.0: vorhanden ist 8.1.27', $lines);
    }

    public function testOldSqliteFails(): void
    {
        $lines = $this->lines($this->check(sqliteVersion: '3.7.17'));

        self::assertContains('✗ SQLite ab 3.38.0: vorhanden ist 3.7.17', $lines);
    }

    public function testSqliteWithoutPdoSqliteFails(): void
    {
        $lines = $this->lines($this->check(sqliteVersion: null));

        self::assertContains('✗ SQLite ab 3.38.0: nicht ermittelbar, pdo_sqlite fehlt', $lines);
    }

    public function testMissingExtensionFails(): void
    {
        $lines = $this->lines($this->check(extensions: static fn (string $name): bool => $name !== 'intl'));

        self::assertContains('✗ Erweiterung intl: fehlt', $lines);
        self::assertContains('✓ Erweiterung zip', $lines);
    }

    public function testUnwritableFoldersFailWithPath(): void
    {
        $checked = [];
        $writable = static function (string $directory) use (&$checked): bool {
            $checked[] = $directory;

            return false;
        };

        $lines = $this->lines($this->check(writable: $writable));

        self::assertSame(['/srv/logs', '/srv/data'], $checked);
        self::assertContains('✗ Logordner beschreibbar: /srv/logs fehlt oder ist schreibgeschützt', $lines);
        self::assertContains('✗ Datenbankordner beschreibbar: /srv/data fehlt oder ist schreibgeschützt', $lines);
    }

    public function testPendingMigrationsFail(): void
    {
        $lines = $this->lines($this->check(pending: static fn (): array => ['0001_initial_schema', '0002_x']));

        self::assertContains('✗ Datenbank aktuell: ausstehend: 0001_initial_schema, 0002_x (bin/migrate)', $lines);
    }

    public function testDatabaseErrorFails(): void
    {
        $pending = static fn (): array => throw new RuntimeException('Der Ordner für die Datenbank fehlt.');

        $lines = $this->lines($this->check(pending: $pending));

        self::assertContains('✗ Datenbank aktuell: Der Ordner für die Datenbank fehlt.', $lines);
    }

    public function testUnreachableDwdFails(): void
    {
        $probe = new class implements HttpProbe {
            public ?string $url = null;
            public ?int $timeout = null;

            public function check(string $url, int $timeoutSeconds): string
            {
                [$this->url, $this->timeout] = [$url, $timeoutSeconds];

                return 'Zeitüberschreitung';
            }
        };

        $results = $this->check(probe: $probe)->run($this->config);

        self::assertFalse(EnvironmentCheck::allPassed($results));
        self::assertContains('✗ Verbindung zu opendata.dwd.de: Zeitüberschreitung', array_map(
            static fn (CheckResult $result): string => $result->line(),
            $results
        ));
        self::assertSame([EnvironmentCheck::DWD_URL, 20], [$probe->url, $probe->timeout]);
    }

    public function testCurlProbeReportsUnreachableHostWithoutNetwork(): void
    {
        $error = (new CurlHttpProbe())->check('http://127.0.0.1:1/', 2);

        self::assertNotNull($error);
        self::assertNotSame('', $error);
    }

    public function testResultLineWithoutDetail(): void
    {
        self::assertSame('✓ Etwas', CheckResult::ok('Etwas')->line());
        self::assertSame('✗ Etwas: kaputt', CheckResult::failed('Etwas', 'kaputt')->line());
        self::assertSame(CheckResult::SKIPPED, CheckResult::skipped('Etwas', 'später')->status);
    }

    /**
     * @return list<string>
     */
    private function lines(EnvironmentCheck $check): array
    {
        return array_map(static fn (CheckResult $result): string => $result->line(), $check->run($this->config));
    }

    /**
     * @param (\Closure(string): bool)|null $extensions
     * @param (\Closure(string): bool)|null $writable
     * @param (\Closure(): list<string>)|null $pending
     */
    private function check(
        string $phpVersion = '8.2.0',
        ?string $sqliteVersion = '3.45.1',
        ?\Closure $extensions = null,
        ?\Closure $writable = null,
        ?\Closure $pending = null,
        ?HttpProbe $probe = null,
    ): EnvironmentCheck {
        return new EnvironmentCheck(
            $phpVersion,
            $sqliteVersion,
            $extensions ?? static fn (string $name): bool => true,
            $writable ?? static fn (string $directory): bool => true,
            $pending ?? static fn (): array => [],
            $probe ?? new class implements HttpProbe {
                public function check(string $url, int $timeoutSeconds): ?string
                {
                    return null;
                }
            },
        );
    }
}
