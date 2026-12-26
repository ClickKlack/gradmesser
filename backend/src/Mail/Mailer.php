<?php

declare(strict_types=1);

namespace Gradmesser\Mail;

/** Versand als Abhängigkeit, damit Tests ohne Netz auskommen (CLAUDE.md, Kapitel 4). */
interface Mailer
{
    /**
     * @throws MailException
     */
    public function send(MailMessage $message): void;
}
