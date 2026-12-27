<?php

declare(strict_types=1);

namespace Gradmesser\Http\Action;

use DateTimeZone;
use Gradmesser\Backup\BackupService;
use Gradmesser\Bootstrap;
use Gradmesser\Build\BuildInfo;
use Gradmesser\Clock\Clock;
use Gradmesser\Config\Config;
use Gradmesser\Database\Migration;
use Gradmesser\Database\Migrator;
use Gradmesser\Deploy\UpdateLock;
use Gradmesser\Http\JsonResponder;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Geschützte Aufrufe für das Deployskript (SPEC 13.7): Stand abfragen,
 * Sicherung auslösen, Migrationen ausführen. Laufen auch im Aktualisierungsmodus.
 */
final class DeployAction
{
    public function __construct(
        private readonly BuildInfo $buildInfo,
        private readonly Config $config,
        private readonly Migrator $migrator,
        private readonly BackupService $backups,
        private readonly UpdateLock $lock,
        private readonly Clock $clock,
        private readonly JsonResponder $responder,
        private readonly LoggerInterface $logger,
    ) {
    }

    /** GET /deploy/state */
    public function state(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return $this->responder->respond($response, [
            ...$this->buildInfo->toArray(),
            'updating' => $this->lock->isActive(),
            'pending_migrations' => self::labels($this->migrator->pending()),
        ]);
    }

    /** POST /deploy/backup */
    public function backup(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $directory = $this->config->backupPath();
        if ($directory === null) {
            return $this->responder->respond($response, ['code' => 'backup_path_missing'], 409);
        }
        try {
            $now = $this->clock->now()->setTimezone(new DateTimeZone(Bootstrap::TIMEZONE));
            $file = $this->backups->createBeforeDeploy($directory, $now);
        } catch (Throwable $exception) {
            $this->logger->error('Sicherung vor dem Deployment fehlgeschlagen: ' . $exception->getMessage());

            return $this->responder->respond($response, ['code' => 'backup_failed'], 500);
        }
        $this->logger->info('Sicherung vor dem Deployment: ' . basename($file));

        return $this->responder->respond($response, ['file' => basename($file)]);
    }

    /** POST /deploy/migrate */
    public function migrate(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        try {
            $applied = self::labels($this->migrator->migrate());
        } catch (Throwable $exception) {
            $this->logger->error('Migration beim Deployment fehlgeschlagen: ' . $exception->getMessage());

            return $this->responder->respond($response, ['code' => 'migration_failed'], 500);
        }
        if ($applied !== []) {
            $this->logger->info('Migrationen beim Deployment: ' . implode(', ', $applied));
        }

        return $this->responder->respond($response, ['applied' => $applied]);
    }

    /**
     * @param list<Migration> $migrations
     * @return list<string>
     */
    private static function labels(array $migrations): array
    {
        return array_map(static fn (Migration $migration): string => $migration->label(), $migrations);
    }
}
