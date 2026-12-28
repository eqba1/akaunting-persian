<?php

namespace Tests\Feature\Reports;

use App\Models\Common\Report;
use App\Reports\ProfitLoss;
use App\Utilities\Jalali;
use Illuminate\Support\Facades\URL;
use Tests\Feature\FeatureTestCase;

class ProfitLossDrillDownTest extends FeatureTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // The drill-down builds a company-scoped route.
        URL::defaults(['company_id' => $this->company->id]);
    }

    protected function useCalendar(string $calendar): void
    {
        setting()->set('localisation.calendar', $calendar);
        setting()->set('localisation.financial_start', '01-01');
        setting()->set('localisation.financial_denote', 'begins');
        setting()->save();

        Jalali::forget();
    }

    protected function report(string $period): ProfitLoss
    {
        $model = Report::create([
            'company_id'  => $this->company->id,
            'class'       => ProfitLoss::class,
            'name'        => 'P&L',
            'description' => 'test',
            'settings'    => ['group' => 'category', 'period' => $period, 'basis' => 'accrual'],
        ]);

        return new ProfitLoss($model);
    }

    /**
     * Pull the date range out of a drill-down URL.
     */
    protected function rangeFrom(string $url): array
    {
        preg_match('/paid_at>=([0-9-]+) paid_at<=([0-9-]+)/', urldecode($url), $m);

        return [$m[1] ?? null, $m[2] ?? null];
    }

    public function testQuarterlyDrillDownUsesJalaliQuarterBoundaries(): void
    {
        $this->useCalendar(Jalali::JALALI);

        $report = $this->report('quarterly');

        $ranges = [];

        foreach ($report->dates as $label) {
            $ranges[] = $this->rangeFrom($report->getDrillDownUrl($label, 1));
        }

        $this->assertNotEmpty($ranges);

        // The first quarter must begin on Nowruz, not on a Gregorian boundary.
        $this->assertSame('03-21', substr($ranges[0][0], 5), 'Q1 should start at 1 Farvardin');

        // Quarters must be contiguous: each starts the day after the previous ends.
        for ($i = 1; $i < count($ranges); $i++) {
            $expected = date('Y-m-d', strtotime($ranges[$i - 1][1] . ' +1 day'));

            $this->assertSame($expected, $ranges[$i][0], "Gap between quarter {$i} and " . ($i + 1));
        }
    }

    public function testDrillDownRangeMatchesTheLabelledJalaliMonth(): void
    {
        $this->useCalendar(Jalali::JALALI);

        $report = $this->report('monthly');

        foreach ($report->dates as $label) {
            [$start, $end] = $this->rangeFrom($report->getDrillDownUrl($label, 1));

            // The range's own start date must render back to the same label.
            $rendered = Jalali::format(\App\Utilities\Date::parse($start), 'F Y');

            $this->assertStringContainsString(
                explode(' ', $rendered)[0],
                $label,
                "Range starting {$start} does not belong to the column labelled {$label}"
            );

            $this->assertTrue($start < $end, "Range for {$label} is not ordered");
        }
    }

    public function testGregorianDrillDownStillUsesGregorianBoundaries(): void
    {
        $this->useCalendar(Jalali::GREGORIAN);

        $report = $this->report('monthly');

        [$start] = $this->rangeFrom($report->getDrillDownUrl($report->dates[0], 1));

        $this->assertSame('01-01', substr($start, 5), 'Gregorian year should start on 1 January');
    }
}
