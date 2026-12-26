<?php

declare(strict_types=1);

namespace Gradmesser\Import;

use Gradmesser\Repository\ReadingRepository;

/**
 * Schreibt einen geprüften Plan in einer Transaktion: ganz oder gar nicht.
 */
final class ImportWriter
{
    public function __construct(private readonly ReadingRepository $repository)
    {
    }

    public function write(ImportPlan $plan): void
    {
        $this->repository->transaction(function () use ($plan): void {
            foreach ($plan->inserts as $reading) {
                $this->repository->insertImported($reading);
            }
            foreach ($plan->updates as $reading) {
                $this->repository->updateImported($reading);
            }
        });
    }
}
