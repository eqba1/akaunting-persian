<?php

namespace App\Traits;

use App\Utilities\Date;
use App\Utilities\Jalali;
use Carbon\CarbonPeriod;

trait DateTime
{
    public function getCompanyDateFormat(): string
    {
        $chars = ['dash' => '-', 'slash' => '/', 'dot' => '.', 'comma' => ',', 'space' => ' '];

        // Same shape for both calendars, so the format a user picks reads the
        // same before and after login. On the Jalali calendar the month token
        // resolves to a full Persian name (see Jalali::format).
        $default = 'd M Y';
        $default_separator = 'space';

        $fallback = str_replace(' ', $chars[$default_separator], $default);

        // Make sure it's installed
        if (! config('app.installed') && ! env_is_testing()) {
            return $fallback;
        }

        // Make user is logged in
        if (! user()) {
            return $fallback;
        }

        $date_format = setting('localisation.date_format', $default) ?? $default;

        $char = setting('localisation.date_separator', $default_separator) ?? $default_separator;
        $date_separator = $chars[$char];

        return str_replace(' ', $date_separator, $date_format);
    }

    public function scopeDateFilter($query, string $field)
    {
        [$start, $end] = $this->getStartAndEndDates();

        return $query->whereBetween($field, [$start->toDateTimeString(), $end->toDateTimeString()]);
    }

    public function getStartAndEndDates($year = null): array
    {
        if (request()->filled('start_date') && request()->filled('end_date')) {
            $start = Date::parse(request('start_date'))->startOfDay();
            $end = Date::parse(request('end_date'))->endOfDay();
        } else {
            $financial_year = $this->getFinancialYear($year);

            $start = $financial_year->copy()->getStartDate()->startOfDay();
            $end = $financial_year->copy()->getEndDate()->endOfDay();
        }

        return [$start, $end];
    }

    /**
     * Whether financial periods should be calculated on the Jalali calendar.
     */
    public function usesJalaliCalendar(): bool
    {
        return Jalali::isActive();
    }

    public function getFinancialStart($year = null, $date = null): Date
    {
        if ($this->usesJalaliCalendar()) {
            return $this->getJalaliFinancialStart($year, $date);
        }

        $start_of_year = Date::now()->startOfYear();

        $setting = explode('-', setting('localisation.financial_start'));

        $day = ! empty($setting[0]) ? $setting[0] : $start_of_year->day;
        $month = ! empty($setting[1]) ? $setting[1] : $start_of_year->month;
        $year = $year ?? $start_of_year->year;

        $financial_start = Date::create($year, $month, $day);
        if ((setting('localisation.financial_denote') == 'ends') && ($financial_start->dayOfYear != 1) ||
            $financial_start->greaterThan($date ?? Date::now())
        ) {
            $financial_start->subYear();
        }

        return $financial_start;
    }

    /**
     * Financial year start on the Jalali calendar.
     *
     * The stored `financial_start` setting is a day-month pair; on the Jalali
     * calendar the default 01-01 means 1 Farvardin (Nowruz).
     */
    protected function getJalaliFinancialStart($year = null, $date = null): Date
    {
        $reference = $date ?? Date::now();

        $setting = explode('-', (string) setting('localisation.financial_start'));

        $day = ! empty($setting[0]) ? (int) $setting[0] : 1;
        $month = ! empty($setting[1]) ? (int) $setting[1] : 1;

        $year = $year ?? Jalali::yearOf($reference);

        $financial_start = Jalali::create((int) $year, $month, $day);

        $is_first_day_of_year = ($month === 1 && $day === 1);

        if (((setting('localisation.financial_denote') == 'ends') && ! $is_first_day_of_year)
            || $financial_start->greaterThan($reference)
        ) {
            $financial_start = Jalali::addYears($financial_start, -1);
        }

        return $financial_start;
    }

    /**
     * Step a date forward by one reporting period on the active calendar.
     */
    public function addPeriod(Date $date, string $period): Date
    {
        if (! $this->usesJalaliCalendar()) {
            return match ($period) {
                'weekly'    => $date->addWeek(),
                'quarterly' => $date->addQuarter(),
                'yearly'    => $date->addYear(),
                default     => $date->addMonth(),
            };
        }

        return match ($period) {
            'weekly'    => $date->addWeek(),
            'quarterly' => Jalali::addMonths($date, 3),
            'yearly'    => Jalali::addYears($date, 1),
            default     => Jalali::addMonths($date, 1),
        };
    }

    /**
     * Month (or quarter) labels for a chart axis, on the active calendar.
     *
     * Both the label text and the step between points have to follow the
     * calendar: Jalali months are not a fixed length, so stepping with Carbon
     * would drift and would print Gregorian month names.
     */
    public function getChartPeriodLabels(Date $start, Date $end, string $period = 'month'): array
    {
        $labels = [];
        foreach ($this->getChartPeriods($start, $end, $period) as $key => $date) {
            $labels[$key] = $this->usesJalaliCalendar()
                ? Jalali::format($date, $this->getMonthlyDateFormat(), use_persian_digits())
                : $date->format($this->getMonthlyDateFormat());
        }

        return $labels;
    }

    public function getChartPeriodKey(Date $date, string $period = 'month'): string
    {
        $year = $this->usesJalaliCalendar() ? Jalali::yearOf($date) : $date->year;
        $month = $this->usesJalaliCalendar() ? Jalali::monthOf($date) : $date->month;

        return sprintf('%04d-%02d', $year, $period === 'month' ? $month : intdiv($month - 1, 3) + 1);
    }

    /** Shared calendar boundaries for axis labels and monetary aggregation. */
    public function getChartPeriods(Date $start, Date $end, string $period = 'month'): array
    {
        $jalali = $this->usesJalaliCalendar();
        $cursor = $jalali ? Jalali::startOfMonthFor($start) : $start->copy()->startOfMonth();
        $step = $period === 'month' ? 1 : 3;
        if ($step === 3) {
            $month = $jalali ? Jalali::monthOf($cursor) : $cursor->month;
            $offset = ($month - 1) % 3;
            $cursor = $jalali ? Jalali::addMonths($cursor, -$offset) : $cursor->subMonths($offset);
        }
        $periods = [];
        // A day-based upper bound also covers variable-length Jalali months.
        $limit = $start->diffInDays($end) + 2;
        for ($i = 0; $i < $limit && $cursor <= $end; $i++) {
            $periods[$this->getChartPeriodKey($cursor, $period)] = $cursor->copy();
            $cursor = $jalali ? Jalali::addMonths($cursor, $step) : $cursor->copy()->addMonths($step);
        }

        return $periods;
    }

    public function getFinancialWeek($year = null, $date = null): CarbonPeriod
    {
        $today = Date::today();
        $financial_weeks = $this->getFinancialWeeks($year, $date);

        foreach ($financial_weeks as $week) {
            if ($today->lessThan($week->getStartDate()) || $today->greaterThan($week->getEndDate())) {
                continue;
            }

            $this_week = $week;

            break;
        }

        if (! isset($this_week)) {
            $this_week = $financial_weeks[0];
        }

        return $this_week;
    }

    public function getFinancialMonth($year = null, $date = null): CarbonPeriod
    {
        $today = Date::today();
        $financial_months = $this->getFinancialMonths($year, $date);

        foreach ($financial_months as $month) {
            if ($today->lessThan($month->getStartDate()) || $today->greaterThan($month->getEndDate())) {
                continue;
            }

            $this_month = $month;

            break;
        }

        if (! isset($this_month)) {
            $this_month = $financial_months[0];
        }

        return $this_month;
    }

    public function getFinancialQuarter($year = null, $date = null): CarbonPeriod
    {
        $today = Date::today();
        $financial_quarters = $this->getFinancialQuarters($year, $date);

        foreach ($financial_quarters as $quarter) {
            if ($today->lessThan($quarter->getStartDate()) || $today->greaterThan($quarter->getEndDate())) {
                continue;
            }

            $this_quarter = $quarter;

            break;
        }

        if (! isset($this_quarter)) {
            $this_quarter = $financial_quarters[0];
        }

        return $this_quarter;
    }

    public function getFinancialYear($year = null, $date = null): CarbonPeriod
    {
        $financial_start = $this->getFinancialStart($year, $date);

        $financial_end = $this->usesJalaliCalendar()
            ? Jalali::addYears($financial_start->copy(), 1)
            : $financial_start->copy()->addYear();

        return CarbonPeriod::create($financial_start, $financial_end->subDay()->endOfDay());
    }

    public function getFinancialWeeks($year = null, $date = null): array
    {
        $weeks = [];

        $start = $this->getFinancialStart($year, $date);

        $w = 52;

        if (request()->filled('start_date') && request()->filled('end_date')) {
            $w = Date::parse($start->copy())->diffInWeeks(Date::parse(request('end_date'))) + 1;
        }

        for ($i = 0; $i < $w; $i++) {
            $weeks[] = CarbonPeriod::create($start->copy()->addWeeks($i), $start->copy()->addWeeks($i + 1)->subDay()->endOfDay());
        }

        return $weeks;
    }

    public function getFinancialMonths($year = null, $date = null): array
    {
        $months = [];

        $start = $this->getFinancialStart($year, $date);

        $m = 12;

        if (request()->filled('start_date') && request()->filled('end_date')) {
            $m = Date::parse($start->copy())->diffInMonths(Date::parse(request('end_date'))) + 1;
        }

        for ($i = 0; $i < $m; $i++) {
            if ($this->usesJalaliCalendar()) {
                $month_start = Jalali::addMonths($start->copy(), $i);
                $month_end = Jalali::addMonths($start->copy(), $i + 1);
            } else {
                $month_start = $start->copy()->addMonths($i);
                $month_end = $start->copy()->addMonths($i + 1);
            }

            $months[] = CarbonPeriod::create($month_start, $month_end->subDay()->endOfDay());
        }

        return $months;
    }

    public function getFinancialQuarters($year = null, $date = null): array
    {
        $quarters = [];

        $start = $this->getFinancialStart($year, $date);

        $q = 4;

        /*
            Previously, diffInQuarters was calculated from start_date, which caused errors
            when the financial start value differed from the default value.
            Therefore, this change has been made. Ticket: #8106
         */
        if (request()->filled('start_date') && request()->filled('end_date')) {
            $q = Date::parse($start->copy())->diffInQuarters(Date::parse(request('end_date'))) + 1;
        }

        for ($i = 0; $i < $q; $i++) {
            if ($this->usesJalaliCalendar()) {
                $quarter_start = Jalali::addMonths($start->copy(), $i * 3);
                $quarter_end = Jalali::addMonths($start->copy(), ($i + 1) * 3);
            } else {
                $quarter_start = $start->copy()->addQuarters($i);
                $quarter_end = $start->copy()->addQuarters($i + 1);
            }

            $quarters[] = CarbonPeriod::create($quarter_start, $quarter_end->subDay()->endOfDay());
        }

        return $quarters;
    }

    public function getDatePickerShortcuts(): array
    {
        $today = Date::today();
        $anchor = $this->getFinancialYear()->copy()->getStartDate()->startOfDay();

        // Every shortcut is counted from the financial year start on the active
        // calendar and depends only on today, never on the range being viewed.
        return [
            trans('general.date_range.today') => [
                'start' => $today->toDateString(),
                'end' => $today->toDateString(),
            ],
            trans('general.date_range.this_week') => $this->getPeriodAround($anchor, $today, 'weekly'),
            trans('general.date_range.this_month') => $this->getPeriodAround($anchor, $today, 'monthly'),
            trans('general.date_range.this_quarter') => $this->getPeriodAround($anchor, $today, 'quarterly'),
            trans('general.date_range.this_year') => $this->getPeriodAround($anchor, $today, 'yearly'),
            trans('general.date_range.year_to_date') => [
                'start' => $anchor->toDateString(),
                'end' => $today->toDateString(),
            ],
            trans('general.date_range.previous_week') => $this->getPeriodAround($anchor, $today, 'weekly', -1),
            trans('general.date_range.previous_month') => $this->getPeriodAround($anchor, $today, 'monthly', -1),
            trans('general.date_range.previous_quarter') => $this->getPeriodAround($anchor, $today, 'quarterly', -1),
            trans('general.date_range.previous_year') => $this->getPeriodAround($anchor, $today, 'yearly', -1),
        ];
    }

    /**
     * Start of the n-th period after $anchor (negative n: before it).
     *
     * Always stepped from the anchor itself, so month-length clamping never
     * accumulates from one period to the next.
     */
    protected function getPeriodStart(Date $anchor, string $period, int $n): Date
    {
        if ($period === 'weekly') {
            return $anchor->copy()->addWeeks($n);
        }

        $months = ['monthly' => 1, 'quarterly' => 3, 'yearly' => 12][$period] * $n;

        if ($this->usesJalaliCalendar()) {
            return Jalali::addMonths($anchor->copy(), $months);
        }

        return $anchor->copy()->addMonthsNoOverflow($months);
    }

    /**
     * Bounds of the period containing $date, shifted by $offset periods.
     *
     * @return array{start: string, end: string}
     */
    protected function getPeriodAround(Date $anchor, Date $date, string $period, int $offset = 0): array
    {
        $n = 0;

        // $date lies within one financial year of $anchor: at most 53 weeks.
        while ($n < 60 && $this->getPeriodStart($anchor, $period, $n + 1)->lessThanOrEqualTo($date)) {
            $n++;
        }

        return [
            'start' => $this->getPeriodStart($anchor, $period, $n + $offset)->toDateString(),
            'end' => $this->getPeriodStart($anchor, $period, $n + $offset + 1)->subDay()->toDateString(),
        ];
    }

    public function getDailyDateFormat(): string
    {
        return $this->usesJalaliCalendar() ? 'd F Y' : 'd M Y';
    }

    public function getWeeklyDateFormat(): string
    {
        return $this->usesJalaliCalendar() ? 'W - F Y' : 'W - M Y';
    }

    public function getMonthlyDateFormat(): string
    {
        return $this->usesJalaliCalendar() ? 'F Y' : 'M Y';
    }

    public function getQuarterlyDateFormat(): string
    {
        return $this->usesJalaliCalendar() ? 'F Y' : 'M Y';
    }

    public function getYearlyDateFormat(): string
    {
        return 'Y';
    }

    /**
     * Format a period label on the active calendar.
     */
    public function formatPeriodDate(Date $date, string $format): string
    {
        if ($this->usesJalaliCalendar()) {
            return Jalali::format($date, $format, use_persian_digits());
        }

        return $date->format($format);
    }

    public function getPeriodicDate(Date $date, string $period, string $year): string
    {
        $formatted_date = '';

        switch ($period) {
            case 'yearly':
                $financial_year = $this->getFinancialYear($year, $date);

                if ($date->greaterThanOrEqualTo($financial_year->getStartDate()) && $date->lessThanOrEqualTo($financial_year->getEndDate())) {
                    if (setting('localisation.financial_denote') == 'begins') {
                        $formatted_date = $this->formatPeriodDate($financial_year->copy()->getStartDate(), $this->getYearlyDateFormat());
                    } else {
                        $formatted_date = $this->formatPeriodDate($financial_year->copy()->getEndDate(), $this->getYearlyDateFormat());
                    }
                }

                break;
            case 'quarterly':
                $quarters = $this->getFinancialQuarters($year, $date);

                foreach ($quarters as $quarter) {
                    if ($date->lessThan($quarter->getStartDate()) || $date->greaterThan($quarter->getEndDate())) {
                        continue;
                    }

                    $start = $this->formatPeriodDate($quarter->copy()->getStartDate(), $this->getQuarterlyDateFormat());
                    $end = $this->formatPeriodDate($quarter->copy()->getEndDate(), $this->getQuarterlyDateFormat());

                    $formatted_date = $start . ' - ' . $end;

                    break;
                }

                break;
            case 'weekly':
                $weeks = $this->getFinancialWeeks($year, $date);

                foreach ($weeks as $week) {
                    if ($date->lessThan($week->getStartDate()) || $date->greaterThan($week->getEndDate())) {
                        continue;
                    }

                    $start = $this->formatPeriodDate($week->copy()->getStartDate(), $this->getDailyDateFormat());
                    $end = $this->formatPeriodDate($week->copy()->getEndDate(), $this->getDailyDateFormat());

                    $formatted_date = $start . ' - ' . $end;

                    break;
                }

                break;
            default:
                $formatted_date = $this->formatPeriodDate($date->copy(), $this->getMonthlyDateFormat());

                break;
        }

        return $formatted_date;
    }

    public function getTimezones(): array
    {
        // The list of available timezone groups to use.
        $use_zones = ['Africa', 'America', 'Antarctica', 'Arctic', 'Asia', 'Atlantic', 'Australia', 'Europe', 'Indian', 'Pacific'];

        // Get the list of time zones from the server.
        $zones = \DateTimeZone::listIdentifiers();

        return collect($zones)
                ->mapWithKeys(function ($timezone) use ($use_zones) {
                    if (! in_array(str($timezone)->before('/'), $use_zones)) {
                        return [];
                    }

                    return [$timezone => str($timezone)->after('/')->value()];
                })
                ->groupBy(function ($item, $key) {
                    return str($key)->before('/')->value();
                }, preserveKeys: true)
                ->toArray();
    }

    // @deprecated 3.1
    public function scopeMonthsOfYear($query, string $field)
    {
        return $this->scopeDateFilter($query, $field);
    }
}
