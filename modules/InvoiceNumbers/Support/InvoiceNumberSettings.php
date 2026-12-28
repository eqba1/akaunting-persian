<?php

namespace Modules\InvoiceNumbers\Support;

use Illuminate\Support\Facades\DB;

/**
 * Company-scoped numbering settings. setting() is bound to the current company.
 */
class InvoiceNumberSettings
{
    public const PREFIX = 'invoice-numbers.';

    public static function current(): self
    {
        return new self();
    }

    public function random(): bool
    {
        return (bool) setting(self::PREFIX . 'random', true);
    }

    public function digits(): int
    {
        $config = config('invoice-numbers.digits');
        $digits = (int) setting(self::PREFIX . 'digits', $config['default']);

        return max($config['min'], min($config['max'], $digits));
    }

    /**
     * The company's modules row decides. The module activator reports every module enabled in console
     * processes (queue workers, the recurring-invoice command), so it cannot be used here.
     */
    public static function moduleEnabledFor(?int $company_id): bool
    {
        if (empty($company_id)) {
            return false;
        }

        return DB::table('modules')
            ->where('company_id', $company_id)
            ->where('alias', 'invoice-numbers')
            ->where('enabled', 1)
            ->exists();
    }

    /** Random invoice numbers are in effect for the current company. */
    public function active(): bool
    {
        return static::moduleEnabledFor(company_id()) && $this->random();
    }
}
