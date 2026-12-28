<?php

declare(strict_types=1);

namespace Gradmesser\Http\Action;

use Gradmesser\Http\JsonResponder;
use Gradmesser\Statistics\StatisticsService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * GET /statistics/{view}: Auswertungen (SPEC 12): A2 „month“, A3 „year“,
 * A10 „records“ und A11 „frost“.
 */
final class StatisticsAction
{
    public function __construct(
        private readonly StatisticsService $statistics,
        private readonly JsonResponder $responder,
    ) {
    }

    /**
     * @param array{view: string} $args
     */
    public function __invoke(
        ServerRequestInterface $request,
        ResponseInterface $response,
        array $args,
    ): ResponseInterface {
        $query = $request->getQueryParams();
        $today = $this->statistics->today();
        $currentYear = (int) substr($today, 0, 4);
        $year = self::number($query['year'] ?? null, StatisticsService::FIRST_YEAR, $currentYear);

        if ($args['view'] === 'records') {
            $raw = $query['month'] ?? null;
            $month = self::number($raw, 1, 12);
            // Ohne Monat gelten alle Monate; ein ungültiger Monat ist ein Fehler, kein „alle“.
            return $raw !== null && $month === null
                ? $this->responder->respond($response, ['code' => 'invalid_period'], 422)
                : $this->responder->respond($response, $this->statistics->records($month));
        }
        if ($args['view'] === 'months') {
            $month = self::number($query['month'] ?? null, 1, 12);

            return $month === null
                ? $this->responder->respond($response, ['code' => 'invalid_period'], 422)
                : $this->responder->respond($response, $this->statistics->monthOverYears($month));
        }
        if ($args['view'] === 'seasons') {
            return $this->responder->respond($response, $this->statistics->seasons());
        }
        if ($args['view'] === 'decades') {
            return $this->responder->respond($response, $this->statistics->decades());
        }
        if ($args['view'] === 'trend') {
            return $this->responder->respond($response, $this->statistics->trend());
        }
        if ($args['view'] === 'overview') {
            return $this->responder->respond($response, $this->statistics->overview());
        }
        if ($args['view'] === 'heatmap') {
            return $this->responder->respond($response, $this->statistics->heatmap());
        }
        if ($args['view'] === 'distribution') {
            return $this->responder->respond($response, $this->statistics->distribution());
        }
        if ($args['view'] === 'completeness') {
            return $this->responder->respond($response, $this->statistics->completeness());
        }
        if ($args['view'] === 'frost') {
            return $this->responder->respond($response, $this->statistics->frostAndHeat());
        }
        if ($args['view'] === 'station') {
            return $year === null
                ? $this->responder->respond($response, ['code' => 'invalid_period'], 422)
                : $this->responder->respond($response, $this->statistics->station($year));
        }
        if ($args['view'] === 'year') {
            return $year === null
                ? $this->responder->respond($response, ['code' => 'invalid_period'], 422)
                : $this->responder->respond($response, $this->statistics->year($year));
        }
        if ($args['view'] === 'month') {
            $month = self::number($query['month'] ?? null, 1, 12);
            // Künftige Monate haben noch keinen Stichtag.
            if ($year === null || $month === null || sprintf('%04d-%02d', $year, $month) > substr($today, 0, 7)) {
                return $this->responder->respond($response, ['code' => 'invalid_period'], 422);
            }

            return $this->responder->respond($response, $this->statistics->month($year, $month));
        }

        return $this->responder->respond($response, ['code' => 'not_found'], 404);
    }

    private static function number(mixed $value, int $min, int $max): ?int
    {
        if (!is_string($value) || preg_match('/^\d{1,4}$/', $value) !== 1) {
            return null;
        }
        $number = (int) $value;

        return $number >= $min && $number <= $max ? $number : null;
    }
}
