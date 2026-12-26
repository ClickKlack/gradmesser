<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Import;

use Gradmesser\Calendar\ReadingDate;
use Gradmesser\Import\ImportedReading;
use Gradmesser\Import\ImportPlanner;
use Gradmesser\Import\PreviewFormatter;
use Gradmesser\Repository\StoredReading;
use PHPUnit\Framework\TestCase;

final class PreviewFormatterTest extends TestCase
{
    public function testFormatsCompletePreview(): void
    {
        $readings = [
            new ImportedReading(ReadingDate::fromDate('2001-12-20'), 46, -14, 83),
            new ImportedReading(ReadingDate::fromDate('2002-01-05'), -37, null, 0),
        ];
        $existing = ['2002-01-05' => new StoredReading(7, '2002-01-05', 'app', 1, -40, -50, 10, null)];

        $text = PreviewFormatter::format(
            (new ImportPlanner())->plan($readings, ['2001-12-20' => '17:00', '2003-01-05' => '18:00'], $existing)
        );

        self::assertSame(
            "Ablesungen in der Datei: 2 (vollständig 1, unvollständig 1, mit Uhrzeit 1)\n"
            . "Werte: 5 (Stichtag 2, NT 1, HT 2)\n"
            . "Zeitraum: 20.12.2001 bis 05.01.2002\n"
            . "Lücken: 2 Stichtage ohne Ablesung\n"
            . "  2001 (2): 25.12., 31.12.\n"
            . "\n"
            . "Neu: 1\n"
            . "Aktualisiert: 0\n"
            . "Unverändert: 0\n"
            . "Abweichungen, die bleiben (in der App erfasst oder geändert): 1\n"
            . "  05.01.2002: Datei −3,7 / – / 0,0, gespeichert −4,0 / −5,0 / 1,0\n"
            . "Uhrzeiten ohne Ablesung: 2003-01-05\n",
            $text
        );
    }

    public function testEmptyFileHasNoPeriodLine(): void
    {
        $text = PreviewFormatter::format((new ImportPlanner())->plan([], [], []));

        self::assertStringStartsWith(
            "Ablesungen in der Datei: 0 (vollständig 0, unvollständig 0, mit Uhrzeit 0)\n",
            $text
        );
        self::assertStringNotContainsString('Zeitraum', $text);
        self::assertStringNotContainsString('Uhrzeiten ohne Ablesung', $text);
    }
}
