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
        return FileDownload::respond($response, $file->fileName, ReportFile::MIME_TYPE, $file->content);
    }
}
