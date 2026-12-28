<?php

namespace App\Mcp\Tools;

use App\Mcp\Tool;
use App\Mcp\ToolResult;
use App\Models\Banking\Transaction;
use App\Models\Document\Document;
use App\Utilities\Date;

class GetFinancialSummary extends Tool
{
    public function name(): string { return 'get_financial_summary'; }

    public function title(): string { return 'Financial summary'; }

    public function description(): string
    {
        return 'Income, expenses and profit for a period (from recorded payments, transfers excluded), plus the current open and overdue receivables. Amounts are grouped by currency; nothing is converted. The period defaults to the current month.';
    }

    public function group(): string { return 'reports'; }

    public function permission(): ?string { return 'read-reports-income-expense-summary'; }

    public function properties(): array
    {
        return [
            'from' => ['type' => 'string', 'description' => 'YYYY-MM-DD (Gregorian or Jalali); defaults to the first day of this month.'],
            'to' => ['type' => 'string', 'description' => 'YYYY-MM-DD; defaults to today.'],
        ];
    }

    public function rules(): array
    {
        return ['from' => 'nullable|string|max:10', 'to' => 'nullable|string|max:10'];
    }

    public function handle(array $arguments): ToolResult
    {
        $from = $this->date($arguments['from'] ?? null, 'from') ?? Date::today()->startOfMonth()->format('Y-m-d');
        $to = $this->date($arguments['to'] ?? null, 'to') ?? Date::today()->format('Y-m-d');

        $period = fn ($query) => $query->isNotTransfer()->whereBetween('paid_at', [$from . ' 00:00:00', $to . ' 23:59:59']);

        $income = $period(Transaction::income())->selectRaw('currency_code, sum(amount) as total')->groupBy('currency_code')->pluck('total', 'currency_code');
        $expense = $period(Transaction::expense())->selectRaw('currency_code, sum(amount) as total')->groupBy('currency_code')->pluck('total', 'currency_code');

        $currencies = $income->keys()->merge($expense->keys())->unique()->values();

        $by_currency = $currencies->map(fn ($currency) => [
            'currency' => $currency,
            'income' => $this->money($income[$currency] ?? 0, $currency),
            'expense' => $this->money($expense[$currency] ?? 0, $currency),
            'profit' => $this->money(($income[$currency] ?? 0) - ($expense[$currency] ?? 0), $currency),
        ])->all();

        $open = Document::invoice()->whereIn('status', ['sent', 'viewed', 'partial'])->with('transactions')->get();
        $now = Date::now();

        $receivables = $open->groupBy('currency_code')->map(function ($invoices, $currency) use ($now) {
            $balance = fn ($invoice) => max(0, $invoice->amount - $invoice->paid);
            $overdue = $invoices->filter(fn ($invoice) => $invoice->due_at && $invoice->due_at->lt($now));

            return [
                'currency' => $currency,
                'open_invoices' => $invoices->count(),
                'open_amount' => $this->money($invoices->sum($balance), $currency),
                'overdue_invoices' => $overdue->count(),
                'overdue_amount' => $this->money($overdue->sum($balance), $currency),
            ];
        })->values()->all();

        return new ToolResult([
            'period' => ['from' => $this->dateOut($from), 'to' => $this->dateOut($to)],
            'by_currency' => $by_currency,
            'receivables' => $receivables,
        ], 'Read financial summary ' . $from . ' to ' . $to);
    }
}
