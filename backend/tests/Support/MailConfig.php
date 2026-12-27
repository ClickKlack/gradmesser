<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Support;

/** Erfundener, vollständiger SMTP-Zugang für Tests. */
final class MailConfig
{
    public const VALUES = [
        'mail_host' => 'smtp.example.org',
        'mail_port' => 587,
        'mail_encryption' => 'starttls',
        'mail_username' => 'gradmesser@example.org',
        'mail_password' => 'ein-erfundenes-passwort',
        'mail_from' => 'gradmesser@example.org',
        'admin_email' => 'admin@example.org',
    ];
}
