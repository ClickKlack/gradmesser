<?php

declare(strict_types=1);

namespace Gradmesser\Capture;

use Gradmesser\Auth\Identity;
use Gradmesser\Calendar\ReadingDate;
use Gradmesser\Repository\ReadingHistoryRepository;
use Gradmesser\Repository\ReadingRepository;
use Gradmesser\Repository\StoredReading;

/**
 * Löschen einer Ablesung, nur durch den Admin (SPEC 5.5). Wie beim Ändern gilt
 * die Version: Hat jemand inzwischen gespeichert, wird nicht gelöscht.
 */
final class DeleteReadingService
{
    public const DELETED = 'deleted';
    public const NOT_FOUND = 'not_found';
    public const CONFLICT = 'conflict';

    public function __construct(
        private readonly ReadingRepository $readings,
        private readonly ReadingHistoryRepository $history,
    ) {
    }

    /**
     * @return array{status: string, reading: ?StoredReading}
     */
    public function delete(ReadingDate $date, int $expectedVersion, Identity $identity): array
    {
        return $this->readings->transaction(function () use ($date, $expectedVersion, $identity): array {
            $reading = $this->readings->findByDate($date->toDateString());
            if ($reading === null) {
                return ['status' => self::NOT_FOUND, 'reading' => null];
            }
            if (!$this->readings->delete($reading->id, $expectedVersion)) {
                return ['status' => self::CONFLICT, 'reading' => $reading];
            }
            $this->history->recordUserDeletion(
                $reading->id,
                $reading->readingDate,
                $reading->toArray(),
                $identity->user->id,
                $identity->device->id,
            );

            return ['status' => self::DELETED, 'reading' => null];
        });
    }
}
