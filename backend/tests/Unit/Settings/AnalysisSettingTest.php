<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Settings;

use Gradmesser\Repository\SettingsRepository;
use Gradmesser\Settings\AnalysisSetting;
use Gradmesser\Tests\Support\FixedClock;
use Gradmesser\Tests\Support\TestDatabase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AnalysisSettingTest extends TestCase
{
    private SettingsRepository $settings;
    private AnalysisSetting $setting;

    protected function setUp(): void
    {
        // 31.12. 23:30 UTC ist in Berlin schon Neujahr 2027: 2026 ist abgeschlossen.
        $clock = FixedClock::at('2026-12-31T23:30:00Z');
        $this->settings = new SettingsRepository(TestDatabase::create(), $clock);
        $this->setting = new AnalysisSetting($this->settings, $clock);
    }

    public function testDefaultsAreNinetySixToTwentyFiveAndFiftyEight(): void
    {
        self::assertSame(
            [
                'reference_period' => ['start_year' => 1996, 'end_year' => 2025],
                'year_threshold' => 58,
                'last_year' => 2026,
            ],
            $this->setting->toArray(),
        );
    }

    public function testStoresBothValues(): void
    {
        $this->setting->set(['reference_period' => ['start_year' => 1979, 'end_year' => 2026], 'year_threshold' => 72]);

        self::assertSame(1979, $this->setting->referencePeriod()->startYear);
        self::assertSame(2026, $this->setting->referencePeriod()->endYear);
        self::assertSame(72, $this->setting->completeness()->yearThreshold);
    }

    public function testShortestPeriodIsTenYearsAndLowestThresholdOne(): void
    {
        $this->setting->set(['reference_period' => ['start_year' => 2000, 'end_year' => 2009], 'year_threshold' => 1]);

        self::assertSame(2009, $this->setting->referencePeriod()->endYear);
        self::assertSame(1, $this->setting->completeness()->yearThreshold);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function invalidPeriods(): iterable
    {
        yield 'vor 1979' => [['start_year' => 1978, 'end_year' => 2000]];
        yield 'laufendes Jahr' => [['start_year' => 2000, 'end_year' => 2027]];
        yield 'neun Jahre' => [['start_year' => 2000, 'end_year' => 2008]];
        yield 'umgekehrt' => [['start_year' => 2025, 'end_year' => 1996]];
        yield 'Text' => [['start_year' => '1996', 'end_year' => 2025]];
        yield 'fehlt' => [null];
    }

    #[DataProvider('invalidPeriods')]
    public function testRejectsInvalidPeriodAndKeepsOldValues(mixed $period): void
    {
        try {
            $this->setting->set(['reference_period' => $period, 'year_threshold' => 60]);
            self::fail('Ungültiger Zeitraum wurde angenommen.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('reference_period_invalid', $exception->getMessage());
        }
        self::assertSame(1996, $this->setting->referencePeriod()->startYear);
        self::assertSame(58, $this->setting->completeness()->yearThreshold);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function invalidThresholds(): iterable
    {
        yield 'null' => [0];
        yield 'über 72' => [73];
        yield 'negativ' => [-5];
        yield 'Text' => ['58'];
        yield 'Kommazahl' => [57.5];
        yield 'fehlt' => [null];
    }

    #[DataProvider('invalidThresholds')]
    public function testRejectsInvalidThreshold(mixed $threshold): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('year_threshold_invalid');

        $this->setting->set([
            'reference_period' => ['start_year' => 1996, 'end_year' => 2025],
            'year_threshold' => $threshold,
        ]);
    }

    public function testRejectsBodyThatIsNoObject(): void
    {
        $this->expectExceptionMessage('reference_period_invalid');

        $this->setting->set('1996-2025');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function brokenStoredValues(): iterable
    {
        yield 'Zeitraum ohne Bindestrich' => [AnalysisSetting::PERIOD_KEY, '19962025'];
        yield 'Zeitraum leer' => [AnalysisSetting::PERIOD_KEY, ''];
        yield 'Schwellwert Text' => [AnalysisSetting::THRESHOLD_KEY, 'viel'];
        yield 'Schwellwert 0' => [AnalysisSetting::THRESHOLD_KEY, '0'];
        yield 'Schwellwert 99' => [AnalysisSetting::THRESHOLD_KEY, '99'];
    }

    #[DataProvider('brokenStoredValues')]
    public function testBrokenStoredValuesFallBackToDefaults(string $key, string $value): void
    {
        $this->settings->set($key, $value);

        self::assertSame(['start_year' => 1996, 'end_year' => 2025], $this->setting->toArray()['reference_period']);
        self::assertSame(58, $this->setting->toArray()['year_threshold']);
    }
}
