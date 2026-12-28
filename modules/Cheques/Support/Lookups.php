<?php

namespace Modules\Cheques\Support;

use App\Models\Banking\Account;
use Modules\Cheques\Models\BankDetail;

class Lookups
{
    /**
     * Real bank accounts and cash boxes (intermediate cheque accounts are hidden).
     *
     * @param string|null $kind bank | cash | null for both
     */
    public static function accounts(?string $kind = null)
    {
        $kinds = BankDetail::pluck('kind', 'account_id');

        return Account::enabled()
            ->whereNotIn('id', IntermediateAccounts::ids())
            ->orderBy('name')
            ->get()
            ->filter(fn ($account) => ! $kind || ($kinds[$account->id] ?? BankDetail::KIND_BANK) === $kind)
            ->values();
    }

    public static function accountOptions(?string $kind = null): array
    {
        return static::accounts($kind)
            ->mapWithKeys(fn ($account) => [$account->id => $account->name . ' (' . $account->currency_code . ')'])
            ->all();
    }
}
