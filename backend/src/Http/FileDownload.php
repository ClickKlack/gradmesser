<?php

declare(strict_types=1);

namespace Gradmesser\Http;

use Psr\Http\Message\ResponseInterface;

/** Antwort mit einer Datei als Download, nie zwischengespeichert. */
final class FileDownload
{
    /**
     * @param string $fileName nur ASCII ohne Anführungszeichen; die Aufrufer bilden ihn selbst
     */
    public static function respond(
        ResponseInterface $response,
        string $fileName,
        string $mimeType,
        string $content,
    ): ResponseInterface {
        $response->getBody()->write($content);

        return $response
            ->withHeader('Content-Type', $mimeType)
            ->withHeader('Content-Disposition', 'attachment; filename="' . $fileName . '"')
            ->withHeader('Cache-Control', 'no-store');
    }
}
