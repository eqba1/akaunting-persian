<?php

namespace Modules\InvoiceNumbers\Tests\Support;

use Modules\InvoiceNumbers\Contracts\NumberSource;
use RuntimeException;

/**
 * Test double: returns the given values in order and records every requested range.
 */
class SequenceNumberSource implements NumberSource
{
    /** @var array<int, array{0: int, 1: int}> */
    public array $ranges = [];

    public function __construct(protected array $values)
    {
    }

    public function between(int $min, int $max): int
    {
        $this->ranges[] = [$min, $max];

        if (empty($this->values)) {
            throw new RuntimeException('SequenceNumberSource ran out of values.');
        }

        return (int) array_shift($this->values);
    }
}
