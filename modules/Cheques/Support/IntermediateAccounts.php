<?php

namespace Modules\Cheques\Support;

use App\Jobs\Banking\CreateAccount;
use App\Models\Banking\Account;
use App\Traits\Jobs;
use Modules\Cheques\Models\IntermediateAccount;

/**
 * A-01: Akaunting has no general ledger, so every intermediate cheque account is a
 * banking account. Balances are summed per account without conversion, therefore one
 * account is kept per role and currency.
 */
class IntermediateAccounts
{
    use Jobs;

    public static function get(string $role, ?string $currency_code = null): Account
    {
        return (new static)->resolve($role, $currency_code ?: default_currency());
    }

    public static function ensureDefaults(): void
    {
        foreach (IntermediateAccount::ROLES as $role) {
            static::get($role);
        }
    }

    /** @return int[] ids of all intermediate accounts, to hide them from pickers */
    public static function ids(): array
    {
        return IntermediateAccount::pluck('account_id')->map(fn ($id) => (int) $id)->all();
    }

    public function resolve(string $role, string $currency_code): Account
    {
        $link = IntermediateAccount::where('role', $role)->where('currency_code', $currency_code)->first();

        if ($link && ($account = Account::find($link->account_id))) {
            return $account;
        }

        $name = trans('cheques::general.intermediate.' . $role);

        if ($currency_code != default_currency()) {
            $name .= ' (' . $currency_code . ')';
        }

        $account = $this->dispatch(new CreateAccount([
            'company_id' => company_id(),
            'type' => 'bank',
            'name' => $name,
            'number' => 'CHQ-' . strtoupper($role) . '-' . $currency_code,
            'currency_code' => $currency_code,
            'opening_balance' => 0,
            'enabled' => 1,
            'default_account' => 0,
            'created_from' => 'cheques::intermediate',
        ]));

        if ($link) {
            $link->update(['account_id' => $account->id]);
        } else {
            IntermediateAccount::create([
                'company_id' => company_id(),
                'role' => $role,
                'currency_code' => $currency_code,
                'account_id' => $account->id,
                'created_from' => 'cheques::intermediate',
            ]);
        }

        return $account;
    }
}
