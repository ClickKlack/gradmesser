<?php

declare(strict_types=1);

namespace Gradmesser\Http\Action\Admin;

use DateTimeZone;
use Gradmesser\Bootstrap;
use Gradmesser\Clock\Clock;
use Gradmesser\Http\JsonResponder;
use Gradmesser\Http\ReportDownload;
use Gradmesser\Report\ReportService;
use Gradmesser\Report\ReportWorkbook;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * GET /admin/report/preview?month=JJJJ-MM: Excel-Liste zum Herunterladen
 * (SPEC 9.2, „Vorschau herunterladen“). Ohne Monat gilt der Vormonat, wie beim Versand.
 */
final class ReportPreviewAction
{
    public function __construct(
        private readonly ReportService $reports,
        private readonly Clock $clock,
        private readonly JsonResponder $responder,
    ) {
    }

    public function __invoke(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $month = $this->month($request->getQueryParams()['month'] ?? null);
        if ($month === null) {
            return $this->responder->respond($response, ['code' => 'report_month_invalid'], 422);
        }
        return ReportDownload::respond($response, $this->reports->create(...$month));
    }

    /**
     * @return array{int, int}|null Jahr und Monat, frühestens Januar 1979, spätestens der laufende Monat
     */
    private function month(mixed $value): ?array
    {
        $today = $this->clock->now()->setTimezone(new DateTimeZone(Bootstrap::TIMEZONE));
        if ($value === null) {
            $previous = $today->modify('first day of last month');

            return [(int) $previous->format('Y'), (int) $previous->format('n')];
        }
        if (!is_string($value) || preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $value, $match) !== 1) {
            return null;
        }
        $first = sprintf('%04d-01', ReportWorkbook::FIRST_YEAR);
        if ($value < $first || $value > $today->format('Y-m')) {
            return null;
        }

        return [(int) $match[1], (int) $match[2]];
    }
}
