<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Report;

use Gradmesser\Build\BuildInfo;
use Gradmesser\Calendar\ReadingDate;
use Gradmesser\Capture\ReadingValues;
use Gradmesser\Report\ReportFile;
use Gradmesser\Report\ReportMail;
use Gradmesser\Statistics\ReadingSeries;
use Gradmesser\Statistics\SlotReading;
use Gradmesser\Translator;
use PHPUnit\Framework\TestCase;

final class ReportMailTest extends TestCase
{
    private static function reportMail(Translator $translator): ReportMail
    {
        $build = BuildInfo::fromArray(['version' => '1.9.0', 'build_date' => '2027-03-14', 'commit' => 'abc1234']);

        return new ReportMail($translator, $build);
    }

    /**
     * @param array<string, ?int> $current Stichtag => Stichtagswert
     */
    private static function series(array $current): ReadingSeries
    {
        $readings = [];
        foreach ($current as $date => $tenths) {
            $day = ReadingDate::fromDate($date);
            $values = new ReadingValues($tenths, -50, 50);
            $readings[] = new SlotReading($date, $day->year, $day->month, $day->slot, $values);
        }

        return new ReadingSeries($readings);
    }

    /**
     * @param list<string> $missing
     */
    private static function body(ReadingSeries $series, array $missing = []): string
    {
        $translator = Translator::fromFile(dirname(__DIR__, 3) . '/resources/lang/de.php');

        return self::reportMail($translator)
            ->compose('recorder@example.org', 2026, 12, $series, $missing, new ReportFile('liste.xlsx', 'PK'))
            ->body;
    }

    public function testMeanAndWarmerThanPreviousYear(): void
    {
        $body = self::body(self::series([
            '2025-12-05' => -10, '2025-12-10' => 10,
            '2026-12-05' => 20, '2026-12-10' => 25,
        ]));

        self::assertSame(
            "Im Dezember 2026 lag der Stichtagswert im Mittel bei 2,3 °C.\n\n"
            . "Das ist 2,3 Grad wärmer als im Dezember 2025.\n\n"
            . "Die Liste mit allen Werten hängt an.\n\n"
            . "-- \nGradmesser 1.9.0",
            $body,
        );
    }

    public function testColderSameAndNegativeMean(): void
    {
        self::assertStringContainsString(
            "bei \u{2212}1,5 °C.\n\nDas ist 4,0 Grad kälter als im Dezember 2025.",
            self::body(self::series(['2025-12-05' => 25, '2026-12-05' => -15])),
        );
        self::assertStringContainsString(
            'Das ist genauso warm wie im Dezember 2025.',
            self::body(self::series(['2025-12-05' => 0, '2026-12-05' => 0])),
        );
    }

    public function testWithoutPreviousYearOrValues(): void
    {
        $onlyThisYear = self::body(self::series(['2026-12-05' => 0]));
        self::assertStringContainsString('im Mittel bei 0,0 °C.', $onlyThisYear);
        self::assertStringNotContainsString('Dezember 2025', $onlyThisYear);

        self::assertStringStartsWith(
            'Für Dezember 2026 sind keine Stichtagswerte erfasst.',
            self::body(self::series(['2025-12-05' => 10, '2026-12-05' => null]), ['2026-12-10']),
        );
    }

    public function testNamesMissingDatesAndAttachesList(): void
    {
        $translator = Translator::fromFile(dirname(__DIR__, 3) . '/resources/lang/de.php');
        $mail = self::reportMail($translator)->compose(
            'recorder@example.org',
            2028,
            2,
            self::series(['2028-02-05' => 10]),
            ['2028-02-25', '2028-02-29'],
            new ReportFile('Temperaturen_2028-02.xlsx', 'PK-Inhalt'),
        );

        self::assertSame('recorder@example.org', $mail->to);
        self::assertSame('Temperaturen Februar 2028', $mail->subject);
        self::assertStringContainsString('Noch nicht erfasst: 25.02., 29.02.', $mail->body);
        self::assertSame('Temperaturen_2028-02.xlsx', $mail->attachments[0]->fileName);
        self::assertSame('PK-Inhalt', $mail->attachments[0]->content);
        self::assertSame(ReportFile::MIME_TYPE, $mail->attachments[0]->mimeType);
    }
}
