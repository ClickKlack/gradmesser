<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Station;

use Gradmesser\Station\DwdArchive;
use Gradmesser\Station\StationValues;
use Gradmesser\Tests\Support\DwdArchiveBuilder;
use Gradmesser\Tests\Support\TemporaryDirectory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class StationValuesTest extends TestCase
{
    private const MEZ_THEN_UTC = ['19730101;19911101;Stundenwerte in MEZ (MD)', '19911119;;Stundenwerte in UTC'];

    private TemporaryDirectory $directory;

    protected function setUp(): void
    {
        $this->directory = new TemporaryDirectory();
    }

    protected function tearDown(): void
    {
        $this->directory->remove();
    }

    /**
     * @return iterable<string, array{string, ?int}>
     */
    public static function numbers(): iterable
    {
        yield 'null Grad' => ['0.0', 0];
        yield 'knapp unter null' => ['-0.1', -1];
        yield 'negativ' => ['-3.7', -37];
        yield 'positiv' => ['24.5', 245];
        yield 'ohne Nachkomma' => ['12', 120];
        yield 'Fehlwert' => ['-999', null];
        yield 'Fehlwert mit Nachkomma' => ['-999.0', null];
        yield 'leer' => ['', null];
        yield 'zwei Nachkommastellen' => ['1.25', null];
        yield 'Text' => ['abc', null];
    }

    #[DataProvider('numbers')]
    public function testReadsTenthsWithoutFloat(string $value, ?int $expected): void
    {
        self::assertSame($expected, StationValues::tenths($value));
    }

    public function testDailyValuesFrom1979WithMissingValues(): void
    {
        $archive = new DwdArchive(DwdArchiveBuilder::daily($this->directory->path . '/d.zip', [
            '19781231;   10;   1.0;  -1.0',
            '19790101;   10;  -3.7;  -8.0',
            '19800229;   10;-999;   0.0',
            '19790230;   10;   1.0;   1.0',
            'kaputt;   10;   1.0;   1.0',
        ]));

        self::assertSame(
            [
                ['value_date' => '1979-01-01', 'max_tenths' => -37, 'min_tenths' => -80],
                ['value_date' => '1980-02-29', 'max_tenths' => null, 'min_tenths' => 0],
            ],
            iterator_to_array(StationValues::daily($archive), false),
        );
    }

    public function testHourlyValuesInMezMoveToUtcIncludingTheDayBefore(): void
    {
        $archive = new DwdArchive(DwdArchiveBuilder::hourly($this->directory->path . '/h.zip', [
            '1979010500;    5;  -5.0',
            '1979010517;    5;  -3.7',
            '1979010601;    5;  -6.0',
            '1979010600;    5;  -999',
        ], self::MEZ_THEN_UTC));

        self::assertSame(
            [
                ['measured_at_utc' => '1979-01-05T16:00:00Z', 'temperature_tenths' => -37],
                ['measured_at_utc' => '1979-01-05T23:00:00Z', 'temperature_tenths' => null],
            ],
            iterator_to_array(StationValues::hourly($archive, ['1979-01-05' => true]), false),
        );
    }

    public function testHourlyValuesInUtcStayAndOnlyWantedDaysCount(): void
    {
        $archive = new DwdArchive(DwdArchiveBuilder::hourly($this->directory->path . '/h.zip', [
            '2026122716;    1;   3.9',
            '2026122816;    1;   4.1',
            '2026122916;    1;   4.4',
        ], self::MEZ_THEN_UTC));

        self::assertSame(
            [['measured_at_utc' => '2026-12-28T16:00:00Z', 'temperature_tenths' => 41]],
            iterator_to_array(StationValues::hourly($archive, ['2026-12-28' => true]), false),
        );
    }

    public function testHoursWithoutKnownTimeReferenceAreLeftOut(): void
    {
        $archive = new DwdArchive(DwdArchiveBuilder::hourly($this->directory->path . '/h.zip', [
            '1991111016;    5;   3.0',
            '2005010516;    1;   2.0',
            'kaputt;    1;   2.0',
        ], ['19730101;19911101;Stundenwerte in MEZ (MD)', '20010401;;Messnetz unbekannt']));

        self::assertSame(
            [],
            iterator_to_array(StationValues::hourly($archive, ['1991-11-10' => true, '2005-01-05' => true]), false),
        );
    }
}
