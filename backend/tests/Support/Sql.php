<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Support;

use PDO;
use PDOStatement;
use RuntimeException;

/**
 * Abfragen in Tests mit eindeutigem Rückgabetyp statt PDOStatement|false.
 */
final class Sql
{
    public static function query(PDO $pdo, string $sql): PDOStatement
    {
        $statement = $pdo->query($sql);
        if ($statement === false) {
            throw new RuntimeException('Abfrage fehlgeschlagen: ' . $sql);
        }

        return $statement;
    }
}
