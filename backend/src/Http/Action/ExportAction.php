<?php

declare(strict_types=1);

namespace Gradmesser\Http\Action;

use DateTimeZone;
use Gradmesser\Bootstrap;
use Gradmesser\Clock\Clock;
use Gradmesser\Export\CsvExport;
use Gradmesser\Export\DataExport;
use Gradmesser\Export\ExportFilter;
use Gradmesser\Export\TableExport;
use Gradmesser\Export\TableWorkbook;
use Gradmesser\Export\WorkbookBytes;
use Gradmesser\Http\FileDownload;
use Gradmesser\Http\JsonResponder;
use Gradmesser\Http\ReportDownload;
use Gradmesser\Http\RequestData;
use Gradmesser\Report\ReportFile;
use Gradmesser\Report\ReportService;
use Gradmesser\Repository\ReadingRepository;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Exporte (SPEC 8): GET /export/csv und /export/xlsx mit ?from=&to=&fields=,
 * GET /export/json nur für den Admin, POST /export/table für die aktuelle Ansicht.
 */
final class ExportAction
{
    public function __construct(
        private readonly ReadingRepository $readings,
        private readonly CsvExport $csv,
        private readonly ReportService $reports,
        private readonly DataExport $data,
        private readonly TableWorkbook $tables,
        private readonly Clock $clock,
        private readonly JsonResponder $responder,
    ) {
    }

    public function csv(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $filter = $this->filter($request);
        if ($filter === null) {
            return $this->invalid($response);
        }
        $readings = $this->readings->findBetween($filter->firstDate(), $filter->lastDate());

        return FileDownload::respond(
            $response,
            CsvExport::fileName($filter),
            CsvExport::MIME_TYPE,
            $this->csv->build($readings, $filter),
        );
    }

    public function list(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $filter = $this->filter($request);
        if ($filter === null) {
            return $this->invalid($response);
        }

        return ReportDownload::respond($response, $this->reports->createFiltered($filter));
    }

    public function json(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $now = $this->clock->now()->setTimezone(new DateTimeZone(Bootstrap::TIMEZONE));

        return FileDownload::respond(
            $response,
            DataExport::fileName($now),
            DataExport::MIME_TYPE,
            $this->data->build($now),
        );
    }

    public function table(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $export = TableExport::parse(
            RequestData::field($request, 'title'),
            RequestData::field($request, 'file_name'),
            RequestData::field($request, 'tables'),
            RequestData::field($request, 'source'),
        );
        if ($export === null) {
            return $this->invalid($response);
        }
        $book = $this->tables->build($export, $this->clock->now());

        return FileDownload::respond($response, $export->fileName(), ReportFile::MIME_TYPE, WorkbookBytes::of($book));
    }

    private function filter(ServerRequestInterface $request): ?ExportFilter
    {
        $year = (int) $this->clock->now()->setTimezone(new DateTimeZone(Bootstrap::TIMEZONE))->format('Y');

        return ExportFilter::parse($request->getQueryParams(), $year);
    }

    private function invalid(ResponseInterface $response): ResponseInterface
    {
        return $this->responder->respond($response, ['code' => 'invalid_export'], 422);
    }
}
