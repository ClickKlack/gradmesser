<?php

declare(strict_types=1);

namespace Gradmesser\Http;

use Gradmesser\Report\ReportFile;
use Psr\Http\Message\ResponseInterface;

/** Antwort mit einer Excel-Liste als Download, nie zwischengespeichert. */
final class ReportDownload
{
    public static function respond(ResponseInterface $response, ReportFile $file): ResponseInterface
    {
        $response->getBody()->write($file->content);

        return $response
            ->withHeader('Content-Type', ReportFile::MIME_TYPE)
            ->withHeader('Content-Disposition', 'attachment; filename="' . $file->fileName . '"')
            ->withHeader('Cache-Control', 'no-store');
    }
}
