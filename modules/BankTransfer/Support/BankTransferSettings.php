<?php

namespace Modules\BankTransfer\Support;

use App\Utilities\SellerAccounts;

class BankTransferSettings
{
    public const PREFIX = 'bank-transfer.';

    public const METHOD_CODE = 'bank-transfer.card';

    public static function current(): self
    {
        return new self();
    }

    public function name(): string
    {
        return (string) (setting(self::PREFIX . 'name') ?: trans('bank-transfer::general.default_title'));
    }

    public function instructions(): string
    {
        return (string) setting(self::PREFIX . 'instructions', '');
    }

    public function receiptRequired(): bool
    {
        return (bool) setting(self::PREFIX . 'receipt_required', false);
    }

    public function order(): int
    {
        return (int) setting(self::PREFIX . 'order', 2);
    }

    /**
     * Card-to-card has no settings page of its own any more: it is offered whenever a seller account
     * with a card number is marked "show on invoice" (Receipts & Payments > Bank accounts), and each
     * invoice decides whether to offer it (payment options).
     */
    public function usable(?string $currency_code = null): bool
    {
        return ! empty(SellerAccounts::cardAccounts($currency_code));
    }
}
