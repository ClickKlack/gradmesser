<?php

declare(strict_types=1);

namespace Gradmesser\Http\Action;

use Gradmesser\Http\JsonResponder;
use Gradmesser\Statistics\ReferencePeriod;
use Gradmesser\Statistics\StatisticsService;
use Gradmesser\Statistics\YearComparison;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * GET /statistics/compare-years?years=2026,2025 (A4) und
 * GET /statistics/compare-periods?a=1979-1988&b=2016-2025 (A5).
 */
final class ComparisonAction
{
    public function __construct(
        private readonly StatisticsService $statistics,
        private readonly JsonResponder $responder,
    ) {
    }

    public function years(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $years = $this->parseYears($request->getQueryParams()['years'] ?? null);

        return $years === null
            ? $this->responder->respond($response, ['code' => 'invalid_period'], 422)
            : $this->responder->respond($response, $this->statistics->compareYears($years));
    }

    public function periods(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $query = $request->getQueryParams();
        $a = $this->parsePeriod($query['a'] ?? null);
        $b = $this->parsePeriod($query['b'] ?? null);

        return $a === null || $b === null
            ? $this->responder->respond($response, ['code' => 'invalid_period'], 422)
            : $this->responder->respond($response, $this->statistics->comparePeriods($a, $b));
    }

    /**
     * 2 bis 5 verschiedene Jahre von 1979 bis heute, durch Komma getrennt.
     *
     * @return list<int>|null
     */
    private function parseYears(mixed $value): ?array
    {
        if (!is_string($value) || preg_match('/^\d{4}(,\d{4})*$/', $value) !== 1) {
            return null;
        }
        $years = array_map('intval', explode(',', $value));
        $count = count($years);
        if ($count < YearComparison::MIN_YEARS || $count > YearComparison::MAX_YEARS) {
            return null;
        }
        if (count(array_unique($years)) !== $count) {
            return null;
        }
        foreach ($years as $year) {
            if (!$this->isKnownYear($year)) {
                return null;
            }
        }

        return $years;
    }

    /** Spanne wie „1979-1988“; ein einzelnes Jahr ist auch eine Spanne. */
    private function parsePeriod(mixed $value): ?ReferencePeriod
    {
        if (!is_string($value) || preg_match('/^(\d{4})-(\d{4})$/', $value, $match) !== 1) {
            return null;
        }
        [$start, $end] = [(int) $match[1], (int) $match[2]];

        return $start <= $end && $this->isKnownYear($start) && $this->isKnownYear($end)
            ? new ReferencePeriod($start, $end)
            : null;
    }

    private function isKnownYear(int $year): bool
    {
        return $year >= StatisticsService::FIRST_YEAR && $year <= (int) substr($this->statistics->today(), 0, 4);
    }
}
