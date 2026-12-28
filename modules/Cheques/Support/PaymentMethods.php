<?php

namespace Modules\Cheques\Support;

use App\Utilities\Modules;

class PaymentMethods
{
    public const CHEQUE = 'offline-payments.cheque.9';

    /**
     * Registers "Cheque" as an offline payment method so transactions booked by this
     * module show a meaningful payment method in the core screens.
     */
    public static function ensureCheque(): void
    {
        $methods = json_decode(setting('offline-payments.methods', '[]'), true) ?: [];

        foreach ($methods as $method) {
            if (($method['code'] ?? '') === self::CHEQUE) {
                return;
            }
        }

        $methods[] = [
            'code' => self::CHEQUE,
            'name' => trans('cheques::general.payment_method'),
            'customer' => '0',
            'order' => '9',
            'description' => null,
        ];

        setting()->set('offline-payments.methods', json_encode($methods));
        setting()->save();

        Modules::clearPaymentMethodsCache();
    }

    public static function cheque(): string
    {
        return self::CHEQUE;
    }

    public static function cash(): string
    {
        return setting('default.payment_method', 'offline-payments.cash.1');
    }

    public static function transfer(): string
    {
        $methods = json_decode(setting('offline-payments.methods', '[]'), true) ?: [];

        foreach ($methods as $method) {
            if (str_contains($method['code'] ?? '', 'bank_transfer')) {
                return $method['code'];
            }
        }

        return static::cash();
    }
}
