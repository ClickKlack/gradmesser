<?php

declare(strict_types=1);

namespace Gradmesser\Report;

/** Fertige Excel-Liste eines Monats zum Herunterladen oder Anhängen. */
final readonly class ReportFile
{
    public const MIME_TYPE = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    public function __construct(
        public string $fileName,
        public string $content,
    ) {
    }
}
