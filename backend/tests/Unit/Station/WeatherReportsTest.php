<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Station;

use Gradmesser\Station\StationException;
use Gradmesser\Station\WeatherReports;
use PHPUnit\Framework\TestCase;

final class WeatherReportsTest extends TestCase
{
    /** Aufbau wie beim DWD, gekürzt auf wenige Spalten, Werte erfunden. */
    private const HEADER = "surface observations;Parameter description;cloud_cover_total;"
        . "dry_bulb_temperature_at_2_meter_above_ground;present_weather;pressure_reduced_to_mean_sea_level\r\n"
        . "P0042;Unit;%;Grad C;CODE_TABLE;hPa\r\n"
        . "Datum;Uhrzeit (UTC);Wolkenbedeckung;Temperatur (2m);aktuelles Wetter;Luftdruck (auf Meereshoehe)\r\n";

    public function testReadsTheCodeOfEachHourInUtc(): void
    {
        $csv = self::HEADER
            . "28.12.26;19:00;88;6,9;4;1013,6\r\n"
            . "28.12.26;18:00;63;6,9;---;1013,1\r\n"
            . "31.12.26;23:00;0;-1,0;1;1013,1\r\n";

        self::assertSame([
            ['observed_at_utc' => '2026-12-28T19:00:00Z', 'present_weather' => 4],
            ['observed_at_utc' => '2026-12-28T18:00:00Z', 'present_weather' => null],
            ['observed_at_utc' => '2026-12-31T23:00:00Z', 'present_weather' => 1],
        ], WeatherReports::parse($csv));
    }

    public function testCodesOutsideTheDwdTableBecomeNull(): void
    {
        $csv = self::HEADER
            . "28.12.26;19:00;88;6,9;0;1013,6\r\n"
            . "28.12.26;18:00;88;6,9;31;1013,6\r\n"
            . "28.12.26;17:00;88;6,9;32;1013,6\r\n"
            . "28.12.26;16:00;88;6,9;4,5;1013,6\r\n";

        self::assertSame(
            [null, 31, null, null],
            array_column(WeatherReports::parse($csv), 'present_weather'),
        );
    }

    public function testSkipsUnreadableLines(): void
    {
        $csv = self::HEADER
            . "28.12.26;19:00;88\r\n"
            . "Datum;19:00;88;6,9;4;1013,6\r\n"
            . "\r\n"
            . "28.12.26;17:00;88;6,9;2;1013,6\n";

        self::assertSame(
            [['observed_at_utc' => '2026-12-28T17:00:00Z', 'present_weather' => 2]],
            WeatherReports::parse($csv),
        );
    }

    public function testOnlyTheHeaderGivesNoReports(): void
    {
        self::assertSame([], WeatherReports::parse(self::HEADER));
    }

    public function testFailsWithoutTheColumn(): void
    {
        $this->expectException(StationException::class);
        $this->expectExceptionMessage('In der Wettermeldung des DWD fehlt die Spalte present_weather.');

        WeatherReports::parse("<html>Nicht gefunden</html>");
    }

    public function testFailsForAnEmptyFile(): void
    {
        $this->expectException(StationException::class);

        WeatherReports::parse('');
    }
}
