<?php

namespace Tests\Feature\Localisation;

use App\Traits\DateTime;
use App\Utilities\Date;
use App\Utilities\Jalali;
use Tests\Feature\FeatureTestCase;

class JalaliFinancialPeriodTest extends FeatureTestCase
{
    protected function dateTime(): object
    {
        return new class() {
            use DateTime;
        };
    }

    protected function useCalendar(string $calendar): void
    {
        setting()->set('localisation.calendar', $calendar);
        setting()->set('localisation.financial_start', '01-01');
        setting()->set('localisation.financial_denote', 'begins');
        setting()->save();

        Jalali::forget();
    }

    /* ---------------------------------------------------------------
     | Jalali
     |--------------------------------------------------------------- */

    public function testFinancialYearStartsOnNowruz(): void
    {
        $this->useCalendar(Jalali::JALALI);

        $year = $this->dateTime()->getFinancialYear(1405);

        $this->assertSame('2026-03-21', $year->getStartDate()->format('Y-m-d'));
        $this->assertSame('2027-03-20', $year->getEndDate()->format('Y-m-d'));
    }

    public function testFinancialYearCoversExactlyOneJalaliYear(): void
    {
        $this->useCalendar(Jalali::JALALI);

        foreach ([1403, 1404, 1405] as $jy) {
            $year = $this->dateTime()->getFinancialYear($jy);

            $days = $year->getStartDate()->diffInDays($year->getEndDate()) + 1;

            $this->assertSame(
                Jalali::isLeapYear($jy) ? 366 : 365,
                $days,
                "Financial year {$jy} spanned {$days} days"
            );
        }
    }

    public function testFinancialMonthsUseJalaliMonthLengths(): void
    {
        $this->useCalendar(Jalali::JALALI);

        $months = $this->dateTime()->getFinancialMonths(1404);

        $this->assertCount(12, $months);

        // Farvardin..Shahrivar are 31 days, Mehr..Bahman 30, Esfand 29 in 1404.
        $expected = [31, 31, 31, 31, 31, 31, 30, 30, 30, 30, 30, 29];

        foreach ($months as $i => $month) {
            $days = $month->getStartDate()->diffInDays($month->getEndDate()) + 1;

            $this->assertSame(
                $expected[$i],
                $days,
                'Jalali month ' . ($i + 1) . " spanned {$days} days"
            );
        }

        // Consecutive months must be contiguous, with no gap or overlap.
        for ($i = 1; $i < 12; $i++) {
            $this->assertSame(
                $months[$i - 1]->getEndDate()->copy()->addDay()->format('Y-m-d'),
                $months[$i]->getStartDate()->format('Y-m-d')
            );
        }
    }

    public function testFinancialQuartersAreThreeJalaliMonthsEach(): void
    {
        $this->useCalendar(Jalali::JALALI);

        $quarters = $this->dateTime()->getFinancialQuarters(1404);

        $this->assertCount(4, $quarters);

        $this->assertSame('2025-03-21', $quarters[0]->getStartDate()->format('Y-m-d'));
        $this->assertSame('2025-06-22', $quarters[1]->getStartDate()->format('Y-m-d'));
        $this->assertSame('2025-09-23', $quarters[2]->getStartDate()->format('Y-m-d'));
        $this->assertSame('2025-12-22', $quarters[3]->getStartDate()->format('Y-m-d'));

        $this->assertSame('2026-03-20', $quarters[3]->getEndDate()->format('Y-m-d'));
    }

    public function testPeriodLabelsUsePersianMonthNames(): void
    {
        $this->useCalendar(Jalali::JALALI);
        setting()->set('localisation.persian_digits', false);
        setting()->save();

        $label = $this->dateTime()->getPeriodicDate(Date::parse('2026-08-27'), 'monthly', 1405);

        $this->assertSame('شهریور 1405', $label);
    }

    public function testCompanyDateFormatIsTheSameShapeForBothCalendars(): void
    {
        // The default format no longer differs by calendar, so a user sees the
        // same shape before and after login. What makes it Persian is the month
        // token resolving to a full Jalali month name.
        setting()->forget('localisation.date_format');
        setting()->forget('localisation.date_separator');
        setting()->save();

        $this->useCalendar(Jalali::JALALI);
        $this->assertSame('d M Y', $this->dateTime()->getCompanyDateFormat());

        $this->useCalendar(Jalali::GREGORIAN);
        $this->assertSame('d M Y', $this->dateTime()->getCompanyDateFormat());
    }

    public function testTheDefaultFormatRendersAFullPersianMonthName(): void
    {
        $this->useCalendar(Jalali::JALALI);

        $rendered = Jalali::format(Date::parse('2026-08-27'), 'd M Y');

        $this->assertSame('05 شهریور 1405', $rendered);
        $this->assertStringNotContainsString('Aug', $rendered);
    }

    /* ---------------------------------------------------------------
     | Gregorian regression guard
     |--------------------------------------------------------------- */

    public function testGregorianBehaviourIsUnchanged(): void
    {
        $this->useCalendar(Jalali::GREGORIAN);

        $year = $this->dateTime()->getFinancialYear(2026);

        $this->assertSame('2026-01-01', $year->getStartDate()->format('Y-m-d'));
        $this->assertSame('2026-12-31', $year->getEndDate()->format('Y-m-d'));

        $months = $this->dateTime()->getFinancialMonths(2026);

        $this->assertCount(12, $months);
        $this->assertSame('2026-01-01', $months[0]->getStartDate()->format('Y-m-d'));
        $this->assertSame('2026-02-01', $months[1]->getStartDate()->format('Y-m-d'));

        $this->assertSame('Aug 2026', $this->dateTime()->getPeriodicDate(Date::parse('2026-08-27'), 'monthly', 2026));
    }
}
