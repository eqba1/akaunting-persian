<?php

namespace App\Utilities;

use DateTimeInterface;
use Morilog\Jalali\CalendarUtils;
use Morilog\Jalali\Jalalian;

/**
 * Jalali (Persian/Solar Hijri) calendar support.
 *
 * The database always stores Gregorian dates. This utility is the single
 * conversion seam between what is stored and what an Iranian user sees or
 * types, so enabling the Jalali calendar never touches persisted data.
 */
class Jalali
{
    public const JALALI = 'jalali';

    public const GREGORIAN = 'gregorian';

    public const SETTING_KEY = 'localisation.calendar';

    /**
     * Lowest year we accept as a Jalali year.
     *
     * Modern Jalali years sit around 1300-1500 while Gregorian years sit around
     * 1900-2100, so the two ranges never overlap in practice. This lets us take
     * a date string of either calendar and route it correctly, which keeps
     * already-Gregorian input (imports, API payloads, seeded data) intact.
     */
    public const JALALI_MIN_YEAR = 1000;

    public const JALALI_MAX_YEAR = 1699;

    protected const PERSIAN_DIGITS = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];

    protected const ARABIC_DIGITS = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];

    protected const LATIN_DIGITS = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];

    /**
     * Jalali month names, indexed 1-12.
     */
    public static function months(): array
    {
        return [
            1  => 'فروردین',
            2  => 'اردیبهشت',
            3  => 'خرداد',
            4  => 'تیر',
            5  => 'مرداد',
            6  => 'شهریور',
            7  => 'مهر',
            8  => 'آبان',
            9  => 'آذر',
            10 => 'دی',
            11 => 'بهمن',
            12 => 'اسفند',
        ];
    }

    /**
     * Key used to memoise the active-calendar lookup for the current request.
     */
    protected const ACTIVE_CACHE_KEY = 'jalali.active';

    /**
     * Whether the Jalali calendar is currently in use.
     *
     * This is consulted on every date that is formatted or parsed, so the
     * setting lookup is memoised for the lifetime of the request. Call
     * {@see static::forget()} after changing the setting.
     */
    public static function isActive(): bool
    {
        // Usable outside a booted application (console, unit tests, install).
        if (! function_exists('setting') || ! function_exists('app')) {
            return false;
        }

        try {
            $container = app();

            if ($container->bound(static::ACTIVE_CACHE_KEY)) {
                return (bool) $container->make(static::ACTIVE_CACHE_KEY);
            }

            $active = setting(static::SETTING_KEY, static::GREGORIAN) === static::JALALI;

            $container->instance(static::ACTIVE_CACHE_KEY, $active);

            return $active;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Drop the memoised active-calendar flag.
     */
    public static function forget(): void
    {
        if (! function_exists('app')) {
            return;
        }

        try {
            app()->forgetInstance(static::ACTIVE_CACHE_KEY);
        } catch (\Throwable $e) {
            // Nothing cached; nothing to do.
        }
    }

    /**
     * Format a Gregorian date using the Jalali calendar.
     *
     * Accepts the same format characters as PHP's date().
     */
    public static function format(DateTimeInterface $date, string $format, bool $persian_digits = false): string
    {
        $formatted = CalendarUtils::date(static::expandMonthToken($format), $date->getTimestamp(), $date->getTimezone());

        return $persian_digits ? static::toPersianDigits($formatted) : $formatted;
    }

    /**
     * Render the short-month token (M) as a full month name.
     *
     * Persian month names are not abbreviated the way English ones are, and
     * truncating them to three characters produces words that read as something
     * else entirely (Shahrivar becomes "shahr", meaning "city"), so M is treated
     * as F. Escaped characters are left alone.
     */
    protected static function expandMonthToken(string $format): string
    {
        $out = '';

        for ($i = 0, $length = strlen($format); $i < $length; $i++) {
            $char = $format[$i];

            if ($char === '\\') {
                $out .= $char . ($format[$i + 1] ?? '');
                $i++;

                continue;
            }

            $out .= $char === 'M' ? 'F' : $char;
        }

        return $out;
    }

    /**
     * Convert a date string to a Gregorian date string.
     *
     * A Jalali value is converted; a value that is already Gregorian is passed
     * through unchanged. Returns null when the value cannot be understood, so
     * callers can fall back rather than storing a wrong date.
     */
    public static function toGregorian(?string $value, string $format = 'Y-m-d'): ?string
    {
        $parts = static::split($value);

        if ($parts === null) {
            return null;
        }

        [$year, $month, $day, $time] = $parts;

        if (static::looksJalali($year)) {
            if (! CalendarUtils::isValidateJalaliDate($year, $month, $day)) {
                return null;
            }

            $date = CalendarUtils::toGregorianDate($year, $month, $day);

            $year = (int) $date->format('Y');
            $month = (int) $date->format('m');
            $day = (int) $date->format('d');
        } elseif (! checkdate($month, $day, $year)) {
            return null;
        }

        $carbon = Date::create($year, $month, $day, $time[0], $time[1], $time[2]);

        return $carbon->format($format);
    }

    /**
     * Convert a date string to a Gregorian Date instance.
     */
    public static function toDate(?string $value): ?Date
    {
        $gregorian = static::toGregorian($value, 'Y-m-d H:i:s');

        return $gregorian === null ? null : Date::parse($gregorian);
    }

    /**
     * Number of days in a given Jalali month.
     */
    public static function monthLength(int $year, int $month): int
    {
        return CalendarUtils::jalaliMonthLength($year, $month);
    }

    public static function isLeapYear(int $year): bool
    {
        return CalendarUtils::isLeapJalaliYear($year);
    }

    /* ---------------------------------------------------------------
     | Period arithmetic
     |
     | Jalali months are not a fixed length (31, 31, 31, 31, 31, 31, 30, 30,
     | 30, 30, 30, 29/30), so Gregorian month stepping cannot be reused for
     | financial periods. These helpers keep that arithmetic in one place.
     |--------------------------------------------------------------- */

    /**
     * Build a Gregorian Date from Jalali year/month/day parts.
     */
    public static function create(int $year, int $month, int $day, int $hour = 0, int $minute = 0, int $second = 0): Date
    {
        $gregorian = CalendarUtils::toGregorianDate($year, $month, $day);

        return Date::create(
            (int) $gregorian->format('Y'),
            (int) $gregorian->format('m'),
            (int) $gregorian->format('d'),
            $hour,
            $minute,
            $second
        );
    }

    /**
     * The Jalali year a Gregorian date falls in.
     */
    public static function yearOf(DateTimeInterface $date): int
    {
        return (int) static::format($date, 'Y');
    }

    /**
     * The Jalali month a Gregorian date falls in.
     */
    public static function monthOf(DateTimeInterface $date): int
    {
        return (int) static::format($date, 'm');
    }

    /**
     * Add (or subtract) Jalali months, clamping to the target month's length.
     */
    public static function addMonths(DateTimeInterface $date, int $months): Date
    {
        // The underlying library rejects a zero or negative offset.
        if ($months === 0) {
            return Date::instance($date);
        }

        $jalalian = Jalalian::fromCarbon(Date::instance($date));

        $jalalian = $months > 0
            ? $jalalian->addMonths($months)
            : $jalalian->subMonths(abs($months));

        return Date::instance($jalalian->toCarbon());
    }

    /**
     * Add (or subtract) Jalali years.
     */
    public static function addYears(DateTimeInterface $date, int $years): Date
    {
        return static::addMonths($date, $years * 12);
    }

    /**
     * First day (1 Farvardin) of the Jalali year the given date falls in.
     */
    public static function startOfYearFor(DateTimeInterface $date): Date
    {
        return static::create(static::yearOf($date), 1, 1);
    }

    /**
     * First day of the Jalali month the given date falls in.
     */
    public static function startOfMonthFor(DateTimeInterface $date): Date
    {
        return static::create(static::yearOf($date), static::monthOf($date), 1);
    }

    public static function toPersianDigits(string $value): string
    {
        return str_replace(static::LATIN_DIGITS, static::PERSIAN_DIGITS, $value);
    }

    public static function toLatinDigits(string $value): string
    {
        return str_replace(
            array_merge(static::PERSIAN_DIGITS, static::ARABIC_DIGITS),
            array_merge(static::LATIN_DIGITS, static::LATIN_DIGITS),
            $value
        );
    }

    /**
     * Whether a year number falls in the Jalali range rather than the Gregorian one.
     */
    protected static function looksJalali(int $year): bool
    {
        return $year >= static::JALALI_MIN_YEAR && $year <= static::JALALI_MAX_YEAR;
    }

    /**
     * Break a date string into [year, month, day, [h, i, s]].
     */
    protected static function split(?string $value): ?array
    {
        if ($value === null) {
            return null;
        }

        $value = trim(static::toLatinDigits($value));

        if ($value === '') {
            return null;
        }

        $matched = preg_match(
            '/^(\d{3,4})[\-\/\.](\d{1,2})[\-\/\.](\d{1,2})(?:[\sT]+(\d{1,2}):(\d{1,2})(?::(\d{1,2}))?)?/',
            $value,
            $matches
        );

        if (! $matched) {
            return null;
        }

        return [
            (int) $matches[1],
            (int) $matches[2],
            (int) $matches[3],
            [
                (int) ($matches[4] ?? 0),
                (int) ($matches[5] ?? 0),
                (int) ($matches[6] ?? 0),
            ],
        ];
    }
}
