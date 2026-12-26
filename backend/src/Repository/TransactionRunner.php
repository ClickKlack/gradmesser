<?php

declare(strict_types=1);

namespace Gradmesser\Repository;

use PDO;
use Throwable;

/**
 * Führt mehrere Schreibzugriffe als eine Transaktion aus (SPEC 3.2).
 *
 * Wirft der Ablauf eine Ausnahme, wird alles zurückgerollt. Die Fachlogik kennt
 * so weder PDO noch SQL.
 */
final class TransactionRunner
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @template T
     * @param callable(): T $work
     * @return T
     */
    public function run(callable $work): mixed
    {
        $this->pdo->beginTransaction();
        try {
            $result = $work();
            $this->pdo->commit();

            return $result;
        } catch (Throwable $exception) {
            $this->pdo->rollBack();
            throw $exception;
        }
    }
}
