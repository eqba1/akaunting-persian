<?php

namespace Modules\BankTransfer\Support;

use App\Utilities\Jalali;

/**
 * Normalisation and checksum validation for Iranian bank identifiers.
 *
 *  - Card (شماره کارت): 16 digits, ISO/IEC 7812 Luhn checksum.
 *  - Sheba (شبا): ISO 13616 IBAN, "IR" + 2 check digits + 22 digits (26 characters),
 *    valid when the rearranged number mod 97 equals 1.
 *  - Account number (شماره حساب): there is no nationally published format or checksum;
 *    each bank uses its own. Only what is reliable is enforced: digits, with the common
 *    "-" and "." separators removed, between 6 and 26 digits long.
 */
final class IranianBanking
{
    /** Persian/Arabic-Indic digits → Latin, and strip spaces, dashes and zero-width characters. */
    public static function digits(?string $value): string
    {
        $value = Jalali::toLatinDigits((string) $value);

        return preg_replace('/[\s\-\.\x{200C}\x{200F}\x{200E}_\/]+/u', '', $value) ?? '';
    }

    public static function normalizeCard(?string $value): string
    {
        return self::digits($value);
    }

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

    public static function normalizeSheba(?string $value): string
    {
        $value = strtoupper(self::digits($value));

        // Accept the 24 digits alone, as printed on many cards and statements.
        if (preg_match('/^\d{24}$/', $value)) {
            $value = 'IR' . $value;
        }

        return $value;
    }

    public static function isValidSheba(string $sheba): bool
    {
        if (! preg_match('/^IR\d{24}$/', $sheba)) {
            return false;
        }

        // Move country code and check digits to the end; letters become numbers (I=18, R=27).
        $rearranged = substr($sheba, 4) . '1827' . substr($sheba, 2, 2);

        return self::mod97($rearranged) === 1;
    }

    public static function normalizeAccount(?string $value): string
    {
        return self::digits($value);
    }

    public static function isValidAccount(string $account): bool
    {
        return (bool) preg_match('/^\d{6,26}$/', $account);
    }

    public static function formatCard(string $card): string
    {
        return trim(chunk_split($card, 4, ' '));
    }

    public static function formatSheba(string $sheba): string
    {
        return trim(chunk_split($sheba, 4, ' '));
    }

    /** Remainder of a long decimal string divided by 97, without big-integer support. */
    private static function mod97(string $number): int
    {
        $remainder = 0;

        foreach (str_split($number, 7) as $chunk) {
            $remainder = (int) ($remainder . $chunk) % 97;
        }

        return $remainder;
    }
}
