<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Station;

use Gradmesser\Station\DwdArchive;
use Gradmesser\Station\TenMinuteValues;
use Gradmesser\Tests\Support\DwdArchiveBuilder;
use Gradmesser\Tests\Support\TemporaryDirectory;
use PHPUnit\Framework\TestCase;

final class TenMinuteValuesTest extends TestCase
{
    private TemporaryDirectory $directory;

    protected function setUp(): void
    {
        $this->directory = new TemporaryDirectory();
    }

    protected function tearDown(): void
    {
        $this->directory->remove();
    }

    public function testReadsTheTemperatureInTenthsAndUtc(): void
    {
        $archive = new DwdArchive(DwdArchiveBuilder::tenMinuteTemperatures($this->directory->path . '/tu.zip', [
            '202612280000;    2;  986.1;  -0.4;  -1.2;  80.9;  -3.9',
            '202612281950;    2;  986.1;   6.9;   6.2;  80.9;   3.9',
            '202612282000;    2;  986.1;  -999;  -999;  -999;  -999',
            '2026122820;    2;  986.1;   7.0;   6.2;  80.9;   3.9',
            '202612282460;    2;  986.1;   7.0;   6.2;  80.9;   3.9',
        ]));

        self::assertSame([
            ['measured_at_utc' => '2026-12-28T00:00:00Z', 'temperature_tenths' => -4],
            ['measured_at_utc' => '2026-12-28T19:50:00Z', 'temperature_tenths' => 69],
            ['measured_at_utc' => '2026-12-28T20:00:00Z', 'temperature_tenths' => null],
        ], iterator_to_array(TenMinuteValues::temperatures($archive), false));
    }

    public function testReadsTheExtremes(): void
    {
        $archive = new DwdArchive(DwdArchiveBuilder::tenMinuteExtremes($this->directory->path . '/tx.zip', [
            '202612280010;    2;   0.0;  -999;  -0.8;  -2.9',
            '202612281950;    2;   7.0;  -999;  -999;   6.2',
            'kaputt;    2;   7.0;  -999;   6.9;   6.2',
        ]));

        self::assertSame([
            ['measured_at_utc' => '2026-12-28T00:10:00Z', 'max_tenths' => 0, 'min_tenths' => -8],
            ['measured_at_utc' => '2026-12-28T19:50:00Z', 'max_tenths' => 70, 'min_tenths' => null],
        ], iterator_to_array(TenMinuteValues::extremes($archive), false));
    }
}
