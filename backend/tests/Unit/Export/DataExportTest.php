<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Export;

use DateTimeImmutable;
use Gradmesser\Build\BuildInfo;
use Gradmesser\Export\DataExport;
use Gradmesser\Repository\ExportRepository;
use Gradmesser\Tests\Support\TestDatabase;
use PDO;
use PHPUnit\Framework\TestCase;

final class DataExportTest extends TestCase
{
    private static function export(PDO $pdo): DataExport
    {
        return new DataExport(
            new ExportRepository($pdo),
            BuildInfo::fromArray(['version' => '0.8.0', 'build_date' => '2026-12-27', 'commit' => 'abc1234']),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function decode(string $json): array
    {
        $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        return $data;
    }

    public function testContainsReadingsHistoryAndSettings(): void
    {
        $pdo = TestDatabase::create();
        $pdo->exec("INSERT INTO readings (reading_date, year, month, slot, reading_time, read_on, current_tenths,
            min_tenths, max_tenths, note, source, version, created_at, updated_at) VALUES
            ('2026-12-31', 2026, 12, 6, '17:05', '2027-01-01', 0, -30, NULL, 'Schnee', 'app', 2, 'a', 'b'),
            ('1979-01-05', 1979, 1, 1, NULL, NULL, 12, NULL, NULL, NULL, 'import', 1, 'c', 'd')");
        $pdo->exec("INSERT INTO reading_history (reading_id, reading_date, old_values, new_values, changed_at, actor,
            reason) VALUES (1, '2026-12-31', NULL, '{\"current_tenths\":0}', 'e', 'maintenance', 'Tippfehler')");
        $pdo->exec("INSERT INTO settings (key, value, updated_at) VALUES ('target_time', '17:00', 'f')");

        $data = self::decode(self::export($pdo)->build(new DateTimeImmutable('2026-12-27T10:00:00+01:00')));

        self::assertSame('gradmesser-export', $data['format']);
        self::assertSame(1, $data['format_version']);
        self::assertSame('0.8.0', $data['app_version']);
        self::assertSame('2026-12-27T10:00:00+01:00', $data['exported_at']);
        self::assertSame([
            [
                'reading_date' => '1979-01-05', 'year' => 1979, 'month' => 1, 'slot' => 1, 'reading_time' => null,
                'read_on' => null, 'current_tenths' => 12, 'min_tenths' => null, 'max_tenths' => null,
                'note' => null, 'source' => 'import', 'version' => 1, 'created_at' => 'c', 'updated_at' => 'd',
            ],
            [
                'reading_date' => '2026-12-31', 'year' => 2026, 'month' => 12, 'slot' => 6, 'reading_time' => '17:05',
                'read_on' => '2027-01-01', 'current_tenths' => 0, 'min_tenths' => -30, 'max_tenths' => null,
                'note' => 'Schnee', 'source' => 'app', 'version' => 2, 'created_at' => 'a', 'updated_at' => 'b',
            ],
        ], $data['readings']);
        self::assertSame([[
            'reading_date' => '2026-12-31', 'old_values' => null, 'new_values' => ['current_tenths' => 0],
            'changed_at' => 'e', 'actor' => 'maintenance', 'user_id' => null, 'device_id' => null,
            'reason' => 'Tippfehler',
        ]], $data['reading_history']);
        self::assertSame(['target_time' => '17:00'], $data['settings']);
    }

    public function testEmptyDatabaseAndNoAccessData(): void
    {
        $json = self::export(TestDatabase::create())->build(new DateTimeImmutable('2026-12-27T10:00:00Z'));
        $data = self::decode($json);

        self::assertSame([], $data['readings']);
        self::assertSame([], $data['reading_history']);
        self::assertSame([], $data['settings']);
        self::assertSame(
            ['format', 'format_version', 'app_version', 'exported_at', 'readings', 'reading_history', 'settings'],
            array_keys($data),
        );
        self::assertStringEndsWith("\n", $json);
        self::assertSame('Gradmesser_2026-12-27.json', DataExport::fileName(new DateTimeImmutable('2026-12-27')));
    }
}
