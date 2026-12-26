<?php

declare(strict_types=1);

namespace Gradmesser\Http\Action;

use Gradmesser\Http\JsonResponder;
use Gradmesser\Statistics\Fields;
use Gradmesser\Statistics\StatisticsService;
use Gradmesser\Statistics\Tables;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * GET /tables/{view}?metric=&statistic=&from=&to=: Zahlentabellen T1 bis T3 (SPEC 7.6, 12).
 */
final class TablesAction
{
    private const VIEWS = ['months', 'days', 'years'];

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
        if (!in_array($args['view'], self::VIEWS, true)) {
            return $this->responder->respond($response, ['code' => 'not_found'], 404);
        }
        $query = $request->getQueryParams();
        $currentYear = (int) substr($this->statistics->today(), 0, 4);
        $metric = $query['metric'] ?? 'current';
        $statistic = $query['statistic'] ?? 'mean';
        $from = self::year($query['from'] ?? null, StatisticsService::FIRST_YEAR, $currentYear);
        $to = self::year($query['to'] ?? null, $currentYear, $currentYear);
        if (
            !in_array($metric, Fields::ALL, true)
            || !in_array($statistic, Tables::STATISTICS, true)
            || $from === null
            || $to === null
            || $from > $to
        ) {
            return $this->responder->respond($response, ['code' => 'invalid_request'], 422);
        }

        return $this->responder->respond(
            $response,
            $this->statistics->table($args['view'], $metric, $statistic, $from, $to),
        );
    }

    /**
     * Jahr aus der Anfrage; fehlt es, gilt der Standard.
     */
    private static function year(mixed $value, int $default, int $currentYear): ?int
    {
        if ($value === null) {
            return $default;
        }
        if (!is_string($value) || preg_match('/^\d{4}$/', $value) !== 1) {
            return null;
        }
        $year = (int) $value;

        return $year >= StatisticsService::FIRST_YEAR && $year <= $currentYear ? $year : null;
    }
}
