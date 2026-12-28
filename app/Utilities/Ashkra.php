<?php

namespace App\Utilities;

/**
 * Switches for the Persian (Ashkra) interface. Other languages keep the original layout.
 */
final class Ashkra
{
    public const TZ = 'Asia/Tehran';

    public static function active(): bool
    {
        return app()->getLocale() === 'fa-IR';
    }

    /** Whether the due-date calendar and the read-only phone view (SmsNotifications module) can be used. */
    public static function hasCalendar(): bool
    {
        return self::active()
            && \Illuminate\Support\Facades\Route::has('sms-notifications.compact')
            && module_is_enabled('sms-notifications');
    }

    public static function icon(string $name, int $size = 19): \Illuminate\Support\HtmlString
    {
        return new \Illuminate\Support\HtmlString(AshkraIcons::svg($name, $size));
    }

    /** A formatted amount with its unit set smaller: "۱۲۰,۰۰۰ <small>تومان</small>". */
    public static function money(string $formatted): \Illuminate\Support\HtmlString
    {
        [$number, $unit] = array_pad(explode(' ', trim($formatted), 2), 2, '');

        return new \Illuminate\Support\HtmlString('<bdi>' . e($number) . '</bdi>' . ($unit === '' ? '' : ' <small>' . e($unit) . '</small>'));
    }

    /** "یکشنبه، ۶ دی ۱۴۰۵" */
    public static function today(): string
    {
        return Jalali::format(Date::now(self::TZ), 'l، j F Y', true);
    }

    /** "invoice" or "bill-recurring" as the user reads it ("فاکتور"); unknown types stay as they are. */
    public static function documentName(string $type): string
    {
        $key = 'general.' . \Illuminate\Support\Str::plural(\Illuminate\Support\Str::before($type, '-recurring'));

        return self::active() && \Illuminate\Support\Facades\Lang::has($key) ? trans_choice($key, 1) : $type;
    }

    /** Percent change against the previous period, or null when there is nothing to compare with. */
    public static function change(float $now, float $before): ?float
    {
        return abs($before) < 0.0001 ? null : round(($now - $before) / abs($before) * 100, 1);
    }

    public static function percent(float $value): string
    {
        $number = rtrim(rtrim(number_format(abs($value), 1, '٫', '٬'), '0'), '٫');

        return Jalali::toPersianDigits($number === '' ? '0' : $number) . '٪';
    }
}
