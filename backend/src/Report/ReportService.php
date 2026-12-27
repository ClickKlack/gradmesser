<?php

declare(strict_types=1);

namespace Gradmesser\Report;

use Gradmesser\Calendar\ReadingDate;
use Gradmesser\Clock\Clock;
use Gradmesser\Export\ExportFilter;
use Gradmesser\Export\WorkbookBytes;
use Gradmesser\Repository\ReadingRepository;
use Gradmesser\Statistics\ReadingSeries;
use Gradmesser\Statistics\SlotReading;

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

    /**
     * Gewohnte Liste für den Datenexport (SPEC 8): nur die gewählten Jahre als
     * Spalten und nur die Blätter der gewählten Messgrößen.
     */
    public function createFiltered(ExportFilter $filter): ReportFile
    {
        $series = new ReadingSeries(array_values(array_filter(
            $this->readings->findSeries()->readings,
            static fn (SlotReading $reading): bool => $reading->year >= $filter->fromYear
                && $reading->year <= $filter->toYear,
        )));
        $book = $this->workbook->build(
            $series,
            $filter->toYear,
            $this->clock->now(),
            $this->readings->findReadOnDifferences($filter->lastDate()),
            new ReportColumns($filter->fromYear, $filter->toYear, $filter->fields),
        );

        return new ReportFile('Temperaturen_' . $filter->yearSpan() . '.xlsx', WorkbookBytes::of($book));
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

        return new ReportFile($fileName, WorkbookBytes::of($book));
    }
}
