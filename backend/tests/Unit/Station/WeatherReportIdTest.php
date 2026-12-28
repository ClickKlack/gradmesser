<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Station;

use Gradmesser\Station\WeatherReportId;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class WeatherReportIdTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function validInputs(): array
    {
        return [
            'Ziffern' => ['10488', '10488'],
            'Buchstaben und Unterstrich' => ['A191_', 'A191_'],
            'klein und mit Leerzeichen' => [' p0042 ', 'P0042'],
            'Nullen bleiben' => ['00042', '00042'],
        ];
    }

    #[DataProvider('validInputs')]
    public function testAcceptsFiveCharacters(string $input, string $expected): void
    {
        self::assertSame($expected, WeatherReportId::fromInput($input)->value);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidInputs(): array
    {
        return [
            'leer' => [''],
            'zu kurz' => ['1048'],
            'zu lang' => ['104880'],
            'Bindestrich' => ['10-88'],
            'Umlaut' => ['Ä1048'],
            'Pfad' => ['../10'],
        ];
    }

    #[DataProvider('invalidInputs')]
    public function testRejectsEverythingElse(string $input): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('weather_report_id_invalid');

        WeatherReportId::fromInput($input);
    }
}
