<?php

declare(strict_types=1);

namespace DRESearch\Test\Support;

use Doctrine\DBAL\Connection;

/**
 * An in-memory SQLite connection that reads the two MySQL-only shapes the
 * popular-search decisions and the search cache write: an
 * `INSERT … ON DUPLICATE KEY UPDATE` that replaces every column (SQLite's
 * `INSERT OR REPLACE`) and a `DELETE … LIMIT n` (SQLite builds lack it by
 * default). Use it as DriverManager's `wrapperClass`.
 */
final class SqliteMysqlConnection extends Connection
{
    /** @param array<int|string,mixed> $params */
    public function executeStatement($sql, array $params = [], array $types = [])
    {
        $sql = (string) $sql;
        if (str_contains($sql, ' ON DUPLICATE KEY UPDATE ')) {
            $sql = (string) preg_replace('/^INSERT INTO /', 'INSERT OR REPLACE INTO ', strstr($sql, ' ON DUPLICATE KEY UPDATE ', true) ?: $sql);
        }
        if (str_starts_with($sql, 'DELETE ')) {
            $sql = (string) preg_replace('/ LIMIT \d+$/', '', $sql);
        }
        return parent::executeStatement($sql, $params, $types);
    }
}
