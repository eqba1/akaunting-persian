<?php

namespace Modules\InvoiceNumbers\Contracts;

/**
 * Where random numbers come from. Production uses a cryptographically secure source; tests inject a
 * fixed sequence.
 */
interface NumberSource
{
    /** A number from $min to $max, both included. */
    public function between(int $min, int $max): int;
}
