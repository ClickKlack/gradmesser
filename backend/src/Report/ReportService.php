<?php

declare(strict_types=1);

namespace Gradmesser\Report;

use DateTimeZone;
use Gradmesser\Bootstrap;
use Gradmesser\Calendar\ReadingDate;
use Gradmesser\Clock\Clock;
use Gradmesser\Repository\ReadingRepository;
use Gradmesser\Statistics\ReadingSeries;
use Gradmesser\Statistics\SlotReading;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;

/**
 * Excel-Liste für einen Monat (SPEC 9.1): alle Ablesungen bis zu dessen Ende,
 * damit eine spätere Vorschau dasselbe zeigt wie der damalige Versand.
 */
final class ReportService
{
    public function __construct(
        private readonly ReadingRepository $readings,
        private readonly ReportWorkbook $workbook,
        private readonly Clock $clock,
    ) {
    }

    public static function fileName(int $year, int $month): string
    {
        return sprintf('Temperaturen_%04d-%02d.xlsx', $year, $month);
    }

    public function create(int $year, int $month): ReportFile
    {
        $end = sprintf('%04d-%02d-%02d', $year, $month, ReadingDate::lastDayOfMonth($year, $month));

        return $this->build($end, $year, self::fileName($year, $month));
    }

    /** Stand von heute zum Herunterladen für den Ableser; das Datum steht im Dateinamen. */
    public function createToday(): ReportFile
    {
        $today = $this->clock->now()->setTimezone(new DateTimeZone(Bootstrap::TIMEZONE));

        return $this->build(
            $today->format('Y-m-d'),
            (int) $today->format('Y'),
            'Temperaturen_' . $today->format('Y-m-d') . '.xlsx',
        );
    }

    private function build(string $end, int $year, string $fileName): ReportFile
    {
        $series = new ReadingSeries(array_values(array_filter(
            $this->readings->findSeries()->readings,
            static fn (SlotReading $reading): bool => $reading->readingDate <= $end,
        )));
        $book = $this->workbook->build(
            $series,
            $year,
            $this->clock->now(),
            $this->readings->findReadOnDifferences($end),
        );
        try {
            return new ReportFile($fileName, self::toBytes(new Xlsx($book)));
        } finally {
            // Die Mappe verweist auf sich selbst; ohne Trennen bliebe sie bis zum Ende im Speicher.
            $book->disconnectWorksheets();
        }
    }

    private static function toBytes(Xlsx $writer): string
    {
        $path = tempnam(sys_get_temp_dir(), 'gradmesser-report-');
        if ($path === false) {
            throw new RuntimeException('Keine temporäre Datei für die Excel-Liste.');
        }
        try {
            $writer->save($path);

            return (string) file_get_contents($path);
        } finally {
            @unlink($path);
        }
    }
}
