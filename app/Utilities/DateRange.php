<?php

namespace App\Utilities;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Http\Request;

/**
 * The dashboard date-range contract, kept in one place.
 *
 * A range travels as two Gregorian calendar dates in the query string,
 * `start_date` and `end_date`, both written `Y-m-d`. The picker only displays
 * them in the company calendar. A range is accepted only as a whole: both
 * dates real, start not after end, and no longer than MAX_DAYS. Anything else
 * (one date, text, an impossible day, a reversed or oversized range) is
 * refused rather than partly applied.
 */
class DateRange
{
    public const STATE_DEFAULT = 'default';

    public const STATE_VALID = 'valid';

    public const STATE_INVALID = 'invalid';

    /** Ten years including leap days; also bounds the per-month chart loops. */
    public const MAX_DAYS = 3660;

    public const MIN_YEAR = 1900;

    public const MAX_YEAR = 2199;

    /** Presets offered by the picker, in order. */
    public const PRESETS = ['today', 'this_month', 'this_quarter', 'this_year', 'previous_month', 'previous_year'];

    /**
     * Read the range from the request input (query string or form body).
     *
     * @return array{0: string, 1: ?string, 2: ?string} [state, start, end]
     */
    public static function fromRequest(Request $request): array
    {
        if (! $request->has('start_date') && ! $request->has('end_date')) {
            return [static::STATE_DEFAULT, null, null];
        }

        $start = static::date($request->input('start_date'));
        $end = static::date($request->input('end_date'));

        if ($start === null || $end === null || $start > $end || static::days($start, $end) > static::MAX_DAYS) {
            return [static::STATE_INVALID, null, null];
        }

        return [static::STATE_VALID, $start, $end];
    }

    /**
     * Everything the dashboard picker needs, as plain data for the page.
     *
     * @param  array  $range      ['start', 'end', 'is_default']
     * @param  array  $shortcuts  getDatePickerShortcuts(): label => ['start', 'end']
     */
    public static function picker(array $range, array $shortcuts, string $url): array
    {
        $presets = [];

        foreach (static::PRESETS as $key) {
            $label = trans('general.date_range.' . $key);

            if (isset($shortcuts[$label])) {
                $presets[] = ['key' => $key, 'label' => $label] + $shortcuts[$label];
            }
        }

        $jalali = Jalali::isActive();
        $locale = app()->getLocale();

        return [
            'url' => $url,
            'value' => $range,
            'presets' => $presets,
            'calendar' => $jalali ? 'jalali' : 'gregorian',
            'months' => $jalali
                ? array_values(Jalali::months())
                : array_map(fn ($month) => Date::create(2001, $month, 1)->locale($locale)->translatedFormat('F'), range(1, 12)),
            // 2001-01-07 was a Sunday.
            'weekdays' => array_map(fn ($day) => Date::create(2001, 1, 7 + $day)->locale($locale)->minDayName, range(0, 6)),
            'persian_digits' => (bool) use_persian_digits(),
            'texts' => trans('date_range'),
        ];
    }

    /**
     * A strict `Y-m-d` Gregorian date that exists, or null.
     */
    public static function date($value): ?string
    {
        if (! is_string($value) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts)) {
            return null;
        }

        $year = (int) $parts[1];
        $month = (int) $parts[2];
        $day = (int) $parts[3];

        if ($year < static::MIN_YEAR || $year > static::MAX_YEAR || ! checkdate($month, $day, $year)) {
            return null;
        }

        return $value;
    }

    /**
     * Number of calendar days in the range, both ends included.
     */
    public static function days(string $start, string $end): int
    {
        $utc = new DateTimeZone('UTC');

        return (int) (new DateTimeImmutable($start, $utc))->diff(new DateTimeImmutable($end, $utc))->days + 1;
    }
}
