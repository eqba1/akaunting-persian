<?php

namespace App\Utilities;

use App\Models\Banking\Account;

/**
 * Seller bank accounts shown to customers on the invoice page.
 *
 * They are managed in Receipts & Payments > Bank accounts (Cheques module): the Akaunting account
 * carries the bank name and account number, its bank details the Sheba, holder name and national ID,
 * and "show on invoice" picks which of them customers see.
 */
class SellerAccounts
{
    /**
     * @return array<int, array{account_id: int, bank_name: ?string, number: ?string, iban: ?string, card_number: ?string, holder_name: ?string, holder_national_id: ?string}>
     */
    public static function forInvoice(?string $currency_code = null): array
    {
        if (! module_is_enabled('cheques')) {
            return [];
        }

        $details = \Modules\Cheques\Models\BankDetail::where('show_on_invoice', true)
            ->where('kind', \Modules\Cheques\Models\BankDetail::KIND_BANK)
            ->get()
            ->keyBy('account_id');

        if ($details->isEmpty()) {
            return [];
        }

        return Account::enabled()
            ->whereIn('id', $details->keys())
            ->when($currency_code !== null, fn ($query) => $query->where('currency_code', $currency_code))
            ->orderBy('name')
            ->get()
            ->map(fn (Account $account) => [
                'account_id' => $account->id,
                'currency_code' => $account->currency_code,
                'bank_name' => $account->bank_name,
                'number' => $account->number,
                'iban' => $details[$account->id]->iban,
                'card_number' => $details[$account->id]->card_number,
                'holder_name' => $details[$account->id]->holder_name,
                'holder_national_id' => $details[$account->id]->holder_national_id,
            ])
            ->values()
            ->all();
    }

    /**
     * Cheque payees: one entry per holder (name and national ID), from the accounts above.
     *
     * @return array<int, array{holder_name: string, holder_national_id: ?string}>
     */
    public static function chequePayees(string $currency_code): array
    {
        $payees = [];

        foreach (static::forInvoice($currency_code) as $account) {
            if (empty($account['holder_name'])) {
                continue;
            }

            $key = $account['holder_name'] . '|' . $account['holder_national_id'];

            $payees[$key] = [
                'holder_name' => $account['holder_name'],
                'holder_national_id' => $account['holder_national_id'],
            ];
        }

        return array_values($payees);
    }

    /** Accounts a card-to-card payment can go to: those with a card number. */
    public static function cardAccounts(?string $currency_code = null): array
    {
        return array_values(array_filter(
            static::forInvoice($currency_code),
            fn ($account) => ! empty($account['card_number'])
        ));
    }

    /** One of the given accounts by its Akaunting account id, or null. */
    public static function find(array $accounts, $account_id): ?array
    {
        foreach ($accounts as $account) {
            if ((int) $account['account_id'] === (int) $account_id) {
                return $account;
            }
        }

        return null;
    }

    /** Accounts a bank transfer can go to: those with an account number or Sheba. */
    public static function transferAccounts(string $currency_code): array
    {
        return array_values(array_filter(
            static::forInvoice($currency_code),
            fn ($account) => ! empty($account['number']) || ! empty($account['iban'])
        ));
    }
}
