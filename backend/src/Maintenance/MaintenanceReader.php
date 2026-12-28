<?php

declare(strict_types=1);

namespace Gradmesser\Maintenance;

use Closure;
use Gradmesser\Backup\BackupCatalog;
use Gradmesser\Build\BuildInfo;
use Gradmesser\Deploy\UpdateLock;
use Gradmesser\Repository\MaintenanceReadRepository;

/**
 * Beantwortet bin/prod-read (SPEC 13.8). Liefert nur JSON-fähige Werte; das
 * Darstellen als Tabelle übernimmt der Rechner, der fragt.
 */
final class MaintenanceReader
{
    /**
     * @param Closure(): list<string> $pendingMigrations
     */
    public function __construct(
        private readonly MaintenanceReadRepository $repository,
        private readonly LogTail $log,
        private readonly BuildInfo $buildInfo,
        private readonly UpdateLock $lock,
        private readonly Closure $pendingMigrations,
        private readonly BackupCatalog $backups,
    ) {
    }

    /**
     * @return array<string, mixed>|list<mixed>
     */
    public function read(ReadRequest $request): array
    {
        [$from, $to, $limit] = [$request->from, $request->to, $request->limit];

        return match ($request->resource) {
            'status' => $this->status(),
            'readings' => $this->repository->readings($from, $to, $limit),
            'history' => $this->repository->history($from, $to, $limit),
            'tasks' => $this->repository->tasks(),
            'deliveries' => $this->repository->deliveries($from, $to, $limit),
            'reminders' => $this->repository->reminders($from, $to, $limit),
            'settings' => $this->repository->settings(),
            'backups' => $this->backups->entries($from, $to, $limit),
            default => $this->log->lines($from, $to, $limit),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function status(): array
    {
        $readings = $this->repository->readingSummary();

        return [
            'version' => $this->buildInfo->version,
            'commit' => $this->buildInfo->commit,
            'build_date' => $this->buildInfo->buildDate->format('Y-m-d'),
            'updating' => $this->lock->isActive(),
            'pending_migrations' => ($this->pendingMigrations)(),
            'readings' => $readings['count'],
            'first_reading' => $readings['first'],
            'last_reading' => $readings['last'],
        ];
    }
}
