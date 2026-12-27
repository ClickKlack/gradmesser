<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Support;

use Gradmesser\Mail\MailException;
use Gradmesser\Mail\Mailer;
use Gradmesser\Mail\MailMessage;

/** Merkt sich Mails statt sie zu verschicken; auf Wunsch schlägt der Versand fehl. */
final class FakeMailer implements Mailer
{
    /** @var list<MailMessage> */
    public array $sent = [];
    public ?string $failWith = null;

    public function send(MailMessage $message): void
    {
        if ($this->failWith !== null) {
            throw new MailException($this->failWith);
        }
        $this->sent[] = $message;
    }
}
