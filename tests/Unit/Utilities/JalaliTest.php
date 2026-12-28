<?php

namespace Tests\Unit\Utilities;

use App\Utilities\Jalali;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class JalaliTest extends TestCase
{
    /* ---------------------------------------------------------------
     | Gregorian -> Jalali
     |--------------------------------------------------------------- */

    public function testItConvertsNowruzToTheFirstOfFarvardin(): void
    {
        // Nowruz falls on different Gregorian days; each of these is 1 Farvardin.
        $this->assertSame('1400-01-01', Jalali::format(Carbon::parse('2021-03-21'), 'Y-m-d'));
        $this->assertSame('1403-01-01', Jalali::format(Carbon::parse('2024-03-20'), 'Y-m-d'));
        $this->assertSame('1405-01-01', Jalali::format(Carbon::parse('2026-03-21'), 'Y-m-d'));
    }

    public function testItConvertsAnArbitraryDate(): void
    {
        $this->assertSame('1405-06-05', Jalali::format(Carbon::parse('2026-08-27'), 'Y-m-d'));
        $this->assertSame('1403-10-12', Jalali::format(Carbon::parse('2025-01-01'), 'Y-m-d'));
    }

    public function testItFormatsPersianMonthNames(): void
    {
        $this->assertSame('فروردین', Jalali::format(Carbon::parse('2026-03-21'), 'F'));
        $this->assertSame('شهریور', Jalali::format(Carbon::parse('2026-08-27'), 'F'));
        $this->assertSame('دی', Jalali::format(Carbon::parse('2025-01-01'), 'F'));
    }

    public function testItNeverAbbreviatesPersianMonthNames(): void
    {
        // Truncating Persian month names produces different words entirely --
        // Shahrivar would become "shahr" (city) -- so M must render in full.
        $date = Carbon::parse('2026-08-27');

        $this->assertSame('شهریور', Jalali::format($date, 'M'));
        $this->assertSame(Jalali::format($date, 'F'), Jalali::format($date, 'M'));
        $this->assertSame('05 شهریور 1405', Jalali::format($date, 'd M Y'));
    }

    public function testItDoesNotExpandAnEscapedMonthToken(): void
    {
        $date = Carbon::parse('2026-08-27');

        // The underlying calendar library does not honour backslash escapes, so
        // an escaped token still renders as a date part rather than a literal.
        // What matters here is that our own M -> F expansion skips it, leaving
        // the library's own (short) output rather than compounding the problem.
        $this->assertStringNotContainsString('شهریور', Jalali::format($date, '\\M Y'));
        $this->assertStringContainsString('1405', Jalali::format($date, '\\M Y'));
    }

    /* ---------------------------------------------------------------
     | Jalali -> Gregorian
     |--------------------------------------------------------------- */

    public function testItParsesAJalaliDateIntoGregorian(): void
    {
        $this->assertSame('2026-03-21', Jalali::toGregorian('1405-01-01'));
        $this->assertSame('2026-08-27', Jalali::toGregorian('1405-06-05'));
        $this->assertSame('2021-03-21', Jalali::toGregorian('1400/01/01'));
    }

    public function testItParsesPersianDigits(): void
    {
        $this->assertSame('2026-08-27', Jalali::toGregorian('۱۴۰۵-۰۶-۰۵'));
        $this->assertSame('2026-08-27', Jalali::toGregorian('۱۴۰۵/۰۶/۰۵'));
    }

    /* ---------------------------------------------------------------
     | Data-compatibility guards: Gregorian input must pass through
     |--------------------------------------------------------------- */

    public function testItLeavesGregorianDatesUntouched(): void
    {
        // A value that is already Gregorian must never be re-interpreted as Jalali.
        $this->assertSame('2026-08-27', Jalali::toGregorian('2026-08-27'));
        $this->assertSame('1999-12-31', Jalali::toGregorian('1999-12-31'));
    }

    public function testItPreservesTimePortion(): void
    {
        $this->assertSame('2026-08-27 14:30:00', Jalali::toGregorian('1405-06-05 14:30:00', 'Y-m-d H:i:s'));
    }

    public function testItReturnsNullForEmptyInput(): void
    {
        $this->assertNull(Jalali::toGregorian(null));
        $this->assertNull(Jalali::toGregorian(''));
    }

    public function testItReturnsNullForUnparseableInput(): void
    {
        $this->assertNull(Jalali::toGregorian('not-a-date'));
    }

    /* ---------------------------------------------------------------
     | Round trip
     |--------------------------------------------------------------- */

    public function testItRoundTripsEveryDayAcrossALeapAndNonLeapYear(): void
    {
        // 1403 is a leap Jalali year (Esfand has 30 days), 1404 is not (29 days).
        foreach ([1403, 1404] as $jy) {
            for ($jm = 1; $jm <= 12; $jm++) {
                $length = Jalali::monthLength($jy, $jm);

                for ($jd = 1; $jd <= $length; $jd++) {
                    $jalali = sprintf('%04d-%02d-%02d', $jy, $jm, $jd);

                    $gregorian = Jalali::toGregorian($jalali);
                    $back = Jalali::format(Carbon::parse($gregorian), 'Y-m-d');

                    $this->assertSame($jalali, $back, "Round trip failed for {$jalali}");
                }
            }
        }
    }

    public function testItKnowsLeapYears(): void
    {
        $this->assertSame(30, Jalali::monthLength(1403, 12));
        $this->assertSame(29, Jalali::monthLength(1404, 12));
        $this->assertSame(31, Jalali::monthLength(1404, 1));
        $this->assertSame(30, Jalali::monthLength(1404, 7));
    }

    /* ---------------------------------------------------------------
     | Digits
     |--------------------------------------------------------------- */

    public function testItConvertsDigitsBothWays(): void
    {
        $this->assertSame('۱۴۰۵/۰۶/۰۵', Jalali::toPersianDigits('1405/06/05'));
        $this->assertSame('1405/06/05', Jalali::toLatinDigits('۱۴۰۵/۰۶/۰۵'));
        // Arabic-Indic digits are also normalised.
        $this->assertSame('1405', Jalali::toLatinDigits('١٤٠٥'));
    }
}
