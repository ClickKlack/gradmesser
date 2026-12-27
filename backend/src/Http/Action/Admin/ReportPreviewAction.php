<?php

declare(strict_types=1);

namespace Gradmesser\Http\Action\Admin;

use Gradmesser\Clock\Clock;
use Gradmesser\Http\JsonResponder;
use Gradmesser\Http\ReportDownload;
use Gradmesser\Report\ReportMonth;
use Gradmesser\Report\ReportService;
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
        $month = ReportMonth::parse($request->getQueryParams()['month'] ?? null, $this->clock->now());
        if ($month === null) {
            return $this->responder->respond($response, ['code' => 'report_month_invalid'], 422);
        }

        return ReportDownload::respond($response, $this->reports->create(...$month));
    }
}
