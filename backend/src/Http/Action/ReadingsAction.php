<?php

declare(strict_types=1);

namespace Gradmesser\Http\Action;

use Gradmesser\Calendar\ReadingDate;
use Gradmesser\Capture\DeleteReadingService;
use Gradmesser\Http\JsonResponder;
use Gradmesser\Http\RequestData;
use Gradmesser\Repository\ReadingRepository;
use Gradmesser\Repository\StoredReading;
use Gradmesser\Statistics\ReadingDetailService;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;

/**
 * Frühere Werte (SPEC 5.5 und 12): Liste, ein Stichtag mit Vergleich, Löschen.
 */
final class ReadingsAction
{
    /** Gut zwei Jahre, genug für „offline lesbar sind die letzten 24 Monate“ (SPEC 5.6). */
    public const MAX_RANGE_DAYS = 800;

    public function __construct(
        private readonly ReadingRepository $readings,
        private readonly ReadingDetailService $details,
        private readonly DeleteReadingService $deletion,
        private readonly JsonResponder $responder,
        private readonly LoggerInterface $logger,
    ) {
    }

    /** GET /readings?from=&to= */
    public function list(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $query = $request->getQueryParams();
        $from = self::day($query['from'] ?? null);
        $to = self::day($query['to'] ?? null);
        if ($from === null || $to === null || $from > $to || $from->diff($to)->days > self::MAX_RANGE_DAYS) {
            return $this->responder->respond($response, ['code' => 'invalid_range'], 422);
        }
        $readings = $this->readings->findBetween($from->format('Y-m-d'), $to->format('Y-m-d'));

        return $this->responder->respond($response, [
            'readings' => array_map(
                static fn (StoredReading $reading): array => [...$reading->toArray(), 'note' => $reading->note],
                $readings,
            ),
        ]);
    }

    /**
     * GET /readings/{date}
     *
     * @param array{date: string} $args
     */
    public function show(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $date = self::readingDate($args['date']);
        if ($date === null) {
            return $this->responder->respond($response, ['code' => 'invalid_date'], 422);
        }

        return $this->responder->respond($response, $this->details->detail($date));
    }

    /**
     * DELETE /readings/{date}, nur Admin
     *
     * @param array{date: string} $args
     */
    public function delete(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $date = self::readingDate($args['date']);
        $version = RequestData::field($request, 'version');
        if ($date === null || !is_int($version) || $version < 1) {
            return $this->responder->respond($response, ['code' => 'invalid_request'], 422);
        }
        $identity = RequestData::identity($request);
        $result = $this->deletion->delete($date, $version, $identity);

        return match ($result['status']) {
            DeleteReadingService::NOT_FOUND => $this->responder->respond($response, ['code' => 'not_found'], 404),
            DeleteReadingService::CONFLICT => $this->responder->respond(
                $response,
                ['code' => 'conflict', 'reading' => $result['reading']?->toArray()],
                409,
            ),
            default => $this->deleted($response, $date, $identity->device->id),
        };
    }

    private function deleted(ResponseInterface $response, ReadingDate $date, int $deviceId): ResponseInterface
    {
        $this->logger->info('Ablesung gelöscht', ['reading_date' => $date->toDateString(), 'device_id' => $deviceId]);

        return $this->responder->respond($response, ['deleted' => true]);
    }

    private static function readingDate(string $value): ?ReadingDate
    {
        try {
            return ReadingDate::fromDate($value);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    private static function day(mixed $value): ?\DateTimeImmutable
    {
        if (!is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }
        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $day !== false && $day->format('Y-m-d') === $value ? $day : null;
    }
}
