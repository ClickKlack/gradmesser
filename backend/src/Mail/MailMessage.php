<?php

declare(strict_types=1);

namespace Gradmesser\Mail;

/** Eine Mail in Klartext an genau einen Empfänger. */
final readonly class MailMessage
{
    public function __construct(
        public string $to,
        public string $subject,
        public string $body,
    ) {
    }
}
