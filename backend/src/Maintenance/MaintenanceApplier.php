<?php

declare(strict_types=1);

namespace Gradmesser\Maintenance;

use Closure;
use Gradmesser\Calendar\ReadingDate;
use Gradmesser\Clock\Clock;
use Gradmesser\Database\Timestamp;
use Gradmesser\Deploy\UpdateLock;
use Gradmesser\Repository\MaintenancePlanRepository;
use Gradmesser\Repository\MaintenanceWriteRepository;
use Gradmesser\Repository\ReadingRepository;
use Gradmesser\Repository\SettingsRepository;
use Gradmesser\Repository\TransactionRunner;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Führt genau einen geprüften Plan aus (SPEC 13.8, bin/prod-write): erst sichern,
 * dann alles in einer Transaktion. Gilt der Stand vorher bei einem Datensatz nicht
 * mehr, wird nichts geschrieben.
 */
final class MaintenanceApplier
{
    /**
     * @param Closure(): string $backup legt die Sicherung an und liefert ihren Dateinamen
     * @param Closure(string, string, int): void $notify Plan, Begründung, Anzahl; an den Admin
     */
    public function __construct(
        private readonly MaintenancePlanRepository $plans,
        private readonly ReadingRepository $readings,
        private readonly MaintenanceWriteRepository $writes,
        private readonly SettingsRepository $settings,
        private readonly TransactionRunner $transactions,
        private readonly Clock $clock,
        private readonly UpdateLock $lock,
        private readonly Closure $backup,
        private readonly Closure $notify,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @return array{hash: string, backup: string, changes: int}
     */
    public function apply(string $hash): array
    {
        $plan = $this->plans->find($hash) ?? throw new MaintenanceException("Kein Plan {$hash}.");
        if ($plan['applied_at'] !== null) {
            throw new MaintenanceException("Der Plan {$hash} ist bereits ausgeführt.");
        }
        if ($plan['expires_at'] <= Timestamp::format($this->clock->now())) {
            throw new MaintenanceException("Der Plan {$hash} ist abgelaufen. Bitte neu prüfen.");
        }
        if ($this->lock->isActive()) {
            throw new MaintenanceException('Gerade läuft ein Deployment. Bitte danach erneut ausführen.');
        }
        try {
            $backup = ($this->backup)();
        } catch (Throwable $exception) {
            throw new MaintenanceException('Sicherung schlug fehl: ' . $exception->getMessage()
                . ' Es wurde nichts geschrieben.');
        }
        $this->transactions->run(function () use ($plan): void {
            foreach ($plan['changes'] as $change) {
                $this->write($change, $plan['reason']);
            }
            if (!$this->plans->markApplied($plan['hash'], $this->clock->now())) {
                throw new MaintenanceException("Der Plan {$plan['hash']} ist bereits ausgeführt.");
            }
        });
        $count = count($plan['changes']);
        $this->logger->info('Wartung: Plan ausgeführt', ['plan' => $plan['hash'], 'changes' => $count]);
        ($this->notify)($plan['hash'], $plan['reason'], $count);

        return ['hash' => $plan['hash'], 'backup' => $backup, 'changes' => $count];
    }

    /**
     * @param array<string, mixed> $change
     */
    private function write(array $change, string $reason): void
    {
        $target = (string) $change['target'];
        $written = $change['kind'] === 'setting'
            ? $this->writeSetting($target, $change['before'], $change['after'])
            : $this->writeReading($target, $change, $reason);
        if (!$written) {
            throw new MaintenanceException("{$target} hat sich seit dem Plan geändert. Es wurde nichts geschrieben.");
        }
    }

    private function writeSetting(string $key, mixed $before, mixed $after): bool
    {
        if ($this->settings->get($key) !== $before) {
            return false;
        }
        if (is_string($after)) {
            $this->settings->set($key, $after);
        } else {
            $this->writes->deleteSetting($key);
        }
        // Nur der Name: Der Wert kann eine Mailadresse sein (CLAUDE.md, Kapitel 5).
        $this->logger->info('Wartung: Einstellung geändert', ['key' => $key]);

        return true;
    }

    /**
     * @param array<string, mixed> $change
     */
    private function writeReading(string $date, array $change, string $reason): bool
    {
        $current = $this->readings->findByDate($date);
        $before = is_array($change['before']) ? $change['before'] : null;
        $after = is_array($change['after']) ? $change['after'] : null;
        if ($change['action'] === 'create') {
            if ($current !== null || $after === null) {
                return false;
            }
            $id = $this->writes->insertReading(ReadingDate::fromDate($date), $after);
            $this->writes->recordHistory($id, $date, null, $after, $reason);

            return true;
        }
        if ($current === null || $current->version !== $change['version']) {
            return false;
        }
        $written = $after === null
            ? $this->writes->deleteReading($current->id, $current->version)
            : $this->writes->updateReading($current->id, $current->version, $after);
        if ($written) {
            $this->writes->recordHistory($current->id, $date, $before, $after, $reason);
        }

        return $written;
    }
}
