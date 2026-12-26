<?php

declare(strict_types=1);

namespace Gradmesser\Mail;

use RuntimeException;

/**
 * Eine Mail ließ sich nicht verschicken. Die Meldung enthält nie Zugangsdaten.
 */
final class MailException extends RuntimeException
{
    public const NOT_CONFIGURED = 'Der Mailversand ist nicht eingerichtet.';
}
