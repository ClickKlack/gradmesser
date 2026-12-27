<?php

declare(strict_types=1);

namespace Gradmesser\Http\Action;

use Gradmesser\Http\ReportDownload;
use Gradmesser\Report\ReportService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * GET /report: die gewohnte Excel-Liste mit allen Werten bis heute (SPEC 8 und 9.1),
 * für den Ableser bei den Zahlentabellen.
 */
final class ReportAction
{
    public function __construct(private readonly ReportService $reports)
    {
    }

    public function __invoke(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return ReportDownload::respond($response, $this->reports->createToday());
    }
}
