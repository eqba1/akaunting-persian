<?php

namespace Modules\InvoiceNumbers\Support;

use Modules\InvoiceNumbers\Contracts\NumberSource;
use Modules\InvoiceNumbers\Exceptions\NumberSpaceExhausted;

/**
 * Prefix + a random, zero-padded number of exactly $digits digits, skipping numbers that are taken.
 * Bounded: after max_attempts taken draws it stops with a clear error instead of looping.
 */
class RandomNumberGenerator
{
    protected const DEFAULT_MAX_ATTEMPTS = 100;

    protected NumberSource $source;

    public function __construct(?NumberSource $source = null, ?int $max_attempts = null)
    {
        $this->source = $source ?? new SecureNumberSource();
        $this->max_attempts = $max_attempts ?? self::DEFAULT_MAX_ATTEMPTS;
    }

    protected int $max_attempts;

    /**
     * @param  callable(string): bool  $taken
     */
    public function generate(string $prefix, int $digits, callable $taken): string
    {
        $max = (int) str_repeat('9', $digits);

        for ($attempt = 0; $attempt < $this->max_attempts; $attempt++) {
            $number = $prefix . str_pad((string) $this->source->between(0, $max), $digits, '0', STR_PAD_LEFT);

            if (! $taken($number)) {
                return $number;
            }
        }

        throw new NumberSpaceExhausted();
    }
}
