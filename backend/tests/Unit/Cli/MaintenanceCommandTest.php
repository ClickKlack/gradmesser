<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Cli;

use Gradmesser\Build\BuildInfo;
use Gradmesser\Cli\MaintenanceCommand;
use Gradmesser\Deploy\UpdateLock;
use Gradmesser\Maintenance\LogTail;
use Gradmesser\Maintenance\MaintenanceReader;
use Gradmesser\Repository\MaintenanceReadRepository;
use Gradmesser\Tests\Support\TestDatabase;
use PHPUnit\Framework\TestCase;

final class MaintenanceCommandTest extends TestCase
{
    private string $output = '';
    private bool $opened = false;

    private function command(): MaintenanceCommand
    {
        return new MaintenanceCommand(
            function (): MaintenanceReader {
                $this->opened = true;
                $pdo = TestDatabase::create();
                $pdo->exec("INSERT INTO settings (key, value, updated_at) VALUES ('target_time', '17:00', 'ü')");

                return new MaintenanceReader(
                    new MaintenanceReadRepository($pdo),
                    new LogTail('/fehlt/gradmesser.log'),
                    BuildInfo::fromArray(['version' => '0.10.0', 'build_date' => '2026-12-28', 'commit' => 'abc1234']),
                    UpdateLock::inProject('/fehlt'),
                    static fn (): array => [],
                );
            },
            function (string $text): void {
                $this->output .= $text;
            },
        );
    }

    public function testAnswersWithCompactJson(): void
    {
        self::assertSame(0, $this->command()->run(['read', 'settings']));

        self::assertSame(
            '{"resource":"settings","data":[{"key":"target_time","value":"17:00","updated_at":"ü"}]}' . "\n",
            $this->output,
        );
    }

    public function testUnknownActionShowsUsage(): void
    {
        self::assertSame(2, $this->command()->run(['write', 'readings']));

        self::assertSame(MaintenanceCommand::USAGE . "\n", $this->output);
        self::assertFalse($this->opened);
    }

    public function testInvalidRequestNeverOpensTheDatabase(): void
    {
        self::assertSame(2, $this->command()->run(['read', 'users']));

        self::assertStringStartsWith('Bereich fehlt oder ist unbekannt.', $this->output);
        self::assertStringEndsWith(MaintenanceCommand::USAGE . "\n", $this->output);
        self::assertFalse($this->opened);
    }
}
