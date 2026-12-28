<?php

namespace Tests\Unit\Utilities;

use App\Utilities\Jalali;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class JalaliPeriodTest extends TestCase
{
    /* ---------------------------------------------------------------
     | Building dates from Jalali parts
     |--------------------------------------------------------------- */

    public function testItCreatesAGregorianDateFromJalaliParts(): void
    {
        $this->assertSame('2026-03-21', Jalali::create(1405, 1, 1)->format('Y-m-d'));
        $this->assertSame('2024-03-20', Jalali::create(1403, 1, 1)->format('Y-m-d'));
    }

    public function testItReportsTheJalaliYearOfAGregorianDate(): void
    {
        $this->assertSame(1405, Jalali::yearOf(Carbon::parse('2026-08-27')));
        $this->assertSame(1404, Jalali::yearOf(Carbon::parse('2026-03-20')));
        $this->assertSame(1405, Jalali::yearOf(Carbon::parse('2026-03-21')));
    }

    /* ---------------------------------------------------------------
     | Month arithmetic
     |--------------------------------------------------------------- */

    public function testAddingZeroMonthsReturnsTheSameDate(): void
    {
        // The underlying library throws on a zero offset; the wrapper must not.
        $date = Jalali::create(1405, 1, 1);

        $this->assertSame('2026-03-21', Jalali::addMonths($date, 0)->format('Y-m-d'));
    }

    public function testItStepsThroughJalaliMonthsWithCorrectLengths(): void
    {
        $start = Jalali::create(1404, 1, 1);

        // First six Jalali months have 31 days, next five have 30, last has 29/30.
        $expected = [
            0  => '1404-01-01',
            1  => '1404-02-01',
            6  => '1404-07-01',
            11 => '1404-12-01',
            12 => '1405-01-01',
        ];

        foreach ($expected as $offset => $jalali) {
            $this->assertSame(
                $jalali,
                Jalali::format(Jalali::addMonths($start, $offset), 'Y-m-d'),
                "Offset {$offset} did not land on {$jalali}"
            );
        }
    }

    public function testItClampsWhenTheTargetMonthIsShorter(): void
    {
        // 31 Shahrivar -> Mehr only has 30 days.
        $date = Jalali::create(1403, 6, 31);

        $this->assertSame('1403-07-30', Jalali::format(Jalali::addMonths($date, 1), 'Y-m-d'));
    }

    public function testItHandlesNegativeMonthOffsets(): void
    {
        $date = Jalali::create(1405, 1, 1);

        $this->assertSame('1404-12-01', Jalali::format(Jalali::addMonths($date, -1), 'Y-m-d'));
        $this->assertSame('1404-01-01', Jalali::format(Jalali::addMonths($date, -12), 'Y-m-d'));
    }

    /* ---------------------------------------------------------------
     | Financial year boundaries
     |--------------------------------------------------------------- */

    public function testItFindsTheStartOfTheJalaliYear(): void
    {
        // Any day in 1405 resolves back to 1 Farvardin 1405 = 2026-03-21.
        $this->assertSame('2026-03-21', Jalali::startOfYearFor(Carbon::parse('2026-08-27'))->format('Y-m-d'));
        $this->assertSame('2026-03-21', Jalali::startOfYearFor(Carbon::parse('2026-03-21'))->format('Y-m-d'));

        // The day before Nowruz belongs to the previous Jalali year.
        $this->assertSame('2025-03-21', Jalali::startOfYearFor(Carbon::parse('2026-03-20'))->format('Y-m-d'));
    }

    public function testTheJalaliYearIsExactly365Or366Days(): void
    {
        foreach ([1403, 1404, 1405] as $jy) {
            $start = Jalali::create($jy, 1, 1);
            $next = Jalali::create($jy + 1, 1, 1);

            $days = $start->diffInDays($next);

            $this->assertContains($days, [365, 366], "Jalali year {$jy} had {$days} days");
            $this->assertSame(Jalali::isLeapYear($jy) ? 366 : 365, $days);
        }
    }

    public function testQuartersCoverTheYearWithoutGaps(): void
    {
        $start = Jalali::create(1404, 1, 1);

        // Four Jalali quarters of three months each must land back on Nowruz.
        $this->assertSame(
            '1405-01-01',
            Jalali::format(Jalali::addMonths($start, 12), 'Y-m-d')
        );

        foreach ([0 => '1404-01-01', 3 => '1404-04-01', 6 => '1404-07-01', 9 => '1404-10-01'] as $offset => $expected) {
            $this->assertSame($expected, Jalali::format(Jalali::addMonths($start, $offset), 'Y-m-d'));
        }
    }
}
