<?php

namespace App\Reports;

use App\Abstracts\Report;
use App\Models\Banking\Account;
use App\Models\Banking\Transaction;
use App\Models\Document\Document;
use App\Utilities\Date;

/**
 * Balance Sheet.
 *
 * A point-in-time statement: every column shows what the books looked like at
 * the close of that period, not the activity within it.
 *
 * Akaunting has no chart of accounts with asset/liability/equity classes, so
 * the statement is derived from the data that does exist:
 *
 *   Assets      = cash and bank balances + accounts receivable
 *   Liabilities = accounts payable + tax payable
 *   Equity      = opening balance equity + retained earnings
 *
 * These are defined so the accounting equation holds exactly:
 *
 *   Assets - Liabilities
 *     = (opening + receipts - payments) + (invoiced - received)
 *       - (billed - paid) - (tax collected - tax paid)
 *     = opening + net profit
 *     = Equity
 */
class BalanceSheet extends Report
{
    public $default_name = 'reports.balance_sheet';

    public $category = 'general.accounting';

    public $icon = 'account_balance';

    public $type = 'detail';

    public $chart = false;

    /** Total assets per period label. */
    public $total_assets = [];

    /** Total liabilities per period label. */
    public $total_liabilities = [];

    /** Total equity per period label. */
    public $total_equity = [];

    /** Liabilities + equity per period label, for the balance check. */
    public $total_liabilities_and_equity = [];

    public const ASSETS = 'assets';

    public const LIABILITIES = 'liabilities';

    public const EQUITY = 'equity';

    public const RECEIVABLES = 'receivables';

    public const PAYABLES = 'payables';

    public const TAX_PAYABLE = 'tax_payable';

    public const OPENING_BALANCE = 'opening_balance';

    public const RETAINED_EARNINGS = 'retained_earnings';

    public function setViews()
    {
        parent::setViews();

        $this->views['detail'] = 'reports.balance_sheet.detail';
        $this->views['detail.content.header'] = 'reports.balance_sheet.content.header';
        $this->views['detail.content.footer'] = 'reports.balance_sheet.content.footer';
        $this->views['detail.table.header'] = 'reports.balance_sheet.table.header';
        $this->views['detail.table.body'] = 'reports.balance_sheet.table.body';
        $this->views['detail.table.row'] = 'reports.balance_sheet.table.row';
        $this->views['detail.table.footer'] = 'reports.balance_sheet.table.footer';
    }

    public function setTables()
    {
        $this->tables = [
            static::ASSETS      => trans('reports.assets'),
            static::LIABILITIES => trans('reports.liabilities'),
            static::EQUITY      => trans('reports.equity'),
        ];
    }

    /**
     * The balance sheet is grouped by its own fixed line items, not by category.
     */
    public function getFields(): array
    {
        return [
            $this->getPeriodField(),
        ];
    }

    public function setData()
    {
        $period_ends = $this->getPeriodEndDates();

        $accounts = Account::all();

        $this->prepareRows($accounts);

        foreach ($period_ends as $label => $end) {
            $cash = 0;

            foreach ($accounts as $account) {
                $balance = $this->getAccountBalanceAsOf($account, $end);

                $cash += $balance;

                $this->setValue(static::ASSETS, 'account_' . $account->id, $label, $balance);
            }

            $receivables = $this->getOutstandingDocuments(Document::INVOICE_TYPE, $end);
            $payables = $this->getOutstandingDocuments(Document::BILL_TYPE, $end);

            $tax_payable = $this->getTaxPayableAsOf($end);

            $opening_balance = $this->getOpeningBalanceEquity($accounts);
            $retained_earnings = $this->getRetainedEarningsAsOf($end);

            $this->setValue(static::ASSETS, static::RECEIVABLES, $label, $receivables);

            $this->setValue(static::LIABILITIES, static::PAYABLES, $label, $payables);
            $this->setValue(static::LIABILITIES, static::TAX_PAYABLE, $label, $tax_payable);

            $this->setValue(static::EQUITY, static::OPENING_BALANCE, $label, $opening_balance);
            $this->setValue(static::EQUITY, static::RETAINED_EARNINGS, $label, $retained_earnings);

            $this->total_assets[$label] = $cash + $receivables;
            $this->total_liabilities[$label] = $payables + $tax_payable;
            $this->total_equity[$label] = $opening_balance + $retained_earnings;

            $this->total_liabilities_and_equity[$label] = $this->total_liabilities[$label] + $this->total_equity[$label];
        }
    }

    /**
     * Register every line item up front so empty periods still render a row.
     */
    protected function prepareRows($accounts): void
    {
        foreach ($accounts as $account) {
            $this->row_names[static::ASSETS]['account_' . $account->id] = $account->name;
        }

        $this->row_names[static::ASSETS][static::RECEIVABLES] = trans('reports.accounts_receivable');

        $this->row_names[static::LIABILITIES][static::PAYABLES] = trans('reports.accounts_payable');
        $this->row_names[static::LIABILITIES][static::TAX_PAYABLE] = trans('reports.tax_payable');

        $this->row_names[static::EQUITY][static::OPENING_BALANCE] = trans('reports.opening_balance_equity');
        $this->row_names[static::EQUITY][static::RETAINED_EARNINGS] = trans('reports.retained_earnings');

        foreach ($this->tables as $table => $name) {
            foreach ($this->row_names[$table] as $id => $row_name) {
                foreach ($this->dates as $date) {
                    $this->row_values[$table][$id][$date] = 0;
                }
            }

            foreach ($this->dates as $date) {
                $this->footer_totals[$table][$date] = 0;
            }
        }
    }

    protected function setValue(string $table, string $id, string $date, float $amount): void
    {
        if (! isset($this->row_values[$table][$id][$date])) {
            return;
        }

        $this->row_values[$table][$id][$date] = $amount;
        $this->footer_totals[$table][$date] += $amount;
    }

    /**
     * Map each period label to the date its column closes on.
     */
    protected function getPeriodEndDates(): array
    {
        $period = $this->getPeriod();

        [$start, $end] = $this->getStartAndEndDates($this->year);

        $period_ends = [];

        $cursor = $start->copy();

        foreach ($this->dates as $label) {
            $next = $this->addPeriod($cursor->copy(), $period);

            $period_end = $next->copy()->subDay()->endOfDay();

            if ($period_end->greaterThan($end)) {
                $period_end = $end->copy();
            }

            $period_ends[$label] = $period_end;

            $cursor = $next;
        }

        return $period_ends;
    }

    /**
     * Cash held in an account at a point in time.
     *
     * Transfers are included here because they genuinely move cash between
     * accounts; they net to zero across all accounts, so the statement still
     * balances.
     */
    protected function getAccountBalanceAsOf(Account $account, Date $end): float
    {
        $balance = $this->convertToDefaultCurrency(
            $account->opening_balance,
            $account->currency_code,
            $account->currency_rate ?? null
        );

        $transactions = Transaction::where('account_id', $account->id)
            ->where('paid_at', '<=', $end->toDateTimeString())
            ->get();

        foreach ($transactions as $transaction) {
            $amount = $transaction->getAmountConvertedToDefault();

            $balance += $transaction->isIncome() ? $amount : -$amount;
        }

        return (float) $balance;
    }

    /**
     * Invoices or bills issued by the cut-off and not yet settled by it.
     */
    protected function getOutstandingDocuments(string $type, Date $end): float
    {
        $documents = Document::with('totals', 'transactions')
            ->$type()
            ->accrued()
            ->where('issued_at', '<=', $end->toDateTimeString())
            ->get();

        $outstanding = 0;

        foreach ($documents as $document) {
            $total = $document->getAmountConvertedToDefault();

            $paid = 0;

            foreach ($document->transactions as $transaction) {
                if (Date::parse($transaction->paid_at)->greaterThan($end)) {
                    continue;
                }

                $paid += $transaction->getAmountConvertedToDefault();
            }

            $outstanding += ($total - $paid);
        }

        return (float) $outstanding;
    }

    /**
     * Tax charged on sales less tax borne on purchases, as of the cut-off.
     */
    protected function getTaxPayableAsOf(Date $end): float
    {
        $collected = $this->getDocumentTaxAsOf(Document::INVOICE_TYPE, $end);
        $paid = $this->getDocumentTaxAsOf(Document::BILL_TYPE, $end);

        return (float) ($collected - $paid);
    }

    protected function getDocumentTaxAsOf(string $type, Date $end): float
    {
        $documents = Document::with('totals')
            ->$type()
            ->accrued()
            ->where('issued_at', '<=', $end->toDateTimeString())
            ->get();

        $tax = 0;

        foreach ($documents as $document) {
            $with_tax = $document->getAmountConvertedToDefault(false, true);
            $without_tax = $document->getAmountConvertedToDefault(false, false);

            $tax += ($with_tax - $without_tax);
        }

        return (float) $tax;
    }

    /**
     * Equity introduced through account opening balances.
     */
    protected function getOpeningBalanceEquity($accounts): float
    {
        $total = 0;

        foreach ($accounts as $account) {
            $total += $this->convertToDefaultCurrency(
                $account->opening_balance,
                $account->currency_code,
                $account->currency_rate ?? null
            );
        }

        return (float) $total;
    }

    /**
     * Cumulative net profit up to the cut-off, on an accrual basis and net of tax.
     */
    protected function getRetainedEarningsAsOf(Date $end): float
    {
        $earnings = 0;

        // Revenue recognised when invoiced, excluding tax.
        $earnings += $this->sumDocumentsAsOf(Document::INVOICE_TYPE, $end);

        // Costs recognised when billed, excluding tax.
        $earnings -= $this->sumDocumentsAsOf(Document::BILL_TYPE, $end);

        // Income and expenses recorded directly rather than through a document.
        $earnings += $this->sumTransactionsAsOf(Transaction::INCOME_TYPE, $end);
        $earnings -= $this->sumTransactionsAsOf(Transaction::EXPENSE_TYPE, $end);

        return (float) $earnings;
    }

    protected function sumDocumentsAsOf(string $type, Date $end): float
    {
        $documents = Document::with('totals')
            ->$type()
            ->accrued()
            ->where('issued_at', '<=', $end->toDateTimeString())
            ->get();

        $total = 0;

        foreach ($documents as $document) {
            $total += $document->getAmountConvertedToDefault(false, false);
        }

        return (float) $total;
    }

    protected function sumTransactionsAsOf(string $type, Date $end): float
    {
        $transactions = Transaction::$type()
            ->isNotTransfer()
            ->isNotDocument()
            ->where('paid_at', '<=', $end->toDateTimeString())
            ->get();

        $total = 0;

        foreach ($transactions as $transaction) {
            $total += $transaction->getAmountConvertedToDefault();
        }

        return (float) $total;
    }

    protected function convertToDefaultCurrency($amount, ?string $code, $rate): float
    {
        $code = $code ?: default_currency();

        if ($code === default_currency()) {
            return (float) $amount;
        }

        $rate = $rate ?: (\App\Models\Setting\Currency::where('code', $code)->value('rate') ?? 1);

        if (empty($rate)) {
            return (float) $amount;
        }

        return (float) ($amount / $rate);
    }

    public function array(): array
    {
        $data = parent::array();

        $format = fn (array $values) => $this->has_money
            ? array_map(fn ($value) => money($value)->format(), $values)
            : $values;

        $data['total_assets'] = $format($this->total_assets);
        $data['total_liabilities'] = $format($this->total_liabilities);
        $data['total_equity'] = $format($this->total_equity);
        $data['total_liabilities_and_equity'] = $format($this->total_liabilities_and_equity);

        return $data;
    }
}
