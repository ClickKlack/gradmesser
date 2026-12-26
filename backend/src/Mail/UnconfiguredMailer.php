<?php

declare(strict_types=1);

namespace Gradmesser\Mail;

/** Steht für den Versand, solange kein SMTP-Zugang eingerichtet ist. */
final class UnconfiguredMailer implements Mailer
{
    public function send(MailMessage $message): void
    {
        throw new MailException(MailException::NOT_CONFIGURED);
    }
}
