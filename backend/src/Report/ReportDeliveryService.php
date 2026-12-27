<?php

declare(strict_types=1);

namespace Gradmesser\Report;

use DateTimeImmutable;
use DateTimeZone;
use Gradmesser\Bootstrap;
use Gradmesser\Calendar\ReadingDate;
use Gradmesser\Config\Config;
use Gradmesser\Mail\MailException;
use Gradmesser\Mail\Mailer;
use Gradmesser\Repository\ReadingRepository;
use Gradmesser\Repository\ReportDeliveryRepository;
use Gradmesser\Settings\ReportRecipientSetting;

/**
 * Monatsversand (SPEC 9.2): ab dem 1. geht der Vormonat raus, sobald alle sechs
 * Stichtage erfasst sind, spätestens am 5. auch unvollständig. Je Monat genau
 * ein automatischer Versand; nach einem Fehler ein Versuch pro Tag, höchstens fünf.
 */
final class ReportDeliveryService
{
    public const FROM = '07:00';
    public const LATEST_DAY = 5;
    public const MAX_ATTEMPTS = 5;
    private const RECENT = 12;

    public function __construct(
        private readonly ReportService $reports,
        private readonly ReportMail $mail,
        private readonly Mailer $mailer,
        private readonly ReadingRepository $readings,
        private readonly ReportDeliveryRepository $deliveries,
        private readonly ReportRecipientSetting $recipient,
        private readonly Config $config,
    ) {
    }

    /**
     * Der Monat, der jetzt automatisch zu verschicken ist, sonst null.
     *
     * @return array{int, int}|null Jahr und Monat
     */
    public function due(DateTimeImmutable $now): ?array
    {
        $recipient = $this->recipient->get();
        $local = self::local($now);
        if ($recipient === null || $this->config->mailSettings() === null || $local->format('H:i') < self::FROM) {
            return null;
        }
        // Nur der Vormonat: War der Cron ausgefallen, wird nicht weiter zurück nachgeholt.
        $previous = $local->modify('first day of last month');
        $year = (int) $previous->format('Y');
        $month = (int) $previous->format('n');
        $delivery = $this->deliveries->find($year, $month, $recipient);
        if (
            $delivery !== null && (
                $delivery->status === ReportDelivery::SENT
                || $delivery->attempts >= self::MAX_ATTEMPTS
                || self::local($delivery->updatedAt)->format('Y-m-d') === $local->format('Y-m-d')
            )
        ) {
            return null;
        }
        if ((int) $local->format('j') < self::LATEST_DAY && $this->missing($year, $month) !== []) {
            return null;
        }

        return [$year, $month];
    }

    /**
     * @throws MailException wenn der Versand fehlschlägt; vermerkt ist er dann schon
     */
    public function run(DateTimeImmutable $now): void
    {
        $due = $this->due($now);
        if ($due !== null) {
            $this->send($due[0], $due[1], $now);
        }
    }

    /**
     * Verschickt die Liste eines Monats sofort, auch ein zweites Mal
     * („Jetzt senden“, „Erneut senden“ in der Verwaltung).
     *
     * @throws MailException auch wenn kein Empfänger oder kein Mailversand eingerichtet ist
     */
    public function send(int $year, int $month, DateTimeImmutable $now): void
    {
        $recipient = $this->recipient->get();
        if ($recipient === null) {
            throw new MailException('report_recipient_missing');
        }
        $file = $this->reports->create($year, $month);
        $message = $this->mail->compose(
            $recipient,
            $year,
            $month,
            $this->readings->findSeries(),
            $this->missing($year, $month),
            $file,
        );
        try {
            $this->mailer->send($message);
        } catch (MailException $exception) {
            // Die Meldung des Mailservers kann die Adresse enthalten; sie landet in Logs und in der App.
            $error = self::withoutAddresses($exception->getMessage());
            $this->deliveries->recordFailure($year, $month, $recipient, $error, $now);
            throw new MailException($error, 0, $exception);
        }
        $this->deliveries->recordSent($year, $month, $recipient, $now);
    }

    /**
     * @return array{recipient: ?string, deliveries: list<array<string, mixed>>}
     */
    public function status(): array
    {
        $recipient = $this->recipient->get();
        $recent = $recipient === null ? [] : $this->deliveries->recent($recipient, self::RECENT);

        return [
            'recipient' => $recipient,
            'deliveries' => array_map(static fn (ReportDelivery $d): array => $d->toArray(), $recent),
        ];
    }

    /**
     * Stichtage des Monats ohne Ablesung.
     *
     * @return list<string>
     */
    public function missing(int $year, int $month): array
    {
        $dates = [];
        for ($slot = 1; $slot <= ReadingDate::LAST_SLOT; $slot++) {
            $dates[] = ReadingDate::fromSlot($year, $month, $slot)->toDateString();
        }
        $present = $this->readings->findDatesBetween($dates[0], $dates[ReadingDate::LAST_SLOT - 1]);

        return array_values(array_diff($dates, $present));
    }

    public static function withoutAddresses(string $text): string
    {
        // Ein Satzzeichen am Ende gehört nicht zur Adresse.
        return (string) preg_replace('/[^\s<>"\'(),;:@]+@[^\s<>"\'(),;:@]*[^\s<>"\'(),;:@.]/u', '[Adresse]', $text);
    }

    private static function local(DateTimeImmutable $time): DateTimeImmutable
    {
        return $time->setTimezone(new DateTimeZone(Bootstrap::TIMEZONE));
    }
}
