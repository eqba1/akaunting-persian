<?php

namespace App\Utilities;

use App\Events\Document\PaymentRequestUpdated;
use App\Jobs\Banking\CreateBankingDocumentTransaction;
use App\Models\Document\Document;
use App\Models\Document\PaymentRequest;
use App\Traits\Jobs;
use App\Traits\Transactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Cheque and bank-transfer declarations made by customers on the invoice page, and cash payments the
 * admin expects on an invoice.
 *
 *  - submit() (customer) and declareCash() (admin) only store a pending request; the invoice is untouched;
 *  - approve() is the single place that writes the ledger, under row locks on the request and the
 *    invoice, with the balance recomputed at that moment; repeating it never records twice.
 *    A cheque becomes a received cheque (receipt voucher) when the Cheques module is enabled;
 *  - reject() needs a note and never writes the ledger.
 */
class PaymentRequests
{
    use Jobs, Transactions;

    public const PAYABLE_STATUSES = ['sent', 'viewed', 'partial'];

    /**
     * True while an approval books its payment. The payment gets its own "request approved" message,
     * so the generic "payment received" SMS listener skips it (a cheque voucher's transactions carry
     * cheques::voucher, like cheques entered by hand, so their origin alone cannot tell).
     */
    public static bool $approving = false;

    /** @return array{payable: bool, reason: ?string, balance: ?string} */
    public function quote(Document $invoice): array
    {
        if ($invoice->type !== Document::INVOICE_TYPE || ! in_array($invoice->status, self::PAYABLE_STATUSES, true)) {
            return ['payable' => false, 'reason' => 'not_payable', 'balance' => null];
        }

        $balance = $this->balance($invoice);

        if (bccomp($balance, '0', 4) <= 0) {
            return ['payable' => false, 'reason' => 'nothing_due', 'balance' => null];
        }

        if ($this->pending($invoice)) {
            return ['payable' => false, 'reason' => 'pending', 'balance' => $balance];
        }

        return ['payable' => true, 'reason' => null, 'balance' => $balance];
    }

    /**
     * A customer may cancel an invoice they have not paid anything on and have no payment waiting
     * for review on (cash, cheque, transfer or card-to-card).
     */
    public function customerMayCancel(Document $invoice): bool
    {
        if ($invoice->type !== Document::INVOICE_TYPE || ! in_array($invoice->status, ['sent', 'viewed'], true)) {
            return false;
        }

        if ((float) $invoice->paid > 0 || $this->pending($invoice)) {
            return false;
        }

        if (module_is_enabled('bank-transfer')
            && \Modules\BankTransfer\Models\Submission::where('document_id', $invoice->id)->where('status', 'pending')->exists()) {
            return false;
        }

        return true;
    }

    public function pending(Document $invoice): ?PaymentRequest
    {
        return PaymentRequest::where('document_id', $invoice->id)->pending()->orderByDesc('id')->first();
    }

    /**
     * @param  array{amount: string}  $details  validated by App\Http\Requests\Portal\InvoicePaymentRequest
     *
     * @return PaymentRequest|string the request, or the reason it was refused
     */
    public function submit(Document $invoice, string $payment_method, array $details, string $origin): PaymentRequest|string
    {
        if (! InvoicePaymentOptions::isManual($payment_method) || ! InvoicePaymentOptions::allows($invoice, $payment_method)) {
            return 'method';
        }

        // A transfer names the seller account it went to: keep its id (booked there on approval) and a label.
        if (isset($details['destination_account_id'])) {
            $account = SellerAccounts::find(SellerAccounts::transferAccounts($invoice->currency_code), $details['destination_account_id']);

            if (! $account) {
                return 'account';
            }

            unset($details['destination_account_id']);

            $details['account_id'] = $account['account_id'];
            $details['account'] = trim(($account['bank_name'] ?? '') . ' — ' . ($account['number'] ?: $account['iban']), ' —');
        }

        $result = $this->create($invoice, $payment_method, $details, $origin === 'portal' ? 'portal' : 'signed');

        if ($result instanceof PaymentRequest) {
            $this->announce($result, PaymentRequestUpdated::SUBMITTED);
        }

        return $result;
    }

    /**
     * The admin expects a cash payment: it waits as a pending request until the money is in hand and
     * the admin approves it.
     *
     * @param  array{amount: string, paid_at: string, note?: ?string}  $details
     *
     * @return PaymentRequest|string the request, or the reason it was refused
     */
    public function declareCash(Document $invoice, array $details): PaymentRequest|string
    {
        return $this->create($invoice, InvoicePaymentOptions::cashMethod(), $details, 'admin');
    }

    protected function create(Document $invoice, string $payment_method, array $details, string $origin): PaymentRequest|string
    {
        return DB::transaction(function () use ($invoice, $payment_method, $details, $origin) {
            $locked = $this->lockInvoice($invoice->id, $invoice->company_id);

            if (! $locked) {
                return 'not_payable';
            }

            $quote = $this->quote($locked);

            if (! $quote['payable']) {
                return $quote['reason'];
            }

            $details['amount'] = $details['amount'] ?? $quote['balance'];

            if (bccomp($details['amount'], $quote['balance'], 4) === 1) {
                return 'exceeds_balance';
            }

            $amount = $details['amount'];
            unset($details['amount']);

            return PaymentRequest::create([
                'uuid' => (string) Str::uuid(),
                'company_id' => $locked->company_id,
                'document_id' => $locked->id,
                'contact_id' => $locked->contact_id,
                'option' => InvoicePaymentOptions::optionOf($payment_method),
                'payment_method' => $payment_method,
                'status' => PaymentRequest::PENDING,
                'amount' => $amount,
                'currency_code' => $locked->currency_code,
                'details' => $details,
                'origin' => $origin,
                'created_from' => 'core::payment-request.' . $origin,
                'created_by' => auth()->id(),
            ]);
        });
    }

    /** @return string|null null on success, otherwise the reason it was refused */
    public function approve(PaymentRequest $request, int $account_id, ?string $note = null): ?string
    {
        $previous = config('laravel-model-caching.enabled');

        config(['laravel-model-caching.enabled' => false]);
        static::$approving = true;

        try {
            $reason = DB::transaction(function () use ($request, $account_id, $note) {
                $locked = PaymentRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();

                if (! $locked->isPending()) {
                    return 'already_' . $locked->status;
                }

                $invoice = $this->lockInvoice($locked->document_id, $locked->company_id);

                if (! $invoice || ! in_array($invoice->status, self::PAYABLE_STATUSES, true) || $invoice->currency_code !== $locked->currency_code) {
                    return 'not_payable';
                }

                if (bccomp((string) $locked->amount, $this->balance($invoice), 4) === 1) {
                    return 'exceeds_balance';
                }

                $ids = $locked->option === InvoicePaymentOptions::CHEQUE && module_is_enabled('cheques')
                    ? $this->bookCheque($locked, $invoice, $account_id)
                    : ['transaction_id' => $this->bookPayment($locked, $invoice, $account_id)->id];

                $locked->forceFill($ids + [
                    'status' => PaymentRequest::APPROVED,
                    'reviewed_by' => auth()->id(),
                    'reviewed_at' => now(),
                    'review_note' => $note !== null && $note !== '' ? mb_substr($note, 0, 500) : null,
                ])->save();

                return null;
            });
        } catch (Throwable $e) {
            report($e);

            return $e->getMessage() ?: 'record_failed';
        } finally {
            config(['laravel-model-caching.enabled' => $previous]);
            static::$approving = false;
        }

        if ($reason === null) {
            $this->announce($request->fresh(), PaymentRequestUpdated::APPROVED);
        }

        return $reason;
    }

    /** @return string|null null on success, otherwise the reason it was refused */
    public function reject(PaymentRequest $request, string $note): ?string
    {
        $reason = DB::transaction(function () use ($request, $note) {
            $locked = PaymentRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isPending()) {
                return 'already_' . $locked->status;
            }

            $locked->forceFill([
                'status' => PaymentRequest::REJECTED,
                'reviewed_by' => auth()->id(),
                'reviewed_at' => now(),
                'review_note' => mb_substr($note, 0, 500),
            ])->save();

            return null;
        });

        // A cash payment the seller recorded and then withdrew is not the customer's request: no message.
        if ($reason === null && $request->origin !== 'admin') {
            $this->announce($request->fresh(), PaymentRequestUpdated::REJECTED, $note);
        }

        return $reason;
    }

    /** Tell listeners (customer SMS) after the change is saved; a listener failure never undoes it. */
    protected function announce(PaymentRequest $request, string $stage, ?string $reason = null): void
    {
        try {
            $invoice = Document::withoutGlobalScopes()->find($request->document_id);

            if ($invoice) {
                event(new PaymentRequestUpdated($invoice, $stage, (string) $request->option, (string) $request->amount, (string) $request->currency_code, 'request:' . $request->id, $reason));
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    protected function bookPayment(PaymentRequest $request, Document $invoice, int $account_id)
    {
        $details = $request->details;

        $reference = match ($request->option) {
            InvoicePaymentOptions::BANK_TRANSFER => trim(trans('invoice_payments.options.bank_transfer') . ' ' . ($details['reference'] ?? '')),
            InvoicePaymentOptions::CHEQUE => trim(trans('invoice_payments.options.cheque') . ' ' . ($details['cheque_number'] ?? '')),
            default => trans('invoice_payments.options.cash'),
        };

        return $this->dispatch(new CreateBankingDocumentTransaction($invoice, [
            'company_id' => $invoice->company_id,
            'type' => 'income',
            'number' => $this->getNextTransactionNumber(),
            'account_id' => $account_id,
            'paid_at' => ($details['paid_at'] ?? now()->toDateString()) . ' 00:00:00',
            'amount' => (string) $request->amount,
            'currency_code' => $invoice->currency_code,
            'currency_rate' => $invoice->currency_rate,
            'document_id' => $invoice->id,
            'contact_id' => $invoice->contact_id,
            'category_id' => $invoice->category_id,
            'payment_method' => $request->payment_method,
            'reference' => mb_substr($reference, 0, 191),
            'description' => mb_substr((string) ($details['note'] ?? $details['receipt_text'] ?? ''), 0, 500),
            'notify' => 0,
            'created_from' => 'core::payment-request.review',
        ]));
    }

    /** A cheque enters the cheque workflow (in hand, then deposit/clear) as a receipt voucher. */
    protected function bookCheque(PaymentRequest $request, Document $invoice, int $account_id): array
    {
        $details = $request->details;

        $voucher = $this->dispatch(new \Modules\Cheques\Jobs\CreateVoucher([
            'type' => 'receipt',
            'kind' => 'from_customer',
            'contact_id' => $invoice->contact_id,
            'paid_at' => now()->toDateString(),
            'account_id' => $account_id,
            'currency_code' => $invoice->currency_code,
            'currency_rate' => $invoice->currency_rate,
            'documents' => [['document_id' => $invoice->id, 'amount' => (string) $request->amount]],
            'cheques' => [[
                'number' => $details['cheque_number'] ?? '',
                'sayad_id' => $details['sayad_id'] ?? null,
                'amount' => (string) $request->amount,
                'due_at' => $details['due_at'] ?? null,
                'bank_name' => $details['bank_name'] ?? null,
                'owner_name' => $details['owner_name'] ?? null,
            ]],
            'description' => mb_substr((string) ($details['note'] ?? ''), 0, 500),
            'created_from' => 'core::payment-request.review',
            'created_by' => auth()->id(),
        ]));

        return ['voucher_id' => $voucher->id];
    }

    protected function balance(Document $invoice): string
    {
        $invoice->unsetRelation('transactions');
        $invoice->load('transactions');

        $precision = currency($invoice->currency_code)->getPrecision();

        return number_format(round((float) $invoice->amount - (float) $invoice->paid, $precision), 4, '.', '');
    }

    protected function lockInvoice(int $id, int $company_id): ?Document
    {
        $row = DB::table('documents')
            ->where('id', $id)
            ->where('company_id', $company_id)
            ->where('type', Document::INVOICE_TYPE)
            ->whereNull('deleted_at')
            ->lockForUpdate()
            ->first();

        return $row ? Document::withoutGlobalScopes()->whereKey($id)->first() : null;
    }
}
