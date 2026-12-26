<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Calendar;

use Gradmesser\Calendar\TargetTime;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TargetTimeTest extends TestCase
{
    public function testDefaultIsFivePm(): void
    {
        $time = TargetTime::fromString(TargetTime::DEFAULT);

        self::assertSame([17, 0], [$time->hour, $time->minute]);
        self::assertSame('17:00', $time->toString());
    }

    public function testEdgesOfTheDay(): void
    {
        self::assertSame('00:00', TargetTime::fromString('00:00')->toString());
        self::assertSame('23:59', TargetTime::fromString('23:59')->toString());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidTimes(): iterable
    {
        yield 'ohne führende Null' => ['7:30'];
        yield 'Stunde 24' => ['24:00'];
        yield 'Minute 60' => ['17:60'];
        yield 'mit Sekunden' => ['17:00:00'];
        yield 'leer' => [''];
    }

    #[DataProvider('invalidTimes')]
    public function testInvalidTimesAreRejected(string $time): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Ungültiger Richtwert: ' . $time);

        TargetTime::fromString($time);
    }
}
