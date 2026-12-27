<?php

declare(strict_types=1);

namespace Gradmesser\Settings;

use Gradmesser\Bootstrap;
use Gradmesser\Clock\Clock;
use Gradmesser\Repository\SettingsRepository;
use Gradmesser\Statistics\Completeness;
use Gradmesser\Statistics\ReferencePeriod;
use Gradmesser\Statistics\StatisticsService;
use InvalidArgumentException;

/**
 * Referenzzeitraum und Schwellwert für belastbare Jahre (SPEC 7.1). Beide gelten
 * für alle Geräte, damit App, Excel-Liste und Exporte dieselben Zahlen zeigen.
 * Ableser und Admin dürfen sie ändern.
 */
final class AnalysisSetting
{
    public const PERIOD_KEY = 'reference_period';
    public const THRESHOLD_KEY = 'year_threshold';
    /** Kürzere Zeiträume schwanken zu stark, um als „üblich“ zu gelten. */
    public const MIN_YEARS = 10;

    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly Clock $clock,
    ) {
    }

    public function referencePeriod(): ReferencePeriod
    {
        $stored = $this->settings->get(self::PERIOD_KEY);
        if ($stored === null || preg_match('/^(\d{4})-(\d{4})$/', $stored, $match) !== 1) {
            return ReferencePeriod::default();
        }

        return new ReferencePeriod((int) $match[1], (int) $match[2]);
    }

    public function completeness(): Completeness
    {
        $stored = $this->settings->get(self::THRESHOLD_KEY);
        $threshold = $stored === null ? null : filter_var($stored, FILTER_VALIDATE_INT);
        if (!is_int($threshold) || !self::isValidThreshold($threshold)) {
            return new Completeness();
        }

        return new Completeness($threshold);
    }

    /**
     * @return array{reference_period: array{start_year: int, end_year: int}, year_threshold: int,
     *     last_year: int}
     */
    public function toArray(): array
    {
        $period = $this->referencePeriod();

        return [
            'reference_period' => ['start_year' => $period->startYear, 'end_year' => $period->endYear],
            'year_threshold' => $this->completeness()->yearThreshold,
            'last_year' => $this->lastYear(),
        ];
    }

    /**
     * @throws InvalidArgumentException mit dem Fehlercode reference_period_invalid oder year_threshold_invalid
     */
    public function set(mixed $body): void
    {
        $data = is_array($body) ? $body : [];
        $period = $data['reference_period'] ?? null;
        $start = is_array($period) ? ($period['start_year'] ?? null) : null;
        $end = is_array($period) ? ($period['end_year'] ?? null) : null;
        $threshold = $data['year_threshold'] ?? null;
        if (!is_int($start) || !is_int($end) || !$this->isValidPeriod($start, $end)) {
            throw new InvalidArgumentException('reference_period_invalid');
        }
        if (!is_int($threshold) || !self::isValidThreshold($threshold)) {
            throw new InvalidArgumentException('year_threshold_invalid');
        }
        $this->settings->set(self::PERIOD_KEY, sprintf('%04d-%04d', $start, $end));
        $this->settings->set(self::THRESHOLD_KEY, (string) $threshold);
    }

    /** Letztes abgeschlossenes Jahr; das laufende zählt nie zur Referenz. */
    public function lastYear(): int
    {
        return (int) $this->clock->now()->setTimezone(new \DateTimeZone(Bootstrap::TIMEZONE))->format('Y') - 1;
    }

    private function isValidPeriod(int $start, int $end): bool
    {
        return $start >= StatisticsService::FIRST_YEAR
            && $end <= $this->lastYear()
            && $end - $start + 1 >= self::MIN_YEARS;
    }

    private static function isValidThreshold(int $threshold): bool
    {
        return $threshold >= 1 && $threshold <= Completeness::SLOTS_PER_YEAR;
    }
}
