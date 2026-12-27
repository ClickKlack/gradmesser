<?php

declare(strict_types=1);

namespace Gradmesser\Mail;

/** Eine Mail in Klartext an genau einen Empfänger, auf Wunsch mit Anhängen. */
final readonly class MailMessage
{
    /**
     * @param list<MailAttachment> $attachments
     */
    public function __construct(
        public string $to,
        public string $subject,
        public string $body,
        public array $attachments = [],
    ) {
    }
}
