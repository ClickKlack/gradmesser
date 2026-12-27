<?php

declare(strict_types=1);

namespace Gradmesser\Mail;

use Closure;
use PHPMailer\PHPMailer\Exception as PHPMailerException;
use PHPMailer\PHPMailer\PHPMailer;

/**
 * Versand über SMTP mit PHPMailer. Zu fremden Servern ist die Verbindung immer
 * verschlüsselt, damit Zugangsdaten nie im Klartext übers Netz gehen. Nur ein
 * Mailfänger auf dem eigenen Rechner darf unverschlüsselt sein.
 */
final class SmtpMailer implements Mailer
{
    /** Ein hängender Server soll den Cron oder die Kopplung nicht lange aufhalten. */
    private const TIMEOUT_SECONDS = 15;
    private const SENDER_NAME = 'Gradmesser';

    /**
     * @param Closure(): PHPMailer $createMailer im Test durch einen Ersatz ohne Netz ersetzt
     */
    public function __construct(
        private readonly MailSettings $settings,
        private readonly Closure $createMailer,
    ) {
    }

    public function send(MailMessage $message): void
    {
        $mailer = $this->prepare($message);
        try {
            $mailer->send();
        } catch (PHPMailerException $exception) {
            throw new MailException('Mailversand fehlgeschlagen: ' . $exception->getMessage(), 0, $exception);
        }
    }

    public function prepare(MailMessage $message): PHPMailer
    {
        $mailer = ($this->createMailer)();
        $mailer->isSMTP();
        $mailer->Host = $this->settings->host;
        $mailer->Port = $this->settings->port;
        $mailer->SMTPSecure = match ($this->settings->encryption) {
            'tls' => PHPMailer::ENCRYPTION_SMTPS,
            MailSettings::NO_ENCRYPTION => '',
            default => PHPMailer::ENCRYPTION_STARTTLS,
        };
        // Kein stilles Aufrüsten oder Abrüsten: Es gilt genau die eingerichtete Verschlüsselung.
        $mailer->SMTPAutoTLS = false;
        $mailer->SMTPAuth = $this->settings->needsLogin();
        $mailer->Username = $this->settings->username;
        $mailer->Password = $this->settings->password;
        $mailer->Timeout = self::TIMEOUT_SECONDS;
        $mailer->CharSet = PHPMailer::CHARSET_UTF8;
        $mailer->isHTML(false);
        try {
            $mailer->setFrom($this->settings->fromAddress, self::SENDER_NAME);
            $mailer->addAddress($message->to);
        } catch (PHPMailerException $exception) {
            throw new MailException('Ungültige Mailadresse.', 0, $exception);
        }
        $mailer->Subject = $message->subject;
        $mailer->Body = $message->body;
        foreach ($message->attachments as $attachment) {
            $mailer->addStringAttachment(
                $attachment->content,
                $attachment->fileName,
                PHPMailer::ENCODING_BASE64,
                $attachment->mimeType,
            );
        }

        return $mailer;
    }
}
