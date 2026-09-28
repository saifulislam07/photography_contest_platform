<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

/**
 * Gap-free counters (order and invoice numbers).
 *
 * One atomic statement both creates the counter row and increments it, taking
 * an exclusive row lock straight away:
 *
 *   INSERT … VALUES (prefix, LAST_INSERT_ID(1))
 *   ON DUPLICATE KEY UPDATE last_number = LAST_INSERT_ID(last_number + 1)
 *
 * (A read-then-update with INSERT IGNORE first takes a shared lock and then an
 * exclusive one, which deadlocks when two transactions do it at once.) The lock
 * is held until the surrounding transaction commits; a rollback gives the number
 * back, so numbers never skip or repeat.
 */
class Sequences
{
    private const TABLES = ['order_sequences', 'invoice_sequences'];

    public function next(string $table, string $prefix): int
    {
        if (! in_array($table, self::TABLES, true)) {
            throw new InvalidArgumentException("Unknown sequence table {$table}.");
        }

        if (DB::transactionLevel() === 0) {
            throw new LogicException('Sequence numbers must be taken inside a database transaction.');
        }

        DB::statement(
            "INSERT INTO `{$table}` (`prefix`, `last_number`) VALUES (?, LAST_INSERT_ID(1))
             ON DUPLICATE KEY UPDATE `last_number` = LAST_INSERT_ID(`last_number` + 1)",
            [$prefix],
        );

        return (int) DB::selectOne('SELECT LAST_INSERT_ID() AS n')->n;
    }
}
