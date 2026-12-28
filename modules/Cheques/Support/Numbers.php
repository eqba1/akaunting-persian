<?php

namespace Modules\Cheques\Support;

use Modules\Cheques\Models\Operation;
use Modules\Cheques\Models\Voucher;

class Numbers
{
    public static function nextVoucher(string $type): string
    {
        $prefix = $type === Voucher::RECEIPT ? 'RCV-' : 'PAY-';

        $next = Voucher::withTrashed()->where('type', $type)->count() + 1;

        do {
            $number = $prefix . str_pad((string) $next, 5, '0', STR_PAD_LEFT);
            $next++;
        } while (Voucher::withTrashed()->where('type', $type)->where('number', $number)->exists());

        return $number;
    }

    public static function nextOperation(): string
    {
        $next = Operation::withTrashed()->count() + 1;

        do {
            $number = 'OP-' . str_pad((string) $next, 5, '0', STR_PAD_LEFT);
            $next++;
        } while (Operation::withTrashed()->where('number', $number)->exists());

        return $number;
    }
}
