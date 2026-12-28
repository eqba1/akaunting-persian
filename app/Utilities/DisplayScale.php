<?php

namespace App\Utilities;

/** Presentation only: never use scaled values for accounting or exports to APIs. */
class DisplayScale
{
    public const VALUES = [1, 1000, 1000000, 1000000000];

    public static function divisor(): int
    {
        $value = (int) setting('localisation.display_scale', 1);
        return in_array($value, self::VALUES, true) ? $value : 1;
    }

    public static function label(): string
    {
        return trans('display_scale.units.' . self::divisor());
    }

    // The database, APIs and edit forms keep the original currency and precision.
    public static function inToman($currency): bool
    {
        return app()->getLocale() === 'fa-IR' && $currency->getCurrency() === 'IRR';
    }

    /** Tomans in one rial, by the company's own rates (so a figure always agrees with its reports). */
    public static function tomanPerRial(): float
    {
        $toman = (float) config('money.currencies.IRT.rate');
        $rial = (float) config('money.currencies.IRR.rate');

        return $toman > 0 && $rial > 0 ? $toman / $rial : 0.1;
    }

    public static function format($amount, ?string $currency = null): string
    {
        $money = $amount instanceof \Akaunting\Money\Money ? $amount : money($amount, $currency);
        $code = $money->getCurrency()->getCurrency();
        if (app()->getLocale() === 'fa-IR' && in_array($code, ['IRR', 'IRT'], true)) {
            $value = $money->getValue() * ($code === 'IRR' ? self::tomanPerRial() : 1) / self::divisor();
            $number = rtrim(rtrim(number_format($value, 3, '.', ','), '0'), '.');
            $scale = self::divisor() === 1 ? '' : self::label() . ' ';
            return Jalali::toPersianDigits($number) . ' ' . $scale . 'تومان';
        }
        if (self::divisor() === 1) {
            return $money->format();
        }
        $number = number_format($money->getValue() / self::divisor(), 3, '.', ',');
        $number = rtrim(rtrim($number, '0'), '.');
        if (app()->getLocale() === 'fa-IR') {
            $number = Jalali::toPersianDigits($number);
        }
        return $number . ' ' . self::label() . ' ' . $money->getCurrency()->getSymbol();
    }
}
