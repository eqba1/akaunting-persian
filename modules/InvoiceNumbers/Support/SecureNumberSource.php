<?php

namespace Modules\InvoiceNumbers\Support;

use Modules\InvoiceNumbers\Contracts\NumberSource;

class SecureNumberSource implements NumberSource
{
    public function between(int $min, int $max): int
    {
        return random_int($min, $max);
    }
}
