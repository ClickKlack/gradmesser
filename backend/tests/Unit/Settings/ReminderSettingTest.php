<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Settings;

use Gradmesser\Repository\SettingsRepository;
use Gradmesser\Settings\ReminderPreferences;
use Gradmesser\Settings\ReminderSetting;
use Gradmesser\Tests\Support\FixedClock;
use Gradmesser\Tests\Support\TestDatabase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReminderSettingTest extends TestCase
{
    private const VALID = [
        'before_enabled' => true,
        'after_enabled' => false,
        'lead_minutes' => 30,
        'after_time' => '19:30',
    ];

    private SettingsRepository $repository;
    private ReminderSetting $setting;

    protected function setUp(): void
    {
        $this->repository = new SettingsRepository(TestDatabase::create(), FixedClock::at('2027-03-14T15:00:00Z'));
        $this->setting = new ReminderSetting($this->repository);
    }

    public function testDefaultsMatchSpec(): void
    {
        self::assertSame(
            ['before_enabled' => true, 'after_enabled' => true, 'lead_minutes' => 15, 'after_time' => '19:00'],
            $this->setting->get()->toArray(),
        );
    }

    public function testStoresAndReadsPreferences(): void
    {
        self::assertSame(self::VALID, $this->setting->set(self::VALID)->toArray());
        self::assertSame(self::VALID, $this->setting->get()->toArray());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidValues(): iterable
    {
        yield 'Vorlauf null' => [['lead_minutes' => 0], 'reminder_lead_invalid'];
        // Der Cron läuft alle 15 Minuten; kürzer würde nie getroffen (SPEC 9a).
        yield 'Vorlauf zu kurz' => [['lead_minutes' => 5], 'reminder_lead_invalid'];
        yield 'Vorlauf zu lang' => [['lead_minutes' => 65], 'reminder_lead_invalid'];
        yield 'Vorlauf zwischen den Cronläufen' => [['lead_minutes' => 20], 'reminder_lead_invalid'];
        yield 'Vorlauf als Text' => [['lead_minutes' => '15'], 'reminder_lead_invalid'];
        yield 'zu spät' => [['after_time' => '20:50'], 'reminder_after_time_invalid'];
        yield 'zu früh' => [['after_time' => '11:59'], 'reminder_after_time_invalid'];
        yield 'keine Uhrzeit' => [['after_time' => '7 Uhr'], 'reminder_after_time_invalid'];
        yield 'Uhrzeit fehlt' => [['after_time' => null], 'reminder_after_time_invalid'];
        yield 'Schalter als Zahl' => [['before_enabled' => 1], 'reminders_invalid'];
    }

    /**
     * @param array<string, mixed> $change
     */
    #[DataProvider('invalidValues')]
    public function testRejectsInvalidValuesWithCode(array $change, string $code): void
    {
        try {
            $this->setting->set([...self::VALID, ...$change]);
            self::fail('Fehler erwartet');
        } catch (InvalidArgumentException $exception) {
            self::assertSame($code, $exception->getMessage());
        }
        self::assertEquals(ReminderPreferences::defaults(), $this->setting->get());
    }

    public function testRejectsNonObject(): void
    {
        $this->expectExceptionMessage('reminders_invalid');

        $this->setting->set('an');
    }

    public function testLimitsAreInclusive(): void
    {
        $this->setting->set([...self::VALID, 'lead_minutes' => 15, 'after_time' => '12:00']);
        $this->setting->set([...self::VALID, 'lead_minutes' => 60, 'after_time' => '20:45']);

        self::assertSame(60, $this->setting->get()->leadMinutes);
    }

    public function testOldLeadBetweenCronRunsBecomesFifteen(): void
    {
        $this->repository->set(
            ReminderSetting::KEY,
            '{"before_enabled":false,"after_enabled":true,"lead_minutes":10,"after_time":"19:30"}',
        );

        self::assertEquals(new ReminderPreferences(false, true, 15, '19:30'), $this->setting->get());
    }

    public function testUnreadableStoredValueFallsBackToDefaults(): void
    {
        foreach (['kein json', '{"before_enabled":true}', '[]'] as $stored) {
            $this->repository->set(ReminderSetting::KEY, $stored);

            self::assertEquals(ReminderPreferences::defaults(), $this->setting->get(), $stored);
        }
    }
}
