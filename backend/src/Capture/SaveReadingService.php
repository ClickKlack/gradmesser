<?php

declare(strict_types=1);

namespace Gradmesser\Capture;

use DateTimeZone;
use Gradmesser\Auth\Identity;
use Gradmesser\Bootstrap;
use Gradmesser\Calendar\ReadingDate;
use Gradmesser\Clock\Clock;
use Gradmesser\Plausibility\KnownRange;
use Gradmesser\Plausibility\PlausibilityCheck;
use Gradmesser\Plausibility\Warning;
use Gradmesser\Repository\ReadingHistoryRepository;
use Gradmesser\Repository\ReadingRepository;
use Gradmesser\Repository\StoredReading;
use Gradmesser\Repository\SyncOperationRepository;
use Gradmesser\Repository\TransactionRunner;
use Gradmesser\Settings\AnalysisSetting;
use Gradmesser\Statistics\SlotComparison;
use InvalidArgumentException;

/**
 * Legt eine Ablesung an oder ändert sie (SPEC 5.2 bis 5.6 und 12).
 *
 * Jeder Vorgang trägt eine client_uuid: Kommt er ein zweites Mal, gilt die erste
 * Antwort. Passt die Version nicht, wird nie überschrieben, sondern der Stand
 * des Servers zurückgegeben.
 */
final class SaveReadingService
{
    public function __construct(
        private readonly Clock $clock,
        private readonly ReadingRepository $readings,
        private readonly ReadingHistoryRepository $history,
        private readonly SyncOperationRepository $operations,
        private readonly TransactionRunner $transactions,
        private readonly AnalysisSetting $analysis,
    ) {
    }

    /**
     * @param array<mixed> $body
     */
    public function save(string $date, array $body, Identity $identity): SaveResult
    {
        $input = ReadingInput::fromArray($body);
        $earlier = $this->operations->findResult($input->clientUuid);
        if ($earlier !== null) {
            // Eine Wiederholung gilt nur für denselben Stichtag, sonst wäre die Antwort falsch.
            if (($earlier['reading_date'] ?? null) !== $date) {
                throw new CaptureException(CaptureException::INVALID_REQUEST);
            }

            return SaveResult::fromArray($earlier);
        }
        $readingDate = $this->readingDate($date);
        $this->checkMoment($readingDate, $input->readAt);

        return $this->transactions->run(function () use ($readingDate, $input, $identity): SaveResult {
            $result = $this->write($readingDate, $input, $identity);
            $this->operations->store(
                $input->clientUuid,
                $identity->device->id,
                ['reading_date' => $readingDate->toDateString(), ...$result->toArray()],
            );

            return $result;
        });
    }

    private function readingDate(string $date): ReadingDate
    {
        try {
            $readingDate = ReadingDate::fromDate($date);
        } catch (InvalidArgumentException) {
            throw new CaptureException(CaptureException::INVALID_DATE);
        }
        // Erfassbar, sobald das Zeitfenster begonnen hat, also auch kurz vor dem Stichtag.
        if ($readingDate->windowStart() > $this->today()) {
            throw new CaptureException(CaptureException::FUTURE_DATE);
        }

        return $readingDate;
    }

    /**
     * Der echte Tag der Ablesung muss im Zeitfenster des Stichtags liegen und darf
     * nicht in der Zukunft sein. Wer zu spät abliest, liest schon für den nächsten Stichtag.
     */
    private function checkMoment(ReadingDate $readingDate, ReadMoment $readAt): void
    {
        $date = $readAt->date;
        if ($date === null) {
            return;
        }
        if ($date < $readingDate->windowStart() || $date > $readingDate->windowEnd() || $date > $this->today()) {
            throw new CaptureException(CaptureException::READ_ON_OUTSIDE_WINDOW);
        }
    }

    private function today(): string
    {
        return $this->clock->now()->setTimezone(new DateTimeZone(Bootstrap::TIMEZONE))->format('Y-m-d');
    }

    private function write(ReadingDate $date, ReadingInput $input, Identity $identity): SaveResult
    {
        $existing = $this->readings->findByDate($date->toDateString());
        if ($existing?->version !== $input->version) {
            return self::conflict($existing);
        }
        $byYear = $this->readings->findSlot($date->month, $date->slot);
        $others = array_diff_key($byYear, [$date->year => true]);
        $warnings = PlausibilityCheck::check($input->values, KnownRange::from($others));
        if ($warnings !== [] && !$input->confirmed) {
            throw new CaptureException(CaptureException::CONFIRMATION_REQUIRED, [
                'warnings' => array_map(static fn (Warning $warning): array => $warning->toArray(), $warnings),
            ]);
        }

        if ($existing === null) {
            $id = $this->readings->insertFromApp($date, $input->readAt, $input->values);
        } elseif ($this->update($existing, $input)) {
            $id = $existing->id;
        } else {
            return self::conflict($this->readings->findByDate($date->toDateString()));
        }
        $stored = $this->storedOrFail($date);
        $this->history->recordUserChange(
            $id,
            $stored->readingDate,
            $existing === null ? null : self::historyValues($existing),
            self::historyValues($stored),
            $identity->user->id,
            $identity->device->id,
        );
        $byYear[$date->year] = $stored->values();

        return new SaveResult($existing === null ? SaveResult::CREATED : SaveResult::UPDATED, [
            'reading' => $stored->toArray(),
            'warnings' => array_map(static fn (Warning $warning): array => $warning->toArray(), $warnings),
            'comparison' => SlotComparison::compute($date->year, $byYear, $this->analysis->referencePeriod()),
        ]);
    }

    private function update(StoredReading $existing, ReadingInput $input): bool
    {
        return $this->readings->updateFromApp($existing->id, $existing->version, $input->readAt, $input->values);
    }

    private function storedOrFail(ReadingDate $date): StoredReading
    {
        return $this->readings->findByDate($date->toDateString())
            ?? throw new \LogicException('Gerade gespeicherte Ablesung fehlt: ' . $date->toDateString());
    }

    private static function conflict(?StoredReading $current): SaveResult
    {
        return new SaveResult(SaveResult::CONFLICT, ['code' => 'version_conflict', 'reading' => $current?->toArray()]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function historyValues(StoredReading $reading): array
    {
        $values = $reading->toArray();
        unset($values['reading_date']);

        return $values;
    }
}
