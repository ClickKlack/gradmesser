<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Format;

use Gradmesser\Calendar\ReadingDate;
use Gradmesser\Format\GermanFormat;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class GermanFormatTest extends TestCase
{
    /**
     * @return iterable<string, array{?int, string}>
     */
    public static function temperatures(): iterable
    {
        yield 'negativ' => [-37, '−3,7 °C'];
        yield 'positiv' => [163, '16,3 °C'];
        yield 'null' => [0, '0,0 °C'];
        yield 'knapp unter null' => [-1, '−0,1 °C'];
        yield 'ganze Grad' => [-400, '−40,0 °C'];
        yield 'fehlt' => [null, '–'];
    }

    #[DataProvider('temperatures')]
    public function testTemperatureUsesRealMinusAndComma(?int $tenths, string $expected): void
    {
        self::assertSame($expected, GermanFormat::temperature($tenths));
    }

    public function testTemperatureWithoutUnit(): void
    {
        self::assertSame('−3,7', GermanFormat::temperature(-37, false));
    }

    public function testNumberUsesThousandsDot(): void
    {
        self::assertSame('1.234', GermanFormat::number(1234));
        self::assertSame('0', GermanFormat::number(0));
    }

    public function testDates(): void
    {
        $date = ReadingDate::fromDate('2028-02-29');

        self::assertSame('29.02.2028', GermanFormat::date($date));
        self::assertSame('29.02.', GermanFormat::dayAndMonth($date));
    }
}
