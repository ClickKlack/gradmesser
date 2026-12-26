<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Import;

use Gradmesser\Calendar\ReadingDate;
use Gradmesser\Import\ImportedReading;
use Gradmesser\Import\Tenths;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TenthsTest extends TestCase
{
    /**
     * @return iterable<string, array{int|float, int}>
     */
    public static function conversions(): iterable
    {
        yield 'ganze Zahl' => [6, 60];
        yield 'Zehntel' => [-3.7, -37];
        yield 'Zehntel positiv' => [2.3, 23];
        yield 'ungenau gespeichert' => [2.29999999, 23];
        yield 'halbes Zehntel aufwärts' => [0.05, 1];
        yield 'halbes Zehntel negativ' => [-0.05, -1];
        yield 'Null' => [0, 0];
        yield 'negative Null' => [-0.0, 0];
        yield 'fast Null negativ' => [-0.04, 0];
    }

    #[DataProvider('conversions')]
    public function testConvertsWithRounding(int|float $degrees, int $expected): void
    {
        self::assertSame($expected, Tenths::fromDegrees($degrees));
    }

    public function testRangeLimits(): void
    {
        self::assertTrue(Tenths::isInRange(-400));
        self::assertTrue(Tenths::isInRange(600));
        self::assertFalse(Tenths::isInRange(-401));
        self::assertFalse(Tenths::isInRange(601));
    }

    public function testImportedReadingCountsValuesAndKeepsZero(): void
    {
        $reading = new ImportedReading(ReadingDate::fromDate('2001-01-05'), 0, null, -1);

        self::assertSame(2, $reading->valueCount());
        self::assertSame('17:00', $reading->withReadingTime('17:00')->readingTime);
        self::assertNull($reading->readingTime);
    }
}
