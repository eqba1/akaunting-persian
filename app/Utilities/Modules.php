<?php

namespace App\Utilities;

use App\Events\Module\PaymentMethodShowing;
use App\Utilities\Date;
use Illuminate\Support\Facades\Cache;

class Modules
{
    /**
     * Payment methods of removed gateways. They only label and validate the transactions that were
     * recorded with them; nobody can choose them.
     */
    public const RETIRED_PAYMENT_METHODS = [
        'paypal-standard' => 'invoice_payments.retired.paypal',
        'iranian-payments.zarinpal' => 'invoice_payments.retired.zarinpal',
    ];

    public static function getPaymentMethods($type = null)
    {
        $contact = true;

        if ($user = user()) {
            $contact = $user->contact;
        }

        // 'all' labels and validates stored records, so it also carries retired methods;
        // customers and staff choose only from their operational lists.
        // 'admin' asks for the operational list whoever is signed in (per-invoice payment options).
        $audience = in_array($type, ['all', 'admin'], true) ? $type : ($contact ? 'customer' : 'admin');

        $cache_key = static::getPaymentMethodsCacheKey($audience);

        $payment_methods = Cache::get($cache_key);

        if (!empty($payment_methods)) {
            return PersianLabels::paymentMethods($payment_methods);
        }

        $list = [];

        $modules = new \stdClass();
        $modules->payment_methods = [];

        // Fire the event to get the list of payment methods
        event(new PaymentMethodShowing($modules));

        foreach ((array) $modules->payment_methods as $method) {
            if (!isset($method['name']) || !isset($method['code'])) {
                continue;
            }

            if (($audience == 'customer') && empty($method['customer'])) {
                continue;
            }

            $list[] = $method;
        }

        static::sortPaymentMethods($list);

        foreach ($list as $method) {
            $payment_methods[$method['code']] = $method['name'];
        }

        if ($audience == 'all') {
            foreach (static::RETIRED_PAYMENT_METHODS as $code => $label) {
                $payment_methods[$code] ??= trans($label);
            }
        }

        Cache::put($cache_key, $payment_methods, Date::now()->addHour(6));

        return PersianLabels::paymentMethods($payment_methods ?: []);
    }

    public static function clearPaymentMethodsCache()
    {
        Cache::forget(static::getPaymentMethodsCacheKey('admin'));
        Cache::forget(static::getPaymentMethodsCacheKey('customer'));
        Cache::forget(static::getPaymentMethodsCacheKey('all'));
    }

    public static function getPaymentMethodsCacheKey($type)
    {
        return 'payment_methods.' . company_id() . '.' . $type;
    }

    protected static function sortPaymentMethods(&$list)
    {
        $sort_order = [];

        foreach ($list as $key => $value) {
            $sort_order[$key] = !empty($value['order']) ? $value['order'] : 0;
        }

        if (empty($sort_order)) {
            return;
        }

        array_multisort($sort_order, SORT_ASC, $list);
    }
}
