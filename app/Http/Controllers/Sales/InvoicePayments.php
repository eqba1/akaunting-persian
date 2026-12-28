<?php

namespace App\Http\Controllers\Sales;

use App\Abstracts\Http\Controller;
use App\Models\Banking\Account;
use App\Models\Document\Document;
use App\Models\Document\PaymentRequest;
use App\Utilities\InvoicePaymentOptions;
use App\Utilities\Jalali;
use App\Utilities\PaymentRequests;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Per-invoice payment options and the review of customers' cash, cheque and bank-transfer requests.
 */
class InvoicePayments extends Controller
{
    public function __construct()
    {
        parent::__construct();

        $this->middleware('permission:update-sales-invoices');
    }

    public function saveOptions(Document $invoice, Request $request)
    {
        $this->authorizeInvoice($invoice);

        if (in_array($invoice->status, ['paid', 'cancelled'], true)) {
            flash(trans('invoice_payments.admin.locked'))->error()->important();

            return redirect()->route('invoices.show', $invoice->id);
        }

        $chosen = array_map('strval', (array) $request->input('payment_options', []));

        // An empty list is a decision too: the invoice is offered without any payment method.
        $invoice->payment_options = array_values(array_intersect(InvoicePaymentOptions::ALL, $chosen));
        $invoice->save();

        flash(trans('invoice_payments.admin.saved'))->success();

        return redirect()->route('invoices.show', $invoice->id);
    }

    /** The admin records an expected cash payment; it is booked when approved (money in hand). */
    public function declareCash(Document $invoice, Request $request)
    {
        $this->authorizeInvoice($invoice);

        $amount = preg_replace('/[\s,٬]|ریال|تومان/u', '', Jalali::toLatinDigits((string) $request->input('amount', '')));
        $paid_at = str_replace('/', '-', trim(Jalali::toLatinDigits((string) $request->input('paid_at', ''))));

        if (preg_match('/^\d{4}-\d{1,2}-\d{1,2}$/', $paid_at)) {
            $paid_at = Jalali::toGregorian($paid_at) ?? $paid_at;
        }

        $request->merge(['amount' => $amount, 'paid_at' => $paid_at]);

        $request->validate([
            'amount' => ['required', 'regex:/^\d{1,13}(\.\d{1,4})?$/', 'not_regex:/^0+(\.0+)?$/'],
            'paid_at' => 'required|date_format:Y-m-d',
            'note' => 'nullable|string|max:500',
        ], [], trans('invoice_payments.fields'));

        $details = array_filter([
            'amount' => bcadd($amount, '0', 4),
            'paid_at' => $paid_at,
            'note' => trim((string) $request->input('note', '')) ?: null,
        ]);

        $result = app(PaymentRequests::class)->declareCash($invoice, $details);

        $this->flashResult(is_string($result) ? $result : null, 'invoice_payments.cash.declared');

        return redirect()->route('invoices.show', $invoice->id);
    }

    public function approve(Document $invoice, string $payment_request, Request $request)
    {
        $this->authorizeInvoice($invoice);

        $record = $this->findRequest($invoice, $payment_request);

        $request->validate([
            'account_id' => ['required', 'integer', Rule::exists('accounts', 'id')->where('company_id', company_id())->whereNull('deleted_at')],
            'review_note' => 'nullable|string|max:500',
        ], [], [
            'account_id' => trans('invoice_payments.review.account'),
        ]);

        $account = Account::find($request->input('account_id'));

        if (! $account || $account->currency_code !== $record->currency_code) {
            flash(trans('invoice_payments.refused.not_payable'))->error()->important();

            return redirect()->route('invoices.show', $invoice->id);
        }

        $reason = app(PaymentRequests::class)->approve($record, (int) $account->id, $request->input('review_note'));

        $this->flashResult($reason, 'invoice_payments.review.approved');

        return redirect()->route('invoices.show', $invoice->id);
    }

    public function reject(Document $invoice, string $payment_request, Request $request)
    {
        $this->authorizeInvoice($invoice);

        $record = $this->findRequest($invoice, $payment_request);

        $request->validate([
            'review_note' => 'required|string|max:500',
        ], [], [
            'review_note' => trans('invoice_payments.review.reject_note'),
        ]);

        $reason = app(PaymentRequests::class)->reject($record, (string) $request->input('review_note'));

        $this->flashResult($reason, 'invoice_payments.review.rejected');

        return redirect()->route('invoices.show', $invoice->id);
    }

    protected function findRequest(Document $invoice, string $id): PaymentRequest
    {
        return PaymentRequest::where('document_id', $invoice->id)->whereKey((int) $id)->firstOrFail();
    }

    protected function flashResult(?string $reason, string $success): void
    {
        if ($reason === null) {
            flash(trans($success))->success();

            return;
        }

        $key = 'invoice_payments.refused.' . $reason;

        flash(trans()->has($key) ? trans($key) : $reason)->error()->important();
    }

    protected function authorizeInvoice(Document $invoice): void
    {
        if ($invoice->type !== Document::INVOICE_TYPE) {
            abort(404);
        }
    }
}
