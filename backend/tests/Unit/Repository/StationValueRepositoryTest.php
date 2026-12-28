<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Repository;

use Gradmesser\Repository\StationValueRepository;
use Gradmesser\Tests\Support\FixedClock;
use Gradmesser\Tests\Support\Sql;
use Gradmesser\Tests\Support\TestDatabase;
use PDO;
use PHPUnit\Framework\TestCase;

final class StationValueRepositoryTest extends TestCase
{
    private PDO $pdo;
    private FixedClock $clock;
    private StationValueRepository $values;

    protected function setUp(): void
    {
        $this->pdo = TestDatabase::create();
        $this->clock = FixedClock::at('2026-12-28T10:00:00Z');
        $this->values = new StationValueRepository($this->pdo, $this->clock);
    }

    public function testDailyValuesAreReplacedByNewerFigures(): void
    {
        self::assertSame(2, $this->values->saveDaily('00042', [
            ['value_date' => '2024-02-29', 'max_tenths' => 0, 'min_tenths' => -37],
            ['value_date' => '2024-03-01', 'max_tenths' => null, 'min_tenths' => null],
        ]));
        $this->clock->advance('+1 day');
        $this->values->saveDaily('00042', [['value_date' => '2024-02-29', 'max_tenths' => 5, 'min_tenths' => -40]]);
        $this->values->saveDaily('00043', [['value_date' => '2024-02-29', 'max_tenths' => 1, 'min_tenths' => 1]]);

        self::assertSame(
            [
                ['station_id' => '00042', 'value_date' => '2024-02-29', 'max_tenths' => 5, 'min_tenths' => -40,
                    'updated_at' => '2026-12-29T10:00:00Z'],
                ['station_id' => '00042', 'value_date' => '2024-03-01', 'max_tenths' => null, 'min_tenths' => null,
                    'updated_at' => '2026-12-28T10:00:00Z'],
                ['station_id' => '00043', 'value_date' => '2024-02-29', 'max_tenths' => 1, 'min_tenths' => 1,
                    'updated_at' => '2026-12-29T10:00:00Z'],
            ],
            Sql::query($this->pdo, 'SELECT station_id, value_date, max_tenths, min_tenths, updated_at
                FROM station_daily_values ORDER BY station_id, value_date')->fetchAll(PDO::FETCH_ASSOC),
        );
    }

    public function testHourlyValuesAreReplacedToo(): void
    {
        $this->values->saveHourly('00042', [['measured_at_utc' => '2026-12-20T16:00:00Z', 'temperature_tenths' => 0]]);
        self::assertSame(1, $this->values->saveHourly('00042', [
            ['measured_at_utc' => '2026-12-20T16:00:00Z', 'temperature_tenths' => -3],
        ]));

        self::assertSame(
            [['measured_at_utc' => '2026-12-20T16:00:00Z', 'temperature_tenths' => -3]],
            Sql::query($this->pdo, 'SELECT measured_at_utc, temperature_tenths FROM station_hourly_values')
                ->fetchAll(PDO::FETCH_ASSOC),
        );
    }

    public function testReadMomentsOnlyWithKnownTime(): void
    {
        $this->pdo->exec(
            "INSERT INTO readings (reading_date, year, month, slot, current_tenths, read_on, reading_time, source,
                created_at, updated_at) VALUES
             ('2026-12-20', 2026, 12, 4, 1, '2026-12-21', '17:05', 'app', 'x', 'x'),
             ('2026-12-15', 2026, 12, 3, 1, NULL, NULL, 'import', 'x', 'x')"
        );

        self::assertSame([['read_on' => '2026-12-21', 'reading_time' => '17:05']], $this->values->readMoments());
    }

    public function testSummaryPerStation(): void
    {
        self::assertSame(
            ['daily' => 0, 'first_daily' => null, 'last_daily' => null, 'hourly' => 0],
            $this->values->summary('00042'),
        );
        $this->values->saveDaily('00042', [
            ['value_date' => '1979-01-01', 'max_tenths' => 1, 'min_tenths' => 1],
            ['value_date' => '2026-12-27', 'max_tenths' => 1, 'min_tenths' => 1],
        ]);
        $this->values->saveHourly('00042', [['measured_at_utc' => '2026-12-20T16:00:00Z', 'temperature_tenths' => 0]]);

        self::assertSame(
            ['daily' => 2, 'first_daily' => '1979-01-01', 'last_daily' => '2026-12-27', 'hourly' => 1],
            $this->values->summary('00042'),
        );
    }
}
