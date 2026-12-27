<?php

declare(strict_types=1);

namespace Gradmesser\Repository;

use Gradmesser\Calendar\ReadingDate;
use Gradmesser\Capture\ReadingValues;
use Gradmesser\Capture\ReadMoment;
use Gradmesser\Clock\Clock;
use Gradmesser\Database\Timestamp;
use Gradmesser\Import\ImportedReading;
use Gradmesser\Statistics\ReadingSeries;
use Gradmesser\Statistics\SlotReading;
use PDO;
use RuntimeException;

/**
 * Zugriff auf die Tabelle readings. Einziger Ort mit SQL für Ablesungen.
 */
final class ReadingRepository
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly Clock $clock,
    ) {
    }

    /**
     * @return array<string, StoredReading> Stichtag => Ablesung
     */
    public function findAll(): array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, reading_date, source, version, current_tenths, min_tenths, max_tenths, reading_time, read_on,
                note
             FROM readings ORDER BY reading_date'
        );
        $statement->execute();
        $readings = [];
        foreach ($statement->fetchAll() as $row) {
            $reading = self::toStoredReading($row);
            $readings[$reading->readingDate] = $reading;
        }

        return $readings;
    }

    /**
     * Alle Ablesungen für die Auswertung, nach Stichtag sortiert.
     */
    public function findSeries(): ReadingSeries
    {
        $statement = $this->pdo->prepare(
            'SELECT reading_date, year, month, slot, current_tenths, min_tenths, max_tenths
             FROM readings ORDER BY reading_date'
        );
        $statement->execute();
        $readings = [];
        foreach ($statement->fetchAll() as $row) {
            /** @var array{reading_date: string, year: int, month: int, slot: int, current_tenths: ?int,
             *     min_tenths: ?int, max_tenths: ?int} $row */
            $readings[] = new SlotReading(
                $row['reading_date'],
                $row['year'],
                $row['month'],
                $row['slot'],
                new ReadingValues($row['current_tenths'], $row['min_tenths'], $row['max_tenths']),
            );
        }

        return new ReadingSeries($readings);
    }

    /**
     * Stichtage mit Ablesung von $from bis $to einschließlich.
     *
     * @return list<string>
     */
    public function findDatesBetween(string $from, string $to): array
    {
        $statement = $this->pdo->prepare(
            'SELECT reading_date FROM readings WHERE reading_date BETWEEN ? AND ? ORDER BY reading_date'
        );
        $statement->execute([$from, $to]);

        /** @var list<string> */
        return $statement->fetchAll(PDO::FETCH_COLUMN);
    }

    /**
     * Stichtage bis $to, an denen an einem anderen Tag abgelesen wurde.
     *
     * @return array<string, string> Stichtag => echter Tag der Ablesung
     */
    public function findReadOnDifferences(string $to): array
    {
        $statement = $this->pdo->prepare(
            'SELECT reading_date, read_on FROM readings
             WHERE read_on IS NOT NULL AND read_on <> reading_date AND reading_date <= ?'
        );
        $statement->execute([$to]);

        /** @var array<string, string> */
        return $statement->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    /**
     * Ablesungen von $from bis $to einschließlich, nach Stichtag sortiert.
     *
     * @return list<StoredReading>
     */
    public function findBetween(string $from, string $to): array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, reading_date, source, version, current_tenths, min_tenths, max_tenths, reading_time, read_on,
                note
             FROM readings WHERE reading_date BETWEEN ? AND ? ORDER BY reading_date'
        );
        $statement->execute([$from, $to]);

        return array_values(array_map(self::toStoredReading(...), $statement->fetchAll()));
    }

    /**
     * Löscht nur, wenn niemand die Ablesung inzwischen geändert hat.
     */
    public function delete(int $id, int $expectedVersion): bool
    {
        $statement = $this->pdo->prepare('DELETE FROM readings WHERE id = ? AND version = ?');
        $statement->execute([$id, $expectedVersion]);

        return $statement->rowCount() === 1;
    }

    /**
     * Die Ablesung mit dem jüngsten Stichtag, nicht die zuletzt geänderte.
     */
    public function findLatest(): ?StoredReading
    {
        $statement = $this->pdo->prepare(
            'SELECT id, reading_date, source, version, current_tenths, min_tenths, max_tenths, reading_time, read_on,
                note
             FROM readings ORDER BY reading_date DESC LIMIT 1'
        );
        $statement->execute();
        $row = $statement->fetch();
        if (!is_array($row)) {
            return null;
        }

        return self::toStoredReading($row);
    }

    public function findByDate(string $date): ?StoredReading
    {
        $statement = $this->pdo->prepare(
            'SELECT id, reading_date, source, version, current_tenths, min_tenths, max_tenths, reading_time, read_on,
                note
             FROM readings WHERE reading_date = ?'
        );
        $statement->execute([$date]);
        $row = $statement->fetch();

        return is_array($row) ? self::toStoredReading($row) : null;
    }

    /**
     * Alle Jahre eines Stichtags. Verglichen wird über (month, slot), nie über das
     * Datum, damit der 29. Februar zum 28. anderer Jahre passt (SPEC 4).
     *
     * @return array<int, ReadingValues> Jahr => Werte
     */
    public function findSlot(int $month, int $slot): array
    {
        $statement = $this->pdo->prepare(
            'SELECT year, current_tenths, min_tenths, max_tenths FROM readings
             WHERE month = ? AND slot = ? ORDER BY year'
        );
        $statement->execute([$month, $slot]);
        $byYear = [];
        foreach ($statement->fetchAll() as $row) {
            /** @var array{year: int, current_tenths: ?int, min_tenths: ?int, max_tenths: ?int} $row */
            $byYear[$row['year']] = new ReadingValues($row['current_tenths'], $row['min_tenths'], $row['max_tenths']);
        }

        return $byYear;
    }

    /**
     * Werte aller Stichtage, gruppiert nach (month, slot), für die Spannen der Plausibilität.
     *
     * @return array<string, list<ReadingValues>> "month-slot" => Werte aller Jahre
     */
    public function findValuesBySlot(): array
    {
        $statement = $this->pdo->prepare(
            'SELECT month, slot, current_tenths, min_tenths, max_tenths FROM readings ORDER BY month, slot, year'
        );
        $statement->execute();
        $bySlot = [];
        foreach ($statement->fetchAll() as $row) {
            /** @var array{month: int, slot: int, current_tenths: ?int, min_tenths: ?int, max_tenths: ?int} $row */
            $bySlot[$row['month'] . '-' . $row['slot']][] = new ReadingValues(
                $row['current_tenths'],
                $row['min_tenths'],
                $row['max_tenths'],
            );
        }

        return $bySlot;
    }

    public function insertFromApp(ReadingDate $date, ReadMoment $readAt, ReadingValues $values): int
    {
        $now = Timestamp::format($this->clock->now());
        $this->pdo->prepare(
            "INSERT INTO readings (reading_date, year, month, slot, read_on, reading_time, current_tenths,
                min_tenths, max_tenths, source, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'app', ?, ?)"
        )->execute([
            $date->toDateString(),
            $date->year,
            $date->month,
            $date->slot,
            $readAt->date,
            $readAt->time,
            $values->currentTenths,
            $values->minTenths,
            $values->maxTenths,
            $now,
            $now,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Ändert nur, wenn die Version noch stimmt. Sonst hat ein anderes Gerät
     * inzwischen gespeichert, und es gibt false (SPEC 5.6: nie stillschweigend überschreiben).
     */
    public function updateFromApp(int $id, int $expectedVersion, ReadMoment $readAt, ReadingValues $values): bool
    {
        $statement = $this->pdo->prepare(
            'UPDATE readings
             SET read_on = ?, reading_time = ?, current_tenths = ?, min_tenths = ?, max_tenths = ?,
                 version = version + 1, updated_at = ?
             WHERE id = ? AND version = ?'
        );
        $statement->execute([
            $readAt->date,
            $readAt->time,
            $values->currentTenths,
            $values->minTenths,
            $values->maxTenths,
            Timestamp::format($this->clock->now()),
            $id,
            $expectedVersion,
        ]);

        return $statement->rowCount() === 1;
    }

    public function insertImported(ImportedReading $reading): void
    {
        $now = Timestamp::format($this->clock->now());
        $this->pdo->prepare(
            "INSERT INTO readings (reading_date, year, month, slot, read_on, reading_time, current_tenths,
                min_tenths, max_tenths, source, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'import', ?, ?)"
        )->execute([
            $reading->date(),
            $reading->readingDate->year,
            $reading->readingDate->month,
            $reading->readingDate->slot,
            self::importedReadOn($reading),
            $reading->readingTime,
            $reading->currentTenths,
            $reading->minTenths,
            $reading->maxTenths,
            $now,
            $now,
        ]);
    }

    /**
     * Ändert nur eine unveränderte importierte Ablesung. Die Bedingung steht auch im
     * SQL, damit eine zwischenzeitliche Änderung in der App nie überschrieben wird.
     */
    public function updateImported(ImportedReading $reading): void
    {
        $statement = $this->pdo->prepare(
            "UPDATE readings
             SET read_on = ?, reading_time = ?, current_tenths = ?, min_tenths = ?, max_tenths = ?, updated_at = ?
             WHERE reading_date = ? AND source = 'import' AND version = 1"
        );
        $statement->execute([
            self::importedReadOn($reading),
            $reading->readingTime,
            $reading->currentTenths,
            $reading->minTenths,
            $reading->maxTenths,
            Timestamp::format($this->clock->now()),
            $reading->date(),
        ]);
        if ($statement->rowCount() !== 1) {
            throw new RuntimeException('Die Ablesung vom ' . $reading->date() . ' wurde inzwischen geändert.');
        }
    }

    /**
     * Auf dem Zettel steht nur die Uhrzeit; gemeint war der Stichtag selbst (SPEC 10.4).
     */
    private static function importedReadOn(ImportedReading $reading): ?string
    {
        return $reading->readingTime === null ? null : $reading->date();
    }

    /**
     * @param array<mixed> $row
     */
    private static function toStoredReading(array $row): StoredReading
    {
        /** @var array{id: int, reading_date: string, source: string, version: int, current_tenths: ?int,
         *     min_tenths: ?int, max_tenths: ?int, reading_time: ?string, read_on: ?string, note: ?string} $row */
        return new StoredReading(
            $row['id'],
            $row['reading_date'],
            $row['source'],
            $row['version'],
            $row['current_tenths'],
            $row['min_tenths'],
            $row['max_tenths'],
            $row['reading_time'],
            $row['read_on'],
            $row['note'],
        );
    }

    /**
     * Führt $work in einer Transaktion aus. Bei einem Fehler bleibt nichts geschrieben.
     *
     * @template T
     * @param callable(): T $work
     * @return T
     */
    public function transaction(callable $work): mixed
    {
        $this->pdo->beginTransaction();
        try {
            $result = $work();
            $this->pdo->commit();

            return $result;
        } catch (\Throwable $exception) {
            $this->pdo->rollBack();
            throw $exception;
        }
    }
}
