<?php

namespace Modules\SmsNotifications\Support;

/**
 * Iranian mobile numbers in the one form sent to the service: 09XXXXXXXXX.
 *
 * Accepts Persian/Arabic digits, spaces, dashes, dots and parentheses, and the
 * +98 / 0098 / 98 prefixes. Anything that is not an Iranian mobile number is null.
 */
class IranianMobile
{
    public static function normalize(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $digits = strtr($value, [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);

        $digits = preg_replace('/[\s\-\.\(\)\x{200C}\x{200F}\x{200E}]+/u', '', trim($digits));

        if (! preg_match('/^\+?\d+$/', $digits)) {
            return null;
        }

        $digits = ltrim($digits, '+');

        if (str_starts_with($digits, '0098')) {
            $digits = '0' . substr($digits, 4);
        } elseif (str_starts_with($digits, '98') && strlen($digits) === 12) {
            $digits = '0' . substr($digits, 2);
        } elseif (str_starts_with($digits, '9') && strlen($digits) === 10) {
            $digits = '0' . $digits;
        }

        return preg_match('/^09\d{9}$/', $digits) ? $digits : null;
    }

    /** For screens and logs: 0912•••4567. */
    public static function mask(string $mobile): string
    {
        return strlen($mobile) === 11 ? substr($mobile, 0, 4) . '•••' . substr($mobile, -4) : '•••';
    }
}
