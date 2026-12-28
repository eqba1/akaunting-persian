<?php

namespace App\Utilities;

use App\Models\Banking\Transaction;
use App\Traits\Currencies;
use DateTimeInterface;

/**
 * Income, expense and expense categories of one Jalali month, in the default currency.
 * Transfers between the company's own accounts are left out, as in the cash flow widget.
 */
class MonthlyCash
{
    use Currencies;

    /**
     * @return array{income: float, expense: float, net: float, categories: array<string, float>, start: Date}
     */
    public function of(DateTimeInterface $day): array
    {
        $start = Jalali::startOfMonthFor($day)->startOfDay();
        $end = Jalali::addMonths($start, 1)->startOfDay();

        $income = $this->sum(Transaction::income(), $start, $end);
        $categories = $this->sum(Transaction::expense(), $start, $end);

        arsort($categories);

        $income = array_sum($income);
        $expense = array_sum($categories);

        return [
            'income' => $income,
            'expense' => $expense,
            'net' => $income - $expense,
            'categories' => $categories,
            'start' => $start,
        ];
    }

    /**
     * Grouped in SQL, so a busy month does not load every transaction.
     *
     * @return array<string, float> category name => amount
     */
    protected function sum($query, $start, $end): array
    {
        $rows = $query->isNotTransfer()
            ->where('paid_at', '>=', $start->toDateTimeString())
            ->where('paid_at', '<', $end->toDateTimeString())
            ->selectRaw('category_id, currency_code, currency_rate, SUM(amount) as total')
            ->groupBy('category_id', 'currency_code', 'currency_rate')
            ->reorder()
            ->with('category')
            ->get();

        $totals = [];

        foreach ($rows as $row) {
            $name = (string) ($row->category?->name ?: trans('general.na'));

            $totals[$name] = ($totals[$name] ?? 0)
                + (float) $this->convertToDefault((float) $row->total, $row->currency_code, $row->currency_rate);
        }

        return $totals;
    }
}
