<?php

declare(strict_types=1);

namespace Gradmesser\Repository;

use Gradmesser\Clock\Clock;
use Gradmesser\Database\Timestamp;
use Gradmesser\Import\ImportedReading;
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
            'SELECT id, reading_date, source, version, current_tenths, min_tenths, max_tenths, reading_time
             FROM readings ORDER BY reading_date'
        );
        $statement->execute();
        $readings = [];
        foreach ($statement->fetchAll() as $row) {
            /** @var array{id: int, reading_date: string, source: string, version: int, current_tenths: ?int,
             *     min_tenths: ?int, max_tenths: ?int, reading_time: ?string} $row */
            $readings[$row['reading_date']] = new StoredReading(
                $row['id'],
                $row['reading_date'],
                $row['source'],
                $row['version'],
                $row['current_tenths'],
                $row['min_tenths'],
                $row['max_tenths'],
                $row['reading_time'],
            );
        }

        return $readings;
    }

    public function insertImported(ImportedReading $reading): void
    {
        $now = Timestamp::format($this->clock->now());
        $this->pdo->prepare(
            "INSERT INTO readings (reading_date, year, month, slot, reading_time, current_tenths, min_tenths,
                max_tenths, source, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'import', ?, ?)"
        )->execute([
            $reading->date(),
            $reading->readingDate->year,
            $reading->readingDate->month,
            $reading->readingDate->slot,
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
             SET reading_time = ?, current_tenths = ?, min_tenths = ?, max_tenths = ?, updated_at = ?
             WHERE reading_date = ? AND source = 'import' AND version = 1"
        );
        $statement->execute([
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
