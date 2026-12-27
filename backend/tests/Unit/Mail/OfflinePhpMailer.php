<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Mail;

use PHPMailer\PHPMailer\Exception as PHPMailerException;
use PHPMailer\PHPMailer\PHPMailer;

/** PHPMailer ohne Netz: send() zählt nur mit oder scheitert auf Wunsch. */
final class OfflinePhpMailer extends PHPMailer
{
    public int $sendCalls = 0;
    public ?string $failWith = null;

    public function send()
    {
        $this->sendCalls++;
        if ($this->failWith !== null) {
            throw new PHPMailerException($this->failWith);
        }

        return true;
    }
}
