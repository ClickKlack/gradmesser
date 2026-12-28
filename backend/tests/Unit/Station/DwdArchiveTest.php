<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Station;

use Gradmesser\Station\DwdArchive;
use Gradmesser\Station\StationException;
use Gradmesser\Tests\Support\DwdArchiveBuilder;
use Gradmesser\Tests\Support\TemporaryDirectory;
use PHPUnit\Framework\TestCase;
use ZipArchive;

final class DwdArchiveTest extends TestCase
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

    private function file(string $name): string
    {
        return $this->directory->path . '/' . $name;
    }

    public function testRowsUseTheHeaderNamesWithoutPaddingAndEndMarker(): void
    {
        $archive = new DwdArchive(DwdArchiveBuilder::daily($this->file('a.zip'), [
            '19790105;   10;  -3.7;  -8.0',
            '19790110;   10',
        ]));

        self::assertSame(
            [['STATIONS_ID' => '42', 'MESS_DATUM' => '19790105', 'QN_4' => '10', 'TXK' => '-3.7', 'TNK' => '-8.0']],
            iterator_to_array($archive->rows(), false),
        );
    }

    public function testCurrentNameComesFromTheStationTableInLatin1(): void
    {
        $archive = new DwdArchive(DwdArchiveBuilder::daily($this->file('a.zip'), []));

        self::assertSame('Musterstadt-Süd', $archive->stationName());
    }

    public function testNameIsUnknownWhenEveryPeriodHasEnded(): void
    {
        $archive = new DwdArchive(DwdArchiveBuilder::write($this->file('a.zip'), [
            'produkt_x.txt' => "A;eor\r\n",
            'Metadaten_Stationsname_Betreibername_00042.txt' => "Stations_ID;Stationsname;Von_Datum;Bis_Datum\r\n"
                . "  42;Alt;19500101;19781231\r\n",
        ]));

        self::assertNull($archive->stationName());
    }

    public function testTimeReferencesPerPeriod(): void
    {
        $archive = new DwdArchive(DwdArchiveBuilder::hourly($this->file('a.zip'), [], [
            '19730101;19911101;Stundenwerte in MEZ (MD)',
            '19911119;20010401;Stundenwerte in UTC',
            '20010401;;Messnetz unbekannt',
        ]));

        self::assertSame(
            [
                ['from' => '19730101', 'to' => '19911101', 'offset_hours' => 1],
                ['from' => '19911119', 'to' => '20010401', 'offset_hours' => 0],
                ['from' => '20010401', 'to' => '', 'offset_hours' => null],
            ],
            $archive->timeReferences('TT_TU'),
        );
        self::assertSame([], $archive->timeReferences('TXK'));
    }

    public function testBrokenFileIsReported(): void
    {
        file_put_contents($this->file('kaputt.zip'), 'PHP Warning');

        $this->expectException(StationException::class);
        $this->expectExceptionMessage('Das Archiv des DWD ließ sich nicht öffnen.');

        new DwdArchive($this->file('kaputt.zip'));
    }

    public function testMissingProductIsReported(): void
    {
        $archive = new DwdArchive(DwdArchiveBuilder::write($this->file('a.zip'), ['liesmich.txt' => 'x']));

        $this->expectExceptionMessage('Im Archiv des DWD fehlt produkt_….txt.');

        iterator_to_array($archive->rows());
    }

    public function testUnreadableEntryIsReported(): void
    {
        $file = DwdArchiveBuilder::write($this->file('a.zip'), ['produkt_klima_tag_1.txt' => "MESS_DATUM;eor\n"]);
        $zip = new ZipArchive();
        $zip->open($file);
        $zip->setEncryptionName('produkt_klima_tag_1.txt', ZipArchive::EM_AES_256, 'erfunden');
        $zip->close();

        $this->expectExceptionMessage('produkt_klima_tag_1.txt ließ sich im Archiv nicht lesen.');

        iterator_to_array((new DwdArchive($file))->rows());
    }
}
