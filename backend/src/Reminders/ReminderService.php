<?php

declare(strict_types=1);

namespace Gradmesser\Reminders;

use DateTimeImmutable;
use Gradmesser\Push\PushMessage;
use Gradmesser\Push\PushOutcome;
use Gradmesser\Push\PushResult;
use Gradmesser\Push\PushSender;
use Gradmesser\Push\PushSubscription;
use Gradmesser\Repository\PushSubscriptionRepository;
use Gradmesser\Repository\ReadingRepository;
use Gradmesser\Repository\ReminderRepository;
use Gradmesser\Settings\ReminderSetting;
use Gradmesser\Settings\TargetTimeSetting;

/**
 * Verschickt fällige Erinnerungen an alle Geräte des Ablesers (SPEC 5.7).
 * Gesendete gehen nie ein zweites Mal raus; fehlgeschlagene werden im
 * nächsten Lauf erneut versucht, solange das Fenster offen ist.
 */
final class ReminderService
{
    /** Testaufruf über die Kommandozeile: kurz gültig, damit nichts verspätet ankommt. */
    public const MANUAL_TTL = 600;

    public function __construct(
        private readonly ReminderPlanner $planner,
        private readonly TargetTimeSetting $targetTime,
        private readonly ReminderSetting $preferences,
        private readonly ReadingRepository $readings,
        private readonly PushSubscriptionRepository $subscriptions,
        private readonly ReminderRepository $reminders,
        private readonly PushSender $sender,
    ) {
    }

    /** @return list<DueReminder> */
    public function due(DateTimeImmutable $now): array
    {
        return $this->planner->due($now, $this->targetTime->get(), $this->preferences->get());
    }

    public function run(DateTimeImmutable $now): ReminderRunResult
    {
        $due = $this->due($now);
        // „Noch nichts eingetragen“: Liegt ein Wert vor, ist keine Erinnerung nötig.
        if ($due === [] || $this->readings->findByDate($due[0]->readingDate) !== null) {
            return new ReminderRunResult(0, []);
        }
        $sent = 0;
        $failures = [];
        foreach ($this->subscriptions->findForRecorders($now) as $subscription) {
            foreach ($due as $reminder) {
                $deviceId = $subscription->deviceId;
                $status = $this->reminders->status($reminder->readingDate, $reminder->kind, $deviceId);
                if ($status === ReminderRepository::SENT) {
                    continue;
                }
                $ttl = $reminder->expiresAt->getTimestamp() - $now->getTimestamp();
                $outcome = $this->deliver(
                    $subscription,
                    new PushMessage($reminder->kind, $reminder->readingDate, $ttl, $reminder->leadMinutes),
                    $now,
                );
                $status = $outcome->result === PushResult::Sent ? ReminderRepository::SENT : ReminderRepository::FAILED;
                $this->reminders->record($reminder->readingDate, $reminder->kind, $deviceId, $status, $now);
                if ($outcome->result === PushResult::Sent) {
                    $sent++;
                }
                if ($outcome->result === PushResult::Failed) {
                    $failures[] = sprintf('Gerät %d: %s', $deviceId, $outcome->reason);
                }
            }
        }

        return new ReminderRunResult($sent, $failures);
    }

    /**
     * Schickt eine Erinnerung sofort an alle Geräte, ohne Zeitfenster und ohne
     * Vermerk. Nur zum Ausprobieren über die Kommandozeile.
     *
     * @return array<int, PushOutcome> Ergebnis je Gerät
     */
    public function sendNow(string $kind, string $readingDate, DateTimeImmutable $now): array
    {
        $lead = $kind === PushMessage::BEFORE ? $this->preferences->get()->leadMinutes : null;
        $message = new PushMessage($kind, $readingDate, self::MANUAL_TTL, $lead);
        $outcomes = [];
        foreach ($this->subscriptions->findForRecorders($now) as $subscription) {
            $outcomes[$subscription->deviceId] = $this->deliver($subscription, $message, $now);
        }

        return $outcomes;
    }

    /** 404 oder 410: Die Anmeldung wird gelöscht, die App bietet das Einschalten wieder an. */
    private function deliver(PushSubscription $subscription, PushMessage $message, DateTimeImmutable $now): PushOutcome
    {
        $outcome = $this->sender->send($subscription, $message);
        if ($outcome->result === PushResult::Sent) {
            $this->subscriptions->recordSuccess($subscription->id, $now);
        }
        if ($outcome->result === PushResult::Expired) {
            $this->subscriptions->delete($subscription->id);
        }

        return $outcome;
    }
}
