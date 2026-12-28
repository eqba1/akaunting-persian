<?php
namespace Tests\Unit\Utilities;

use App\Traits\DateTime;
use App\Utilities\Date;
use PHPUnit\Framework\TestCase;

class ChartPeriodsTest extends TestCase
{
    public function testJalaliBucketsAndTransactionDatesShareBoundaries(): void
    {
        $calendar = new class {
            use DateTime;
            public function usesJalaliCalendar(): bool { return true; }
        };
        $periods = $calendar->getChartPeriods(Date::parse('2026-06-22'), Date::parse('2026-09-22')->endOfDay());
        $this->assertSame(['1405-04', '1405-05', '1405-06'], array_keys($periods));
        $amounts = array_fill_keys(array_keys($periods), 0);
        foreach (['2026-06-22' => 10, '2026-07-01' => 20, '2026-07-22' => 30, '2026-07-23' => 40, '2026-09-22' => 50] as $date => $amount) {
            $amounts[$calendar->getChartPeriodKey(Date::parse($date))] += $amount;
        }
        $this->assertSame([60, 40, 50], array_values($amounts));
        $this->assertCount(1, $calendar->getChartPeriods(Date::parse('2026-06-22'), Date::parse('2026-07-22')));
        $this->assertSame(['1403-12', '1404-01'], array_keys($calendar->getChartPeriods(Date::parse('2025-03-20'), Date::parse('2025-03-21'))));
        $this->assertSame(['1403-04', '1404-01'], array_keys($calendar->getChartPeriods(Date::parse('2025-03-20'), Date::parse('2025-03-21'), 'quarter')));
    }

    public function testGregorianPeriodsRemainAlignedAndDoNotSkipShortMonths(): void
    {
        $calendar = new class {
            use DateTime;
            public function usesJalaliCalendar(): bool { return false; }
        };
        $this->assertSame(['2026-01', '2026-02', '2026-03'], array_keys($calendar->getChartPeriods(Date::parse('2026-01-31'), Date::parse('2026-03-01'))));
    }
}
