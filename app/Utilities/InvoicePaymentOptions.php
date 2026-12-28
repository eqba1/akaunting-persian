<?php

namespace App\Utilities;

use App\Models\Document\Document;

/**
 * The ways a customer can pay an invoice, and which of them the admin allowed on it.
 *
 * Every payment method code belongs to one option. documents.payment_options holds the allowed
 * options of an invoice: NULL means the admin has not decided yet (a draft cannot be sent), an
 * empty list is a valid decision (no payment on the customer page). Invoices from before this
 * feature keep NULL and keep offering every method the customer could see before.
 */
class InvoicePaymentOptions
{
    public const RECEIPT = 'receipt';
    public const CHEQUE = 'cheque';
    public const BANK_TRANSFER = 'bank_transfer';
    public const CASH = 'cash';

    /** Methods of unknown modules; never offered to customers. */
    public const OTHER = 'other';

    /** Customer options, in display order on the customer page and in the admin form. */
    public const ALL = [self::RECEIPT, self::CHEQUE, self::BANK_TRANSFER];

    /** Options the customer declares and an admin approves (App\Models\Document\PaymentRequest). */
    public const MANUAL = [self::CHEQUE, self::BANK_TRANSFER];

    /*
     * Cash is not offered to customers: the admin records an expected cash payment on the invoice and
     * approves it once the money is in hand (App\Utilities\PaymentRequests::declareCash()).
     */

    public const ICONS = [
        self::RECEIPT => 'upload_file',
        self::CHEQUE => 'money',
        self::BANK_TRANSFER => 'account_balance',
        self::CASH => 'payments',
    ];

    /** The option a payment method code belongs to. Methods of unknown modules belong to none the customer can use. */
    public static function optionOf(string $code): string
    {
        return match (true) {
            str_starts_with($code, 'bank-transfer.') || $code === 'bank-transfer' => self::RECEIPT,
            str_starts_with($code, 'offline-payments.cheque.') => self::CHEQUE,
            str_starts_with($code, 'offline-payments.bank_transfer.') => self::BANK_TRANSFER,
            str_starts_with($code, 'offline-payments.cash.') => self::CASH,
            str_starts_with($code, 'offline-payments.') => self::CASH,
            default => self::OTHER,
        };
    }

    public static function isManual(string $code): bool
    {
        return in_array(static::optionOf($code), self::MANUAL, true);
    }

    public static function decided(Document $invoice): bool
    {
        return $invoice->payment_options !== null;
    }

    /** @return string[]|null the allowed options, null when not decided */
    public static function allowed(Document $invoice): ?array
    {
        if ($invoice->payment_options === null) {
            return null;
        }

        return array_values(array_intersect(self::ALL, (array) $invoice->payment_options));
    }

    /** A draft invoice cannot be sent (email, mark as sent, share) until its payment options are decided. */
    public static function sendBlocked(Document $invoice): bool
    {
        return $invoice->type === Document::INVOICE_TYPE
            && $invoice->status === 'draft'
            && ! static::decided($invoice);
    }

    /**
     * The payment methods offered to the customer on this invoice, in option order.
     *
     * @return array<string, string> code => name
     */
    public static function methodsFor(Document $invoice): array
    {
        $allowed = static::allowed($invoice);

        // Not decided (older invoices): what the customer could see before this feature.
        $methods = $allowed === null ? Modules::getPaymentMethods() : Modules::getPaymentMethods('admin');

        $options = $allowed ?? self::ALL;

        $methods = array_filter($methods, fn ($code) => in_array(static::optionOf($code), $options, true), ARRAY_FILTER_USE_KEY);

        return static::sort($methods);
    }

    /**
     * Whether the admin left this method's option on the invoice. Availability in the settings is
     * the payment module's own check, with its own message.
     */
    public static function optionAllowed(Document $invoice, string $code): bool
    {
        $allowed = static::allowed($invoice);

        return $allowed === null || in_array(static::optionOf($code), $allowed, true);
    }

    public static function allows(Document $invoice, string $code): bool
    {
        return array_key_exists($code, static::methodsFor($invoice));
    }

    /**
     * @param  array<string, string>  $methods
     * @return array<string, array<string, string>> option => [code => name]
     */
    public static function group(array $methods): array
    {
        $groups = [];

        foreach (self::ALL as $option) {
            foreach ($methods as $code => $name) {
                if (static::optionOf($code) === $option) {
                    $groups[$option][$code] = $name;
                }
            }
        }

        return $groups;
    }

    /**
     * Options that have at least one operational payment method in the company settings.
     *
     * @return string[]
     */
    public static function available(): array
    {
        return array_keys(static::group(Modules::getPaymentMethods('admin')));
    }

    /** The offline method code a cash payment is recorded with. */
    public static function cashMethod(): string
    {
        foreach (array_keys(Modules::getPaymentMethods('admin')) as $code) {
            if (static::optionOf($code) === self::CASH) {
                return $code;
            }
        }

        return 'offline-payments.cash.1';
    }

    /** @param  array<string, string>  $methods */
    protected static function sort(array $methods): array
    {
        $sorted = [];

        foreach (static::group($methods) as $group) {
            $sorted += $group;
        }

        return $sorted;
    }
}
