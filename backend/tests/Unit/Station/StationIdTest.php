<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Station;

use Gradmesser\Station\StationId;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class StationIdTest extends TestCase
{
    public function testPadsToFiveDigitsLikeTheFileNames(): void
    {
        self::assertSame('00042', StationId::fromInput(' 42 ')->value);
        self::assertSame('00001', StationId::fromInput('1')->value);
        self::assertSame('99999', StationId::fromInput('99999')->value);
        self::assertSame('00042', StationId::fromInput('00042')->value);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalid(): iterable
    {
        yield 'leer' => [''];
        yield 'null' => ['0'];
        yield 'nur Nullen' => ['00000'];
        yield 'sechs Ziffern' => ['123456'];
        yield 'negativ' => ['-42'];
        yield 'Buchstaben' => ['42a'];
        yield 'Pfad' => ['../42'];
    }

    #[DataProvider('invalid')]
    public function testRejectsAnythingElse(string $input): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('station_id_invalid');

        StationId::fromInput($input);
    }
}
