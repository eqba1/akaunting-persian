<?php

namespace Tests\Feature\Common;

use App\Models\Banking\Transaction;
use App\Models\Common\Dashboard;
use App\Utilities\Date;
use App\Utilities\Jalali;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\FeatureTestCase;

/**
 * Dashboard date range: what the server accepts and what it computes.
 *
 * The first tests were written before the Phase 5 fix and reproduce the
 * defects seen in the browser (HTTP 500 for a half range sent by the picker,
 * silently empty results for a reversed range).
 */
class DashboardDateRangeTest extends FeatureTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->useCalendar(Jalali::JALALI);
    }

    protected function tearDown(): void
    {
        Date::setTestNow();

        parent::tearDown();
    }

    protected function useCalendar(string $calendar): void
    {
        setting()->set('localisation.calendar', $calendar);
        setting()->set('localisation.financial_start', '01-01');
        setting()->set('localisation.financial_denote', 'begins');
        setting()->save();

        Jalali::forget();
    }

    public function testChartAmountsUseJalaliMonthsInsteadOfGregorianMonths(): void
    {
        $items = collect([]);
        foreach (['2026-06-22' => 10, '2026-07-01' => 20, '2026-07-22' => 30, '2026-07-23' => 40, '2026-09-22' => 50] as $date => $amount) {
            $items->push(new class($date, $amount) {
                public $type = 'income';
                public function __construct(public $paid_at, public $amount) {}
                public function getAmountConvertedToDefault() { return $this->amount; }
            });
        }
        foreach ([new \App\Widgets\CashFlow(), new \App\Widgets\ProfitLoss()] as $widget) {
            $widget->start_date = Date::parse('2026-06-22');
            $widget->end_date = Date::parse('2026-09-22')->endOfDay();
            $widget->period = 'month';
            $totals = array_fill_keys(array_keys($widget->getChartPeriods($widget->start_date, $widget->end_date)), 0);
            if ($widget instanceof \App\Widgets\CashFlow) {
                $method = new \ReflectionMethod($widget, 'setTotals');
                $method->invokeArgs($widget, [&$totals, $items]);
            } else {
                $totals = $widget->calculateTotals($items, 'paid_at');
            }
            $this->assertEquals([60, 40, 50], array_values($totals));
            $this->assertSame(array_keys($totals), array_keys($widget->getLabels()));
        }
    }

    public static function malformedRanges(): array
    {
        return [
            'text' => [['start_date' => 'abc', 'end_date' => 'xyz']],
            'impossible days' => [['start_date' => '2026-02-30', 'end_date' => '2026-13-01']],
            'end sent as undefined by the picker' => [['start_date' => '2026-03-23', 'end_date' => 'undefined']],
            'only start' => [['start_date' => '2026-03-23']],
            'only end' => [['end_date' => '2026-03-23']],
            'empty values' => [['start_date' => '', 'end_date' => '']],
            'reversed' => [['start_date' => '2026-03-24', 'end_date' => '2026-03-22']],
            'not zero padded' => [['start_date' => '2026-3-2', 'end_date' => '2026-3-4']],
            'with a time' => [['start_date' => '2026-03-22 00:00:00', 'end_date' => '2026-03-24']],
            'Jalali numbers' => [['start_date' => '1405-01-02', 'end_date' => '1405-01-04']],
            'longer than ten years' => [['start_date' => '2000-01-01', 'end_date' => '2026-01-01']],
            'array' => [['start_date' => ['2026-03-22'], 'end_date' => '2026-03-24']],
        ];
    }

    #[DataProvider('malformedRanges')]
    public function testMalformedRangeIsRefusedAsAWhole(array $query): void
    {
        $this->loginAs()
            ->get(route('dashboard', $query))
            ->assertRedirect(route('dashboard'));

        $this->assertFlashLevel('warning');
    }

    /**
     * Amounts are distinct powers of two, so every total names exactly which
     * transactions were counted.
     */
    protected function boundaryTransactions(): void
    {
        $rows = [
            ['2025-03-19 12:00:00', 1000],   // 1403/12/29
            ['2025-03-20 23:59:59', 2000],   // 1403/12/30, last day of a leap Esfand
            ['2025-03-21 00:00:00', 4000],   // 1404/01/01
            ['2025-04-20 18:00:00', 8000],   // 1404/01/31, last day of Farvardin
            ['2025-04-21 00:00:00', 16000],  // 1404/02/01
            ['2026-03-20 23:59:59', 32000],  // 1404/12/29, last day of a common Esfand
            ['2026-03-21 00:00:00', 64000],  // 1405/01/01
        ];

        foreach ($rows as [$paid_at, $amount]) {
            Transaction::factory()->income()->create([
                'paid_at' => $paid_at,
                'amount' => $amount,
            ]);
        }
    }

    public static function jalaliRanges(): array
    {
        return [
            'one day: 1403/12/30' => ['2025-03-20', '2025-03-20', 2000],
            'leap Esfand into Farvardin: 1403/12/30 – 1404/01/01' => ['2025-03-20', '2025-03-21', 6000],
            'whole Farvardin 1404' => ['2025-03-21', '2025-04-20', 12000],
            'month boundary: 1404/01/31 – 1404/02/01' => ['2025-04-20', '2025-04-21', 24000],
            'fiscal year 1404' => ['2025-03-21', '2026-03-20', 60000],
            'year boundary: 1404/12/29 – 1405/01/01' => ['2026-03-20', '2026-03-21', 96000],
            'nothing in range' => ['2025-05-01', '2025-05-31', 0],
        ];
    }

    #[DataProvider('jalaliRanges')]
    public function testValidRangeDrivesTheWidgets(string $start, string $end, int $expected): void
    {
        $this->boundaryTransactions();

        $response = $this->loginAs()
            ->get(route('dashboard', ['start_date' => $start, 'end_date' => $end]))
            ->assertOk();

        $this->assertSame(money($expected)->format(), $this->cashFlowIncoming($response->getContent()));
    }

    public function testDefaultRangeIsTheCurrentJalaliFiscalYear(): void
    {
        Date::setTestNow('2026-09-14 10:00:00');

        $this->boundaryTransactions();

        $response = $this->loginAs()
            ->get(route('dashboard'))
            ->assertOk();

        // Only 1405/01/01 falls in fiscal year 1405.
        $this->assertSame(money(64000)->format(), $this->cashFlowIncoming($response->getContent()));
    }

    public function testShortcutsDoNotDependOnTheSelectedRange(): void
    {
        Date::setTestNow('2026-09-14 10:00:00');

        $without = $this->loginAs()->get(route('dashboard'))->assertOk()->viewData('date_picker_shortcuts');

        $with = $this->loginAs()
            ->get(route('dashboard', ['start_date' => '2026-03-21', 'end_date' => '2026-04-15']))
            ->assertOk()
            ->viewData('date_picker_shortcuts');

        $this->assertSame($without, $with);

        // 2026-09-14 is 1405/06/23: Shahrivar 1405 runs 2026-08-23 – 2026-09-22.
        $this->assertSame(['start' => '2026-08-23', 'end' => '2026-09-22'], $with[trans('general.date_range.this_month')]);
        $this->assertSame(['start' => '2026-03-21', 'end' => '2027-03-20'], $with[trans('general.date_range.this_year')]);
    }

    public function testGregorianCalendarUsesTheSameContract(): void
    {
        $this->useCalendar(Jalali::GREGORIAN);

        $this->boundaryTransactions();

        $this->loginAs()
            ->get(route('dashboard', ['start_date' => '2025-03-19', 'end_date' => '2025-03-21']))
            ->assertOk()
            ->assertSee(money(7000)->format(), false);

        $this->loginAs()
            ->get(route('dashboard', ['start_date' => '2025-03-21', 'end_date' => '2025-03-19']))
            ->assertRedirect(route('dashboard'));
    }

    public function testWidgetDataEndpointRefusesAMalformedRange(): void
    {
        $this->loginAs()
            ->post(route('widgets.getData'), [
                // Fields the endpoint's own form request requires.
                'dashboard_id' => Dashboard::first()->id,
                'name' => 'Cash Flow',
                'class' => 'App\\Widgets\\CashFlow',
                'widget' => 'cashFlow',
                'method' => 'show',
                'start_date' => '2026-03-23',
                'end_date' => 'undefined',
            ])
            ->assertStatus(422)
            ->assertJson(['success' => false, 'message' => trans('date_range.invalid')]);
    }

    protected function cashFlowIncoming(string $html): string
    {
        $this->assertMatchesRegularExpression('/id="tooltip-cashflow-incoming"/', $html);

        preg_match('/id="tooltip-cashflow-incoming"[^>]*>\s*(.*?)\s*<div/s', $html, $match);

        return trim(html_entity_decode($match[1] ?? ''));
    }
}
