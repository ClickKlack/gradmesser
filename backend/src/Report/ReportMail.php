<?php

declare(strict_types=1);

namespace Gradmesser\Report;

use Gradmesser\Build\BuildInfo;
use Gradmesser\Calendar\ReadingDate;
use Gradmesser\Format\GermanFormat;
use Gradmesser\Mail\MailAttachment;
use Gradmesser\Mail\MailMessage;
use Gradmesser\Statistics\ReadingSeries;
use Gradmesser\Translator;

/**
 * Mail zur Monatsliste (SPEC 9.2): kurz, in Klartext, mit Monatsmittel und
 * Vergleich zum Vorjahr; fehlen Stichtage, werden sie genannt.
 */
final class ReportMail
{
    public function __construct(
        private readonly Translator $translator,
        private readonly BuildInfo $buildInfo,
    ) {
    }

    /**
     * @param list<string> $missing fehlende Stichtage als JJJJ-MM-TT
     */
    public function compose(
        string $to,
        int $year,
        int $month,
        ReadingSeries $series,
        array $missing,
        ReportFile $file,
    ): MailMessage {
        $monthName = $this->translator->text('month_' . $month);
        $values = ['month' => $monthName, 'year' => (string) $year, 'previous_year' => (string) ($year - 1)];
        $mean = $series->forMonth($year, $month)->summary('current')->meanTenths;
        $previous = $series->forMonth($year - 1, $month)->summary('current')->meanTenths;

        $lines = [];
        if ($mean === null) {
            $lines[] = $this->translator->format('report_no_values', $values);
        } else {
            $lines[] = $this->translator->format(
                'report_mean',
                [...$values, 'mean' => GermanFormat::temperature((int) round($mean))],
            );
            if ($previous !== null) {
                $lines[] = $this->comparison((int) round($mean - $previous), $values);
            }
        }
        if ($missing !== []) {
            $dates = array_map(
                static fn (string $date): string => GermanFormat::dayAndMonth(ReadingDate::fromDate($date)),
                $missing,
            );
            $lines[] = $this->translator->format('report_missing', ['dates' => implode(', ', $dates)]);
        }
        $lines[] = $this->translator->text('report_attachment');
        // Fußzeile mit Version, wie Oberfläche und Schnittstelle (SPEC 6.5).
        $lines[] = $this->translator->format('report_footer', ['version' => $this->buildInfo->version]);

        return new MailMessage(
            $to,
            $this->translator->format('report_subject', $values),
            implode("\n\n", $lines),
            [new MailAttachment($file->fileName, $file->content, ReportFile::MIME_TYPE)],
        );
    }

    /**
     * @param array<string, string> $values
     */
    private function comparison(int $differenceTenths, array $values): string
    {
        if ($differenceTenths === 0) {
            return $this->translator->format('report_same', $values);
        }
        $difference = GermanFormat::temperature(abs($differenceTenths), false);

        return $this->translator->format(
            $differenceTenths > 0 ? 'report_warmer' : 'report_colder',
            [...$values, 'difference' => $difference],
        );
    }
}
