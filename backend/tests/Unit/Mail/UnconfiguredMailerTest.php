<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Mail;

use Gradmesser\Mail\MailException;
use Gradmesser\Mail\MailMessage;
use Gradmesser\Mail\UnconfiguredMailer;
use PHPUnit\Framework\TestCase;

final class UnconfiguredMailerTest extends TestCase
{
    public function testRefusesToSend(): void
    {
        $this->expectException(MailException::class);
        $this->expectExceptionMessage(MailException::NOT_CONFIGURED);

        (new UnconfiguredMailer())->send(new MailMessage('admin@example.org', 'Betreff', 'Text'));
    }
}
