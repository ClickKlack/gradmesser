<?php

declare(strict_types=1);

namespace Gradmesser\Statistics;

use DateTimeImmutable;
use Gradmesser\Calendar\ReadingDate;
use Gradmesser\Capture\ReadingValues;
use Gradmesser\Station\StationHour;

/**
 * Werte der Wetterstation je Stichtag, passend zu den eigenen Feldern (SPEC 7.5).
 *
 * HT und NT der Station decken wie beim Thermometer den ganzen Zeitraum seit dem
 * vorigen Stichtag ab. Der Stichtagswert ist der Stundenwert, der der echten
 * Ablesezeit am nächsten liegt. Fehlt etwas davon, gibt es keinen Wert statt eines
 * falschen.
 */
final readonly class StationSeries
{
    /**
     * @param array<string, ReadingValues> $byDate Stichtag => Werte der Station
     */
    private function __construct(
        public string $stationId,
        public ?string $name,
        private array $byDate,
    ) {
    }

    /**
     * Die Stunde in UTC, deren Wert für den Stichtagswert gilt.
     *
     * @param array<string, array{read_on: string, reading_time: string}> $moments Stichtag => echte Ablesung
     * @return array<string, string> Stichtag => Stunde
     */
    public static function hours(array $moments): array
    {
        $hours = [];
        foreach ($moments as $date => $moment) {
            $hours[$date] = StationHour::format(StationHour::nearest($moment['read_on'], $moment['reading_time']));
        }

        return $hours;
    }

    /**
     * @param list<ReadingDate> $dates
     * @param array<string, array{max: ?int, min: ?int}> $daily Tag => Tageswerte
     * @param array<string, string> $hours Stichtag => Stunde aus hours()
     * @param array<string, ?int> $hourly Stunde => Stundenwert
     */
    public static function build(
        string $stationId,
        ?string $name,
        array $dates,
        array $daily,
        array $hours,
        array $hourly,
    ): self {
        $byDate = [];
        foreach ($dates as $date) {
            $key = $date->toDateString();
            $days = self::periodDays($date);
            $byDate[$key] = new ReadingValues(
                isset($hours[$key]) ? ($hourly[$hours[$key]] ?? null) : null,
                self::extreme($days, $daily, 'min'),
                self::extreme($days, $daily, 'max'),
            );
        }

        return new self($stationId, $name, $byDate);
    }

    /**
     * Erster Tag des Zeitraums eines Stichtags: der Tag nach dem vorigen Stichtag.
     */
    public static function periodStart(ReadingDate $date): string
    {
        return (new DateTimeImmutable($date->previous()->toDateString()))->modify('+1 day')->format('Y-m-d');
    }

    /**
     * @param 'current'|'min'|'max' $field
     */
    public function value(string $readingDate, string $field): ?int
    {
        return ($this->byDate[$readingDate] ?? null)?->get($field);
    }

    /**
     * Ergänzt Zeilen mit `reading_date` um `station_<feld>_tenths`.
     *
     * @param list<array{reading_date: string}> $rows
     * @return list<array<string, mixed>>
     */
    public function annotate(array $rows): array
    {
        foreach ($rows as $index => $row) {
            foreach (Fields::ALL as $field) {
                $row['station_' . $field . '_tenths'] = $this->value($row['reading_date'], $field);
            }
            $rows[$index] = $row;
        }

        return $rows;
    }

    /**
     * Mittel der Station über die Stichtage, an denen beide Werte vorliegen. So
     * beruhen eigene Reihe und Station auf denselben Tagen.
     *
     * @param 'current'|'min'|'max' $field
     * @return array{mean_tenths: ?float, n: int}
     */
    public function pairedMean(ReadingSeries $own, string $field): array
    {
        $values = [];
        foreach ($own->readings as $reading) {
            $station = $this->value($reading->readingDate, $field);
            if ($reading->values->get($field) !== null && $station !== null) {
                $values[] = $station;
            }
        }

        return ['mean_tenths' => Descriptive::mean($values), 'n' => count($values)];
    }

    /**
     * @return array{station_id: string, station_name: ?string}
     */
    public function header(): array
    {
        return ['station_id' => $this->stationId, 'station_name' => $this->name];
    }

    /**
     * @return list<string>
     */
    private static function periodDays(ReadingDate $date): array
    {
        $days = [];
        $day = new DateTimeImmutable(self::periodStart($date));
        $end = $date->toDateString();
        while ($day->format('Y-m-d') <= $end) {
            $days[] = $day->format('Y-m-d');
            $day = $day->modify('+1 day');
        }

        return $days;
    }

    /**
     * @param list<string> $days
     * @param array<string, array{max: ?int, min: ?int}> $daily
     * @param 'min'|'max' $kind
     */
    private static function extreme(array $days, array $daily, string $kind): ?int
    {
        $extreme = null;
        foreach ($days as $day) {
            $value = $daily[$day][$kind] ?? null;
            if ($value === null) {
                return null;
            }
            if ($extreme === null || ($kind === 'min' ? $value < $extreme : $value > $extreme)) {
                $extreme = $value;
            }
        }

        return $extreme;
    }
}
