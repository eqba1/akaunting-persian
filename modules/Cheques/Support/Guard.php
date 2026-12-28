<?php

namespace Modules\Cheques\Support;

/**
 * Transactions and transfers booked by this module may only be removed by the module
 * itself, otherwise the cheque status and the ledger drift apart.
 */
class Guard
{
    protected static int $depth = 0;

    public static function allow(callable $callback)
    {
        static::$depth++;

        try {
            return $callback();
        } finally {
            static::$depth--;
        }
    }

    public static function allowed(): bool
    {
        return static::$depth > 0;
    }
}
