<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Settings;

use Gradmesser\Repository\SettingsRepository;
use Gradmesser\Settings\ReportRecipientSetting;
use Gradmesser\Tests\Support\FixedClock;
use Gradmesser\Tests\Support\TestDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReportRecipientSettingTest extends TestCase
{
    private ReportRecipientSetting $setting;

    protected function setUp(): void
    {
        $this->setting = new ReportRecipientSetting(
            new SettingsRepository(TestDatabase::create(), FixedClock::at('2027-01-02T09:00:00Z')),
        );
    }

    public function testEmptyByDefault(): void
    {
        self::assertNull($this->setting->get());
    }

    public function testStoresTrimmedAddressAndClearsAgain(): void
    {
        self::assertSame('recorder@example.org', $this->setting->set('  recorder@example.org '));
        self::assertSame('recorder@example.org', $this->setting->get());

        self::assertNull($this->setting->set(''));
        self::assertNull($this->setting->get());
        $this->setting->set('recorder@example.org');
        self::assertNull($this->setting->set(null));
        self::assertNull($this->setting->get());
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalid(): array
    {
        return [
            'ohne @' => ['recorder.example.org'],
            'nur Leerzeichen' => ['   '],
            'zu lang' => [str_repeat('a', 64) . '@' . str_repeat('b', 186) . '.org'],
            'Zahl' => [42],
            'Liste' => [['recorder@example.org']],
        ];
    }

    #[DataProvider('invalid')]
    public function testRejectsInvalidAddress(mixed $value): void
    {
        $this->expectExceptionMessage('report_recipient_invalid');

        $this->setting->set($value);
    }
}
