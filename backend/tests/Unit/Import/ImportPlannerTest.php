<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Import;

use Gradmesser\Calendar\ReadingDate;
use Gradmesser\Import\ImportedReading;
use Gradmesser\Import\ImportPlanner;
use Gradmesser\Repository\StoredReading;
use PHPUnit\Framework\TestCase;

final class ImportPlannerTest extends TestCase
{
    public function testEverythingIsNewInEmptyDatabase(): void
    {
        $plan = (new ImportPlanner())->plan([self::reading('2001-01-05', 10, 5, 15)], [], []);

        self::assertCount(1, $plan->inserts);
        self::assertSame([], $plan->updates);
        self::assertSame(0, $plan->unchanged);
        self::assertTrue($plan->hasChanges());
    }

    public function testTimesAreAddedToMatchingReadings(): void
    {
        $plan = (new ImportPlanner())->plan(
            [self::reading('2001-01-05', 10, 5, 15), self::reading('2001-01-10', 11, 6, 16)],
            ['2001-01-10' => '17:00', '2001-01-15' => '18:00'],
            []
        );

        self::assertNull($plan->readings[0]->readingTime);
        self::assertSame('17:00', $plan->readings[1]->readingTime);
        self::assertSame('17:00', $plan->inserts[1]->readingTime);
        self::assertSame(['2001-01-15'], $plan->timesWithoutReading);
        self::assertSame(1, $plan->withTimeCount());
    }

    public function testIdenticalStoredReadingIsUnchanged(): void
    {
        $existing = ['2001-01-05' => self::stored('2001-01-05', 'import', 1, 10, 5, 15, '17:00')];

        $plan = (new ImportPlanner())->plan(
            [self::reading('2001-01-05', 10, 5, 15)],
            ['2001-01-05' => '17:00'],
            $existing
        );

        self::assertSame(1, $plan->unchanged);
        self::assertFalse($plan->hasChanges());
    }

    public function testChangedValueOfUntouchedImportIsUpdated(): void
    {
        $existing = ['2001-01-05' => self::stored('2001-01-05', 'import', 1, 10, 5, 15, null)];

        $plan = (new ImportPlanner())->plan([self::reading('2001-01-05', 10, 5, 16)], [], $existing);

        self::assertCount(1, $plan->updates);
        self::assertSame([], $plan->deviations);
        self::assertTrue($plan->hasChanges());
    }

    public function testNewTimeForUntouchedImportIsUpdate(): void
    {
        $existing = ['2001-01-05' => self::stored('2001-01-05', 'import', 1, 10, 5, 15, null)];

        $times = ['2001-01-05' => '17:00'];

        $plan = (new ImportPlanner())->plan([self::reading('2001-01-05', 10, 5, 15)], $times, $existing);

        self::assertCount(1, $plan->updates);
    }

    public function testReadingFromAppIsNeverOverwritten(): void
    {
        $stored = self::stored('2001-01-05', 'app', 1, 12, 5, 15, '17:05');

        $plan = (new ImportPlanner())->plan([self::reading('2001-01-05', 10, 5, 15)], [], ['2001-01-05' => $stored]);

        self::assertSame([], $plan->updates);
        self::assertCount(1, $plan->deviations);
        self::assertSame($stored, $plan->deviations[0][1]);
        self::assertFalse($plan->hasChanges());
    }

    public function testImportChangedInAppIsNeverOverwritten(): void
    {
        $stored = self::stored('2001-01-05', 'import', 2, 12, 5, 15, null);

        $plan = (new ImportPlanner())->plan([self::reading('2001-01-05', 10, 5, 15)], [], ['2001-01-05' => $stored]);

        self::assertCount(1, $plan->deviations);
    }

    public function testZeroAndNullAreDifferent(): void
    {
        $existing = ['2001-01-05' => self::stored('2001-01-05', 'import', 1, null, 5, 15, null)];

        $plan = (new ImportPlanner())->plan([self::reading('2001-01-05', 0, 5, 15)], [], $existing);

        self::assertCount(1, $plan->updates);
    }

    public function testGapsAreListedBetweenFirstAndLastReading(): void
    {
        $plan = (new ImportPlanner())->plan(
            [self::reading('2001-12-25', 1, null, null), self::reading('2002-01-10', 2, null, null)],
            [],
            []
        );

        self::assertSame(
            ['2001-12-31', '2002-01-05'],
            array_map(static fn (ReadingDate $date): string => $date->toDateString(), $plan->gaps)
        );
    }

    public function testEmptyFileHasNoGaps(): void
    {
        $plan = (new ImportPlanner())->plan([], [], []);

        self::assertSame([], $plan->gaps);
        self::assertSame([], $plan->readings);
    }

    public function testStatisticsCountValuesPerMeasure(): void
    {
        $plan = (new ImportPlanner())->plan([
            self::reading('2001-01-05', 10, 5, 15),
            self::reading('2001-01-10', 0, null, 16),
            self::reading('2001-01-15', null, null, -3),
        ], [], []);

        self::assertSame(['current' => 2, 'min' => 1, 'max' => 3], $plan->valueCounts());
        self::assertSame(6, $plan->totalValues());
        self::assertSame(1, $plan->completeCount());
        self::assertSame(2, $plan->incompleteCount());
        self::assertSame(0, $plan->withTimeCount());
    }

    private static function reading(string $date, ?int $current, ?int $min, ?int $max): ImportedReading
    {
        return new ImportedReading(ReadingDate::fromDate($date), $current, $min, $max);
    }

    private static function stored(
        string $date,
        string $source,
        int $version,
        ?int $current,
        ?int $min,
        ?int $max,
        ?string $time,
    ): StoredReading {
        return new StoredReading(1, $date, $source, $version, $current, $min, $max, $time);
    }
}
