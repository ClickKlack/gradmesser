<?php

declare(strict_types=1);

namespace Gradmesser\Mail;

use DateTimeImmutable;
use DateTimeZone;
use Gradmesser\Auth\Device;
use Gradmesser\Auth\User;
use Gradmesser\Bootstrap;
use Gradmesser\Build\BuildInfo;
use Gradmesser\Config\Config;
use Gradmesser\Translator;
use Psr\Log\LoggerInterface;

/**
 * Kurze Mails an den Admin. Ein Fehler beim Versand blockiert nie die
 * eigentliche Handlung, er steht nur im Log.
 */
final class AdminNotifier
{
    public function __construct(
        private readonly Mailer $mailer,
        private readonly Config $config,
        private readonly Translator $translator,
        private readonly BuildInfo $buildInfo,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Testmail an den Admin. Fehler gehen an den Aufrufer, damit die Verwaltung sie zeigt.
     *
     * @throws MailException
     */
    public function sendTest(): void
    {
        $this->mailer->send(new MailMessage(
            $this->adminAddress(),
            $this->translator->text('mail_test_subject'),
            $this->translator->format('mail_test_body', ['version' => $this->buildInfo->version]),
        ));
    }

    /** Bei jeder neuen Kopplung (SPEC 11). */
    public function devicePaired(User $user, Device $device, DateTimeImmutable $at): void
    {
        if ($this->config->mailSettings() === null) {
            $this->logger->info('Keine Mail zur Kopplung: Mailversand nicht eingerichtet');

            return;
        }
        $local = $at->setTimezone(new DateTimeZone(Bootstrap::TIMEZONE));
        try {
            $this->mailer->send(new MailMessage(
                $this->adminAddress(),
                $this->translator->text('mail_pairing_subject'),
                $this->translator->format('mail_pairing_body', [
                    'name' => $user->displayName,
                    'label' => $device->label,
                    'date' => $local->format('d.m.Y'),
                    'time' => $local->format('H:i'),
                ]),
            ));
        } catch (MailException $exception) {
            // Ohne Adresse im Log (CLAUDE.md, Kapitel 5).
            $this->logger->warning('Mail zur Kopplung fehlgeschlagen', [
                'device_id' => $device->id,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    /** Nach jeder Korrektur per bin/prod-write (SPEC 13.8). */
    public function maintenanceApplied(string $plan, string $reason, int $count, DateTimeImmutable $at): void
    {
        if ($this->config->mailSettings() === null) {
            $this->logger->info('Keine Mail zur Korrektur: Mailversand nicht eingerichtet');

            return;
        }
        $local = $at->setTimezone(new DateTimeZone(Bootstrap::TIMEZONE));
        try {
            $this->mailer->send(new MailMessage(
                $this->adminAddress(),
                $this->translator->text('mail_maintenance_subject'),
                $this->translator->format('mail_maintenance_body', [
                    'plan' => $plan,
                    'count' => (string) $count,
                    'reason' => $reason,
                    'date' => $local->format('d.m.Y'),
                    'time' => $local->format('H:i'),
                ]),
            ));
        } catch (MailException $exception) {
            $this->logger->warning('Mail zur Korrektur fehlgeschlagen', [
                'plan' => $plan,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    private function adminAddress(): string
    {
        $settings = $this->config->mailSettings();
        if ($settings === null) {
            throw new MailException(MailException::NOT_CONFIGURED);
        }

        return $settings->adminAddress;
    }
}
