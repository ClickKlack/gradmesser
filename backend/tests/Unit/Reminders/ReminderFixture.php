<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Reminders;

use Gradmesser\Reminders\ReminderPlanner;
use Gradmesser\Reminders\ReminderService;
use Gradmesser\Repository\PushSubscriptionRepository;
use Gradmesser\Repository\ReadingRepository;
use Gradmesser\Repository\ReminderRepository;
use Gradmesser\Repository\SettingsRepository;
use Gradmesser\Settings\ReminderSetting;
use Gradmesser\Settings\TargetTimeSetting;
use Gradmesser\Tests\Support\FakePushSender;
use Gradmesser\Tests\Support\FixedClock;
use Gradmesser\Tests\Support\TestDatabase;
use PDO;

/**
 * Datenbank mit Ableser (Geräte 1 und 2, beide angemeldet), Admin (Gerät 3,
 * angemeldet) und einem Ablesergerät ohne Anmeldung (Gerät 4).
 */
final class ReminderFixture
{
    public readonly PDO $pdo;
    public readonly FakePushSender $sender;
    public readonly ReminderService $service;
    public readonly PushSubscriptionRepository $subscriptions;
    public readonly ReminderSetting $preferences;

    public function __construct(public readonly FixedClock $clock)
    {
        $this->pdo = TestDatabase::create();
        $this->sender = new FakePushSender();
        $this->subscriptions = new PushSubscriptionRepository($this->pdo);
        $settings = new SettingsRepository($this->pdo, $clock);
        $this->preferences = new ReminderSetting($settings);
        $this->service = new ReminderService(
            new ReminderPlanner(),
            new TargetTimeSetting($settings),
            $this->preferences,
            new ReadingRepository($this->pdo, $clock),
            $this->subscriptions,
            new ReminderRepository($this->pdo),
            $this->sender,
        );
        $this->pdo->exec("INSERT INTO users (id, display_name, role, created_at, updated_at) VALUES
            (1, 'recorder', 'recorder', '2027-01-01T00:00:00Z', '2027-01-01T00:00:00Z'),
            (2, 'admin', 'admin', '2027-01-01T00:00:00Z', '2027-01-01T00:00:00Z')");
        foreach ([1 => 1, 2 => 1, 3 => 2, 4 => 1] as $device => $user) {
            $this->pdo->prepare(
                'INSERT INTO devices (id, user_id, token_hash, label, created_at, expires_at)
                 VALUES (?, ?, ?, ?, ?, ?)'
            )->execute(
                [$device, $user, 'h' . $device, 'Gerät ' . $device, '2027-01-01T00:00:00Z', '2028-01-01T00:00:00Z'],
            );
        }
        foreach ([1, 2, 3] as $device) {
            $this->subscriptions->save($device, 'https://push.example.org/' . $device, 'p', 'a', $clock->now());
        }
    }

    public function addReading(string $date): void
    {
        [$year, $month] = array_map('intval', explode('-', $date));
        $this->pdo->prepare(
            "INSERT INTO readings (reading_date, year, month, slot, current_tenths, source, created_at, updated_at)
             VALUES (?, ?, ?, 3, 12, 'app', 'x', 'x')"
        )->execute([$date, $year, $month]);
    }

    /** @return list<int> Geräte, an die gesendet wurde */
    public function sentTo(): array
    {
        return array_map(static fn (array $sent): int => $sent[0]->deviceId, $this->sender->sent);
    }
}
