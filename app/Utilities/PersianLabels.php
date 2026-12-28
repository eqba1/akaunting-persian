<?php

namespace App\Utilities;

/** Translate only recognized built-in labels; never rewrite user-entered data. */
class PersianLabels
{
    public static function seeded($value, array $keys)
    {
        if (app()->getLocale() !== 'fa-IR' || ! is_string($value)) {
            return $value;
        }
        foreach ($keys as $key) {
            if (in_array($value, [$key, trans($key, [], 'en-GB'), trans($key, [], 'en-US')], true)) {
                return trans($key);
            }
        }
        return $value;
    }

    public static function paymentMethods(array $methods): array
    {
        foreach ($methods as $code => $name) {
            $methods[$code] = self::seeded($name, ['demo.offline_payments.cash', 'demo.offline_payments.bank']);
        }
        return $methods;
    }

    public static function currency($value, string $code)
    {
        if (app()->getLocale() !== 'fa-IR') {
            return $value;
        }
        $translated = self::seeded($value, ['demo.currencies.irr', 'demo.currencies.irt', 'demo.currencies.usd']);
        if ($translated !== $value) {
            return $translated;
        }
        if ($value !== config('money.currencies.' . $code . '.name')) {
            return $value;
        }
        $bundle = \ResourceBundle::create('fa', 'ICUDATA-curr');
        $currencies = $bundle ? $bundle->get('Currencies') : null;
        $currency = $currencies ? $currencies->get($code) : null;
        return $currency ? $currency->get(1) : $value;
    }
}
