<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Cli;

use Gradmesser\Backup\BackupCatalog;
use Gradmesser\Build\BuildInfo;
use Gradmesser\Cli\MaintenanceCommand;
use Gradmesser\Deploy\UpdateLock;
use Gradmesser\Maintenance\LogTail;
use Gradmesser\Maintenance\MaintenanceApplier;
use Gradmesser\Maintenance\MaintenancePlanner;
use Gradmesser\Maintenance\MaintenanceReader;
use Gradmesser\Repository\MaintenancePlanRepository;
use Gradmesser\Repository\MaintenanceReadRepository;
use Gradmesser\Repository\MaintenanceWriteRepository;
use Gradmesser\Repository\ReadingRepository;
use Gradmesser\Repository\SettingsRepository;
use Gradmesser\Repository\TransactionRunner;
use Gradmesser\Tests\Support\FixedClock;
use Gradmesser\Tests\Support\TemporaryDirectory;
use Gradmesser\Tests\Support\TestDatabase;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class MaintenanceCommandTest extends TestCase
{
    private string $output = '';
    private bool $opened = false;
    private PDO $pdo;
    private FixedClock $clock;
    private TemporaryDirectory $backups;

    protected function setUp(): void
    {
        $this->pdo = TestDatabase::create();
        $this->pdo->exec("INSERT INTO settings (key, value, updated_at) VALUES ('target_time', '17:00', 'ü')");
        $this->clock = FixedClock::at('2026-12-28T10:00:00Z');
        $this->backups = new TemporaryDirectory();
    }

    protected function tearDown(): void
    {
        $this->backups->remove();
    }

    private function command(): MaintenanceCommand
    {
        $planner = new MaintenancePlanner(
            new ReadingRepository($this->pdo, $this->clock),
            new SettingsRepository($this->pdo, $this->clock),
            new MaintenancePlanRepository($this->pdo),
            $this->clock,
        );
        $applier = new MaintenanceApplier(
            new MaintenancePlanRepository($this->pdo),
            new ReadingRepository($this->pdo, $this->clock),
            new MaintenanceWriteRepository($this->pdo, $this->clock),
            new SettingsRepository($this->pdo, $this->clock),
            new TransactionRunner($this->pdo),
            $this->clock,
            UpdateLock::inProject('/fehlt'),
            static fn (): string => 'sicherung.sqlite',
            static function (): void {
            },
            new NullLogger(),
        );

        return new MaintenanceCommand(
            function (): MaintenanceReader {
                $this->opened = true;

                return new MaintenanceReader(
                    new MaintenanceReadRepository($this->pdo),
                    new LogTail('/fehlt/gradmesser.log'),
                    BuildInfo::fromArray(['version' => '0.10.0', 'build_date' => '2026-12-28', 'commit' => 'abc1234']),
                    UpdateLock::inProject('/fehlt'),
                    static fn (): array => [],
                    new BackupCatalog($this->backups->path),
                );
            },
            function () use ($planner): MaintenancePlanner {
                $this->opened = true;

                return $planner;
            },
            function () use ($applier): MaintenanceApplier {
                $this->opened = true;

                return $applier;
            },
            function (): BackupCatalog {
                $this->opened = true;

                return new BackupCatalog($this->backups->path);
            },
            function (string $text): void {
                $this->output .= $text;
            },
        );
    }

    public function testBackupComesOutByteForByte(): void
    {
        $bytes = "SQLite format 3\0\xff\n";
        $this->backups->write('gradmesser-deploy-2026-12-28-185431.sqlite', $bytes);

        self::assertSame(0, $this->command()->run(['backup', 'gradmesser-deploy-2026-12-28-185431.sqlite']));

        self::assertSame($bytes, $this->output);
    }

    public function testMissingBackupIsReported(): void
    {
        self::assertSame(1, $this->command()->run(['backup', 'gradmesser-2026-12-27.sqlite']));

        self::assertSame("Keine Sicherung: gradmesser-2026-12-27.sqlite\n", $this->output);
    }

    public function testUnreadableBackupIsReported(): void
    {
        $file = $this->backups->write('gradmesser-2026-12-27.sqlite', 'x');
        chmod($file, 0);
        if (is_readable($file)) {
            self::markTestSkipped('Als root lässt sich jede Datei lesen.');
        }

        self::assertSame(1, @$this->command()->run(['backup', 'gradmesser-2026-12-27.sqlite']));

        self::assertSame("Sicherung nicht lesbar: gradmesser-2026-12-27.sqlite\n", $this->output);
    }

    private static function encode(mixed $plan): string
    {
        return base64_encode((string) json_encode($plan));
    }

    public function testAnswersWithCompactJson(): void
    {
        self::assertSame(0, $this->command()->run(['read', 'settings']));

        self::assertSame(
            '{"resource":"settings","data":[{"key":"target_time","value":"17:00","updated_at":"ü"}]}' . "\n",
            $this->output,
        );
    }

    public function testPlanApplyAndRevert(): void
    {
        $request = ['reason' => 'Später ablesen', 'changes' => [['setting' => 'target_time', 'value' => '18:00']]];

        self::assertSame(0, $this->command()->run(['plan', self::encode($request)]));
        $plan = json_decode($this->output, true);
        self::assertIsArray($plan);
        $hash = $plan['plan']['hash'] ?? '';
        self::assertIsString($hash);
        self::assertSame('17:00', $plan['plan']['changes'][0]['before'] ?? null);

        $this->output = '';
        self::assertSame(0, $this->command()->run(['apply', $hash]));
        self::assertSame(
            '{"applied":{"hash":"' . $hash . '","backup":"sicherung.sqlite","changes":1}}' . "\n",
            $this->output,
        );

        $this->output = '';
        self::assertSame(0, $this->command()->run(['revert', $hash]));
        self::assertStringContainsString('"after":"17:00"', $this->output);
    }

    public function testRuleViolationIsReportedAsText(): void
    {
        self::assertSame(1, $this->command()->run(['apply', '0000000000000000']));

        self::assertSame("Kein Plan 0000000000000000.\n", $this->output);
    }

    /**
     * @return iterable<string, array{list<string>, string}>
     */
    public static function wrongCalls(): iterable
    {
        yield 'ohne Aktion' => [[], ''];
        yield 'unbekannte Aktion' => [['write', 'readings'], ''];
        yield 'unbekannter Bereich' => [['read', 'users'], 'Bereich fehlt oder ist unbekannt.'];
        yield 'Plan fehlt' => [['plan'], 'Genau ein Argument erwartet.'];
        yield 'zwei Pläne' => [['plan', 'a', 'b'], 'Genau ein Argument erwartet.'];
        yield 'kein Base64' => [['plan', '%%%'], 'Der Plan ist kein gültiges JSON-Objekt.'];
        yield 'kein JSON' => [['plan', base64_encode('{kaputt')], 'Der Plan ist kein gültiges JSON-Objekt.'];
        yield 'JSON-Zahl' => [['plan', base64_encode('5')], 'Der Plan ist kein gültiges JSON-Objekt.'];
        yield 'Prüfsumme groß' => [['apply', 'ABCDEF0123456789'], 'Ungültige Prüfsumme'];
        yield 'Prüfsumme kurz' => [['revert', 'abc'], 'Ungültige Prüfsumme'];
        yield 'Sicherung ohne Name' => [['backup'], 'Genau ein Argument erwartet.'];
        yield 'keine Sicherung' => [['backup', '../config.php'], 'Kein Name einer Sicherung: ../config.php'];
    }

    /**
     * @param list<string> $arguments
     */
    #[DataProvider('wrongCalls')]
    public function testWrongCallShowsUsageWithoutOpeningTheDatabase(array $arguments, string $message): void
    {
        self::assertSame(2, $this->command()->run($arguments));

        self::assertSame(($message === '' ? '' : $message), substr($this->output, 0, strlen($message)));
        self::assertStringEndsWith(MaintenanceCommand::USAGE . "\n", $this->output);
        self::assertFalse($this->opened);
    }
}
