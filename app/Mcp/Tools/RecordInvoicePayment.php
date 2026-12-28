<?php

namespace App\Mcp\Tools;

use App\Jobs\Banking\CreateBankingDocumentTransaction;
use App\Mcp\Tool;
use App\Mcp\ToolRejected;
use App\Mcp\ToolResult;
use App\Models\Banking\Account;
use App\Models\Banking\Transaction;
use App\Traits\Transactions;
use App\Utilities\Modules;

class RecordInvoicePayment extends Tool
{
    use Transactions;

    public function name(): string { return 'record_invoice_payment'; }

    public function title(): string { return 'Record invoice payment'; }

    public function description(): string
    {
        return 'Records a payment received for an invoice. Without an amount the whole remaining balance is recorded. The amount cannot exceed the balance. Account and payment method default to the company defaults (see list_reference_data).';
    }

    public function group(): string { return 'payments'; }

    public function scope(): string { return static::WRITE; }

    public function permission(): ?string { return 'update-sales-invoices'; }

    public function required(): array { return ['invoice_id']; }

    public function properties(): array
    {
        return [
            'invoice_id' => ['type' => 'integer'],
            'amount' => ['type' => 'number', 'exclusiveMinimum' => 0, 'description' => 'In the invoice currency; defaults to the remaining balance.'],
            'paid_at' => ['type' => 'string', 'description' => 'YYYY-MM-DD (Gregorian or Jalali); defaults to today.'],
            'account_id' => ['type' => 'integer'],
            'payment_method' => ['type' => 'string', 'description' => 'Payment method code from list_reference_data.'],
            'description' => ['type' => 'string'],
        ];
    }

    public function rules(): array
    {
        return [
            'invoice_id' => 'required|integer',
            'amount' => 'nullable|numeric|gt:0',
            'paid_at' => 'nullable|string|max:10',
            'account_id' => 'nullable|integer',
            'payment_method' => 'nullable|string|max:191',
            'description' => 'nullable|string',
        ];
    }

    public function handle(array $arguments): ToolResult
    {
        $invoice = GetInvoice::find($arguments);

        if (in_array($invoice->status, ['paid', 'cancelled'])) {
            throw new ToolRejected('invalid_state', 'Invoice ' . $invoice->document_number . ' is "' . $invoice->status . '"; no payment can be recorded.');
        }

        $balance = round($invoice->amount - $invoice->paid, currency($invoice->currency_code)->getPrecision());

        if (isset($arguments['amount']) && $arguments['amount'] > $balance) {
            throw ToolRejected::validation(['amount' => ['The balance of invoice ' . $invoice->document_number . ' is ' . $balance . ' ' . $invoice->currency_code . '.']]);
        }

        if (! empty($arguments['account_id']) && ! Account::find($arguments['account_id'])) {
            throw ToolRejected::notFound('account', $arguments['account_id']);
        }

        if (! empty($arguments['payment_method']) && ! array_key_exists($arguments['payment_method'], Modules::getPaymentMethods())) {
            throw ToolRejected::validation(['payment_method' => ['Unknown payment method; use a code from list_reference_data.']]);
        }

        $paid_at = $this->date($arguments['paid_at'] ?? null, 'paid_at');

        $payload = array_filter([
            'type' => Transaction::INCOME_TYPE,
            'number' => $this->getNextTransactionNumber(),
            'amount' => $arguments['amount'] ?? $balance,
            'paid_at' => $paid_at ? $paid_at . ' 00:00:00' : null,
            'account_id' => $arguments['account_id'] ?? null,
            'payment_method' => $arguments['payment_method'] ?? null,
            'description' => $arguments['description'] ?? null,
            'created_from' => 'core::mcp',
        ], fn ($value) => $value !== null);

        $transaction = $this->dispatch(new CreateBankingDocumentTransaction($invoice, $payload));

        $invoice->refresh();

        return new ToolResult([
            'payment' => [
                'id' => $transaction->id,
                'number' => $transaction->number,
                'paid_at' => $this->dateOut($transaction->paid_at),
                'amount' => $this->money($transaction->amount, $transaction->currency_code),
                'payment_method' => $transaction->payment_method,
                'account_id' => $transaction->account_id,
            ],
            'invoice' => ListInvoices::row($invoice, $this),
        ], 'Recorded payment ' . money($transaction->amount, $transaction->currency_code)->format() . ' for invoice ' . $invoice->document_number, $transaction);
    }
}
