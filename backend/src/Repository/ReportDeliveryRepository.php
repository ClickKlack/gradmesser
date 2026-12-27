<?php

declare(strict_types=1);

namespace Gradmesser\Repository;

use DateTimeImmutable;
use Gradmesser\Database\Timestamp;
use Gradmesser\Report\ReportDelivery;
use PDO;

/**
 * Je Monat und Empfänger genau ein Eintrag; UNIQUE in der Tabelle sichert,
 * dass der automatische Versand nur einmal geschieht (SPEC 9.2).
 */
final class ReportDeliveryRepository
{
    private const ERROR_LENGTH = 500;

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function find(int $year, int $month, string $recipient): ?ReportDelivery
    {
        $statement = $this->pdo->prepare(
            'SELECT year, month, status, attempts, last_error, sent_at, updated_at
             FROM report_deliveries WHERE year = ? AND month = ? AND recipient = ?'
        );
        $statement->execute([$year, $month, $recipient]);
        $row = $statement->fetch();

        return is_array($row) ? self::toDelivery($row) : null;
    }

    /**
     * Die letzten Versände an diesen Empfänger, der neueste Monat zuerst.
     *
     * @return list<ReportDelivery>
     */
    public function recent(string $recipient, int $limit): array
    {
        $statement = $this->pdo->prepare(
            'SELECT year, month, status, attempts, last_error, sent_at, updated_at
             FROM report_deliveries WHERE recipient = ? ORDER BY year DESC, month DESC LIMIT ?'
        );
        $statement->execute([$recipient, $limit]);

        return array_values(array_map(self::toDelivery(...), $statement->fetchAll()));
    }

    public function recordSent(int $year, int $month, string $recipient, DateTimeImmutable $now): void
    {
        $this->record($year, $month, $recipient, ReportDelivery::SENT, null, $now);
    }

    public function recordFailure(int $year, int $month, string $recipient, string $error, DateTimeImmutable $now): void
    {
        $shortened = mb_substr($error, 0, self::ERROR_LENGTH);
        $this->record($year, $month, $recipient, ReportDelivery::FAILED, $shortened, $now);
    }

    private function record(
        int $year,
        int $month,
        string $recipient,
        string $status,
        ?string $error,
        DateTimeImmutable $now,
    ): void {
        $time = Timestamp::format($now);
        $this->pdo->prepare(
            'INSERT INTO report_deliveries
                (year, month, recipient, status, attempts, last_error, sent_at, created_at, updated_at)
             VALUES (:year, :month, :recipient, :status, 1, :error, :sent, :now, :now)
             ON CONFLICT (year, month, recipient) DO UPDATE SET
                status = excluded.status,
                attempts = attempts + 1,
                last_error = excluded.last_error,
                sent_at = COALESCE(excluded.sent_at, sent_at),
                updated_at = excluded.updated_at'
        )->execute([
            'year' => $year,
            'month' => $month,
            'recipient' => $recipient,
            'status' => $status,
            'error' => $error,
            'sent' => $status === ReportDelivery::SENT ? $time : null,
            'now' => $time,
        ]);
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function toDelivery(array $row): ReportDelivery
    {
        return new ReportDelivery(
            (int) $row['year'],
            (int) $row['month'],
            (string) $row['status'],
            (int) $row['attempts'],
            is_string($row['last_error']) ? $row['last_error'] : null,
            is_string($row['sent_at']) ? new DateTimeImmutable($row['sent_at']) : null,
            new DateTimeImmutable((string) $row['updated_at']),
        );
    }
}
