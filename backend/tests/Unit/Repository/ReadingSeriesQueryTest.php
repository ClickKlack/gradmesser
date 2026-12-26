<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Repository;

use Gradmesser\Repository\ReadingRepository;
use Gradmesser\Statistics\SlotReading;
use Gradmesser\Tests\Support\FixedClock;
use Gradmesser\Tests\Support\TestDatabase;
use PHPUnit\Framework\TestCase;

final class ReadingSeriesQueryTest extends TestCase
{
    public function testLoadsAllReadingsSortedWithCalendarPosition(): void
    {
        $pdo = TestDatabase::create();
        $pdo->exec("INSERT INTO readings (reading_date, year, month, slot, current_tenths, min_tenths, max_tenths,
            source, created_at, updated_at) VALUES
            ('2028-02-29', 2028, 2, 6, 0, -37, NULL, 'import', 'x', 'x'),
            ('1979-01-05', 1979, 1, 1, NULL, -120, 15, 'app', 'x', 'x')");

        $series = (new ReadingRepository($pdo, FixedClock::at('2028-03-01T00:00:00Z')))->findSeries();

        self::assertSame(
            [
                ['1979-01-05', 1979, 1, 1, null, -120, 15],
                ['2028-02-29', 2028, 2, 6, 0, -37, null],
            ],
            array_map(static fn (SlotReading $r): array => [
                $r->readingDate, $r->year, $r->month, $r->slot,
                $r->values->currentTenths, $r->values->minTenths, $r->values->maxTenths,
            ], $series->readings),
        );
    }

    public function testEmptyDatabaseGivesEmptySeries(): void
    {
        $repository = new ReadingRepository(TestDatabase::create(), FixedClock::at('2028-03-01T00:00:00Z'));

        self::assertSame([], $repository->findSeries()->readings);
    }
}
