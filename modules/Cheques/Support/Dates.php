<?php

namespace Modules\Cheques\Support;

use App\Utilities\Jalali;
use Illuminate\Support\Arr;

/**
 * The module's forms use a Jalali date picker; dates are turned into Gregorian
 * here, before validation, so the database stays Gregorian.
 */
class Dates
{
    /**
     * Jalali (or Persian-digit) date string to Gregorian; anything else is returned as is.
     */
    public static function toGregorian($value)
    {
        if (! is_string($value) || trim($value) === '') {
            return $value;
        }

        $format = strlen(trim(Jalali::toLatinDigits($value))) > 10 ? 'Y-m-d H:i:s' : 'Y-m-d';

        return Jalali::toGregorian($value, $format) ?? $value;
    }

    /**
     * Convert the given fields of an input array; supports "rows.*.field".
     */
    public static function convert(array $input, array $fields): array
    {
        foreach ($fields as $field) {
            if (! str_contains($field, '.*.')) {
                if (Arr::has($input, $field)) {
                    Arr::set($input, $field, static::toGregorian(Arr::get($input, $field)));
                }

                continue;
            }

            [$rows, $key] = explode('.*.', $field, 2);

            if (! is_array($input[$rows] ?? null)) {
                continue;
            }

            foreach ($input[$rows] as $i => $row) {
                if (is_array($row) && isset($row[$key])) {
                    $input[$rows][$i][$key] = static::toGregorian($row[$key]);
                }
            }
        }

        return $input;
    }
}
