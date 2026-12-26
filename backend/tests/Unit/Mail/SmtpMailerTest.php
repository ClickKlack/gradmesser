<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Mail;

use Gradmesser\Mail\MailException;
use Gradmesser\Mail\MailMessage;
use Gradmesser\Mail\MailSettings;
use Gradmesser\Mail\SmtpMailer;
use PHPMailer\PHPMailer\PHPMailer;
use PHPUnit\Framework\TestCase;

final class SmtpMailerTest extends TestCase
{
    private OfflinePhpMailer $phpMailer;

    protected function setUp(): void
    {
        $this->phpMailer = new OfflinePhpMailer(true);
    }

    private function mailer(string $encryption = 'starttls'): SmtpMailer
    {
        $settings = new MailSettings(
            'smtp.example.org',
            587,
            $encryption,
            'user@example.org',
            ' geheim ',
            'gradmesser@example.org',
            'admin@example.org',
        );

        return new SmtpMailer($settings, fn (): PHPMailer => $this->phpMailer);
    }

    private static function message(string $to = 'admin@example.org'): MailMessage
    {
        return new MailMessage($to, 'Betreff mit Ä', "Zeile 1\nZeile 2");
    }

    public function testPreparesEncryptedSmtpPlainTextMail(): void
    {
        $prepared = $this->mailer()->prepare(self::message());

        self::assertSame('smtp', $prepared->Mailer);
        self::assertSame('smtp.example.org', $prepared->Host);
        self::assertSame(587, $prepared->Port);
        self::assertSame(PHPMailer::ENCRYPTION_STARTTLS, $prepared->SMTPSecure);
        self::assertTrue($prepared->SMTPAuth);
        self::assertSame('user@example.org', $prepared->Username);
        self::assertSame(' geheim ', $prepared->Password);
        self::assertSame(15, $prepared->Timeout);
        self::assertSame('utf-8', $prepared->CharSet);
        self::assertSame('text/plain', $prepared->ContentType);
        self::assertSame('gradmesser@example.org', $prepared->From);
        self::assertSame('Gradmesser', $prepared->FromName);
        self::assertSame([['admin@example.org', '']], $prepared->getToAddresses());
        self::assertSame('Betreff mit Ä', $prepared->Subject);
        self::assertSame("Zeile 1\nZeile 2", $prepared->Body);
    }

    public function testDirectTlsForPort465(): void
    {
        self::assertSame(PHPMailer::ENCRYPTION_SMTPS, $this->mailer('tls')->prepare(self::message())->SMTPSecure);
    }

    public function testLocalMailCatcherWithoutEncryptionAndLogin(): void
    {
        $settings = new MailSettings('127.0.0.1', 1025, 'none', '', '', 'gradmesser@example.org', 'admin@example.org');

        $prepared = (new SmtpMailer($settings, fn (): PHPMailer => $this->phpMailer))->prepare(self::message());

        self::assertSame('', $prepared->SMTPSecure);
        self::assertFalse($prepared->SMTPAutoTLS);
        self::assertFalse($prepared->SMTPAuth);
    }

    public function testSendsPreparedMail(): void
    {
        $this->mailer()->send(self::message());

        self::assertSame(1, $this->phpMailer->sendCalls);
    }

    public function testSendFailureBecomesMailException(): void
    {
        $this->phpMailer->failWith = 'SMTP Error: Could not authenticate.';

        $this->expectException(MailException::class);
        $this->expectExceptionMessage('Mailversand fehlgeschlagen: SMTP Error: Could not authenticate.');

        $this->mailer()->send(self::message());
    }

    public function testInvalidRecipientIsReported(): void
    {
        $this->expectException(MailException::class);
        $this->expectExceptionMessage('Ungültige Mailadresse.');

        $this->mailer()->send(self::message('keine-adresse'));
    }
}
