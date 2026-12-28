<?php

namespace Modules\Cheques\Support;

/**
 * Iranian bank identifiers: digit normalisation and check-digit validation.
 * The same rules run in the browser (resources/views/bank_details/edit.blade.php).
 */
class BankRules
{
    /** Persian and Arabic-Indic digits to Latin, without spaces or dashes. */
    public static function digits(?string $value): string
    {
        $value = strtr((string) $value, [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);

        return preg_replace('/[\s\-_]/u', '', $value);
    }

    /** Sheba as IR + 24 digits (the IR prefix is optional on input). */
    public static function sheba(?string $value): string
    {
        $value = strtoupper(static::digits($value));

        return preg_match('/^\d{24}$/', $value) ? 'IR' . $value : $value;
    }

    /** National ID (کد ملی): 10 digits, the last one a check digit. */
    public static function isValidNationalId(string $id): bool
    {
        if (! preg_match('/^\d{10}$/', $id) || preg_match('/^(\d)\1{9}$/', $id)) {
            return false;
        }

        $sum = 0;

        for ($i = 0; $i < 9; $i++) {
            $sum += (int) $id[$i] * (10 - $i);
        }

        $remainder = $sum % 11;
        $check = (int) $id[9];

        return $remainder < 2 ? $check === $remainder : $check === 11 - $remainder;
    }

    /** Sheba (IBAN): IR + 24 digits, ISO 13616 mod-97 check. */
    public static function isValidSheba(string $sheba): bool
    {
        if (! preg_match('/^IR\d{24}$/', $sheba)) {
            return false;
        }

        // Move "IR" + check digits to the end; I = 18, R = 27.
        $numeric = substr($sheba, 4) . '1827' . substr($sheba, 2, 2);

        return bcmod($numeric, '97') === '1';
    }

    /** Bank card: 16 digits, Luhn check. */
    public static function isValidCard(string $card): bool
    {
        if (! preg_match('/^\d{16}$/', $card)) {
            return false;
        }

        $sum = 0;

        for ($i = 0; $i < 16; $i++) {
            $digit = (int) $card[$i];

            if ($i % 2 === 0) {
                $digit *= 2;

                if ($digit > 9) {
                    $digit -= 9;
                }
            }

            $sum += $digit;
        }

        return $sum % 10 === 0;
    }
}
