<?php

namespace App\Widgets;

use Akaunting\Apexcharts\Chart;
use App\Abstracts\Widget;
use App\Models\Banking\Transaction;
use App\Traits\Charts;
use App\Traits\Currencies;
use App\Traits\DateTime;
use App\Utilities\Ashkra;
use App\Utilities\Date;
use Balping\JsonRaw\Raw;

class CashFlow extends Widget
{
    use Charts, Currencies, DateTime;

    public $default_name = 'widgets.cash_flow';

    public $default_settings = [
        'width' => '100',
    ];

    public $description = 'widgets.description.cash_flow';

    public $report_class = 'Modules\CashFlowStatement\Reports\CashFlowStatement';

    public $start_date;

    public $end_date;

    public $period;

    public function show()
    {
        $this->setData();

        return $this->view('widgets.cash_flow', $this->data);
    }

    public function setData(): void
    {
        $this->setFilter();

        $income = array_values($this->calculateTotals('income'));
        $expense = array_values($this->calculateTotals('expense'));
        $profit = array_values($this->calculateProfit($income, $expense));

        $chart = new Chart();

        $series = [
            ['name' => trans('general.incoming'), 'data' => $income],
            // Shown on its own, an outgoing bar grows upwards.
            ['name' => trans('general.outgoing'), 'data' => array_map('abs', $expense)],
            ['name' => trans_choice('general.profits', 1), 'data' => $profit],
        ];

        if (Ashkra::active()) {
            $this->setAshkraChart($chart, $series[0]);
        } else {
            $chart->setType('line')
                ->setDefaultLocale($this->getDefaultLocaleOfChart())
                ->setLocales($this->getLocaleTranslationOfChart())
                ->setStacked(true)
                ->setBar(['columnWidth' => '40%'])
                ->setLegendPosition('top')
                ->setYaxisLabels(['formatter' => $this->getChartLabelFormatter('money', 'dashboard-cashflow')])
                ->setLabels(array_values($this->getLabels()))
                ->setColors($this->getColors())
                ->setDataset(trans('general.incoming'), 'column', $income)
                ->setDataset(trans('general.outgoing'), 'column', $expense)
                ->setDataset(trans_choice('general.profits', 1), 'line', $profit);
        }

        $incoming_amount = money(array_sum($income));
        $outgoing_amount = money(abs(array_sum($expense)));
        $profit_amount = money(array_sum($profit));

        $totals = [
            'incoming_exact'        => $incoming_amount->format(),
            'incoming_for_humans'   => \App\Utilities\DisplayScale::format($incoming_amount),
            'outgoing_exact'        => $outgoing_amount->format(),
            'outgoing_for_humans'   => \App\Utilities\DisplayScale::format($outgoing_amount),
            'profit_exact'          => $profit_amount->format(),
            'profit_for_humans'     => \App\Utilities\DisplayScale::format($profit_amount),
        ];

        $this->data = [
            'chart' => $chart,
            'series' => $series,
            'totals' => $totals,
        ];
    }

    /** One rounded series at a time; the totals under the title switch between them. */
    private function setAshkraChart(Chart $chart, array $series): void
    {
        $chart->setType('bar')
            ->setHeight(215)
            ->setToolbar(['show' => false])
            ->setFontFamily('Vazirmatn, sans-serif')
            ->setDefaultLocale($this->getDefaultLocaleOfChart())
            ->setLocales($this->getLocaleTranslationOfChart())
            ->setBar(['columnWidth' => '72%', 'borderRadius' => 8])
            ->setGridBorderColor('#edf1ef')
            ->setStrokeWidth(0)
            ->setFillType('gradient')
            ->setFillGradient(['type' => 'vertical', 'shadeIntensity' => 0, 'opacityFrom' => 1, 'opacityTo' => 0.28, 'stops' => [0, 100]])
            ->setYaxisLabels(['formatter' => $this->getChartLabelFormatter('money', 'dashboard-cashflow')])
            ->setLabels(array_values($this->getLabels()))
            ->setColors([$this->getColors()[0]])
            ->setDataset($series['name'], 'bar', $series['data'])
            ->setOption([
                'chart' => ['keepDirection' => true],
                'xaxis' => [
                    'tickAmount' => count($this->getLabels()) > 12 ? 6 : count($this->getLabels()),
                    'labels' => [
                        'hideOverlappingLabels' => false,
                        'trim' => false,
                        'style' => ['fontSize' => '11px'],
                        // Within one year the month alone is enough.
                        'formatter' => $this->start_date->diffInMonths($this->end_date) < 12
                            ? new Raw("function(value) { return String(value).replace(/\\s+[0-9۰-۹]{4}$/, ''); }")
                            : new Raw('function(value) { return value; }'),
                    ],
                ],
            ]);
    }

    public function setFilter(): void
    {
        $financial_year = $this->getFinancialYear();

        $this->start_date = Date::parse(request('start_date', $financial_year->copy()->getStartDate()->toDateString()))->startOfDay();
        $this->end_date = Date::parse(request('end_date', $financial_year->copy()->getEndDate()->toDateString()))->endOfDay();
        $this->period = request('period', 'month');
    }

    public function getLabels(): array
    {
        return $this->getChartPeriodLabels($this->start_date, $this->end_date, $this->period);
    }

    public function getColors(): array
    {
        if (app()->getLocale() === 'fa-IR') {
            return ['#05885b', '#e38d66', '#244d43'];
        }

        return [
            '#8bb475',
            '#fb7185',
            '#7779A2',
        ];
    }

    private function calculateTotals($type): array
    {
        $totals = array_fill_keys(array_keys($this->getChartPeriods($this->start_date, $this->end_date, $this->period)), 0);

        // Only select the columns the totals loop actually needs (paid_at, type
        // and the currency fields used by getAmountConvertedToDefault) so we don't
        // pull every column of potentially huge transaction sets into memory.
        $query = Transaction::$type()
            ->whereBetween('paid_at', [$this->start_date, $this->end_date])
            ->isNotTransfer()
            ->select(['paid_at', 'amount', 'currency_code', 'currency_rate', 'type']);

        $items = $this->applyFilters($query)->get();

        $this->setTotals($totals, $items);

        return $totals;
    }

    private function setTotals(&$totals, $items): void
    {
        $type = 'income';

        foreach ($items as $item) {
            $type = $item->type;

            $i = $this->getChartPeriodKey(Date::parse($item->paid_at), $this->period);

            if (!isset($totals[$i])) {
                continue;
            }

            $totals[$i] += $item->getAmountConvertedToDefault();
        }

        $precision = currency()->getPrecision();

        foreach ($totals as $key => $value) {
            if ($type == 'expense') {
                $value = -1 * $value;
            }

            $totals[$key] = round($value, $precision);
        }
    }

    private function calculateProfit($incomes, $expenses): array
    {
        $profit = [];

        $precision = currency()->getPrecision();

        foreach ($incomes as $key => $income) {
            $value = $income - abs($expenses[$key]);

            $profit[$key] = round($value, $precision);
        }

        return $profit;
    }
}
