<?php

namespace App\Reports;

use App\Abstracts\Report;
use App\Models\Banking\Account;
use App\Models\Banking\Transaction;
use App\Utilities\Date;

/**
 * Cash Flow Statement (direct method).
 *
 * Shows the cash that actually moved in each period, reconciling the opening
 * cash balance to the closing one:
 *
 *   Opening cash + Operating + Investing + Financing = Closing cash
 *
 * Akaunting does not classify categories as operating/investing/financing, so
 * every income and expense category is treated as operating unless it has been
 * mapped otherwise in the report settings. Transfers between own accounts are
 * excluded — they move cash around but do not change the total.
 */
class CashFlowStatement extends Report
{
    public $default_name = 'reports.cash_flow_statement';

    public $category = 'general.accounting';

    public $icon = 'sync_alt';

    public $type = 'detail';

    public $chart = false;

    public const OPERATING = 'operating';

    public const INVESTING = 'investing';

    public const FINANCING = 'financing';

    /** Cash on hand at the start of each period. */
    public $opening_cash = [];

    /** Cash on hand at the end of each period. */
    public $closing_cash = [];

    /** Net movement within each period. */
    public $net_cash_flow = [];

    public function setViews()
    {
        parent::setViews();

        $this->views['detail'] = 'reports.cash_flow_statement.detail';
        $this->views['detail.content.header'] = 'reports.cash_flow_statement.content.header';
        $this->views['detail.content.footer'] = 'reports.cash_flow_statement.content.footer';
        $this->views['detail.table.header'] = 'reports.cash_flow_statement.table.header';
        $this->views['detail.table.body'] = 'reports.cash_flow_statement.table.body';
        $this->views['detail.table.row'] = 'reports.cash_flow_statement.table.row';
        $this->views['detail.table.footer'] = 'reports.cash_flow_statement.table.footer';
    }

    public function setTables()
    {
        $this->tables = [
            static::OPERATING => trans('reports.operating_activities'),
            static::INVESTING => trans('reports.investing_activities'),
            static::FINANCING => trans('reports.financing_activities'),
        ];
    }

    public function getFields(): array
    {
        return [
            $this->getPeriodField(),
        ];
    }

    public function setData()
    {
        $period_ranges = $this->getPeriodRanges();

        $this->prepareRows();

        foreach ($period_ranges as $label => [$start, $end]) {
            $this->opening_cash[$label] = $this->getCashBalanceAsOf($start->copy()->subDay()->endOfDay());

            $transactions = Transaction::with('category')
                ->isNotTransfer()
                ->whereBetween('paid_at', [$start->toDateTimeString(), $end->toDateTimeString()])
                ->get();

            foreach ($transactions as $transaction) {
                $activity = $this->getActivityFor($transaction);

                $amount = $transaction->getAmountConvertedToDefault();

                $signed = $transaction->isIncome() ? $amount : -$amount;

                $category_id = $transaction->category_id ?: 0;

                $this->addValue($activity, $category_id, $label, $signed, $transaction);
            }

            $this->net_cash_flow[$label] = array_sum(
                array_map(fn ($table) => $this->footer_totals[$table][$label] ?? 0, array_keys($this->tables))
            );

            $this->closing_cash[$label] = $this->opening_cash[$label] + $this->net_cash_flow[$label];
        }
    }

    protected function prepareRows(): void
    {
        foreach ($this->tables as $table => $name) {
            $this->row_names[$table] = [];
            $this->row_values[$table] = [];

            foreach ($this->dates as $date) {
                $this->footer_totals[$table][$date] = 0;
            }
        }
    }

    protected function addValue(string $table, $id, string $date, float $amount, Transaction $transaction): void
    {
        if (! isset($this->footer_totals[$table][$date])) {
            return;
        }

        if (! isset($this->row_names[$table][$id])) {
            $this->row_names[$table][$id] = $transaction->category?->name
                ?: trans('general.uncategorized');

            foreach ($this->dates as $d) {
                $this->row_values[$table][$id][$d] = 0;
            }
        }

        $this->row_values[$table][$id][$date] += $amount;
        $this->footer_totals[$table][$date] += $amount;
    }

    /**
     * Which activity a transaction belongs to.
     *
     * Akaunting has no operating/investing/financing classification, so this
     * falls back to operating. The mapping is stored on the report so it can be
     * adjusted without touching the category data.
     */
    protected function getActivityFor(Transaction $transaction): string
    {
        $map = (array) $this->getSetting('activity_map', []);

        $category_id = $transaction->category_id;

        if ($category_id && isset($map[$category_id]) && in_array($map[$category_id], array_keys($this->tables), true)) {
            return $map[$category_id];
        }

        return static::OPERATING;
    }

    /**
     * Map each period label to the [start, end] dates it covers.
     */
    protected function getPeriodRanges(): array
    {
        $period = $this->getPeriod();

        [$start, $end] = $this->getStartAndEndDates($this->year);

        $ranges = [];

        $cursor = $start->copy();

        foreach ($this->dates as $label) {
            $next = $this->addPeriod($cursor->copy(), $period);

            $period_end = $next->copy()->subDay()->endOfDay();

            if ($period_end->greaterThan($end)) {
                $period_end = $end->copy();
            }

            $ranges[$label] = [$cursor->copy()->startOfDay(), $period_end];

            $cursor = $next;
        }

        return $ranges;
    }

    /**
     * Total cash across every account at a point in time.
     */
    protected function getCashBalanceAsOf(Date $end): float
    {
        $balance = 0;

        foreach (Account::all() as $account) {
            $balance += $this->convertOpeningBalance($account);
        }

        $transactions = Transaction::where('paid_at', '<=', $end->toDateTimeString())->get();

        foreach ($transactions as $transaction) {
            $amount = $transaction->getAmountConvertedToDefault();

            $balance += $transaction->isIncome() ? $amount : -$amount;
        }

        return (float) $balance;
    }

    protected function convertOpeningBalance(Account $account): float
    {
        $code = $account->currency_code ?: default_currency();

        if ($code === default_currency()) {
            return (float) $account->opening_balance;
        }

        $rate = \App\Models\Setting\Currency::where('code', $code)->value('rate') ?: 1;

        return (float) ($account->opening_balance / $rate);
    }

    public function array(): array
    {
        $data = parent::array();

        $format = fn (array $values) => $this->has_money
            ? array_map(fn ($value) => money($value)->format(), $values)
            : $values;

        $data['opening_cash'] = $format($this->opening_cash);
        $data['net_cash_flow'] = $format($this->net_cash_flow);
        $data['closing_cash'] = $format($this->closing_cash);

        return $data;
    }
}
