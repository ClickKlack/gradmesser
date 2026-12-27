<?php

declare(strict_types=1);

namespace Gradmesser\Mail;

/** Datei im Anhang einer Mail, etwa die Excel-Liste des Monats. */
final readonly class MailAttachment
{
    public function __construct(
        public string $fileName,
        public string $content,
        public string $mimeType,
    ) {
    }
}
