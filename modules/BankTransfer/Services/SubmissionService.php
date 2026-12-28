<?php

namespace Modules\BankTransfer\Services;

use App\Events\Document\PaymentRequestUpdated;
use App\Jobs\Banking\CreateBankingDocumentTransaction;
use App\Models\Document\Document;
use App\Traits\Jobs;
use App\Traits\Transactions;
use App\Utilities\SellerAccounts;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\BankTransfer\Exceptions\SubmissionRefused;
use Modules\BankTransfer\Models\BankAccount;
use Modules\BankTransfer\Models\Submission;
use Modules\BankTransfer\Support\BankTransferSettings;
use Throwable;

/**
 * Card-to-card declarations and their review.
 *
 *  - submit() only records a pending declaration (and a private receipt); the invoice is untouched;
 *  - approve() is the single place that writes the ledger, under row locks on the submission and the
 *    invoice, with the balance recomputed at that moment; repeating it never records twice;
 *  - reject() needs a note and never writes the ledger.
 */
class SubmissionService
{
    use Jobs, Transactions;

    public const PAYABLE_STATUSES = ['sent', 'viewed', 'partial'];

    public const CURRENCIES = ['IRR', 'IRT'];

    /** @return array{payable: bool, reason: ?string, balance: ?string} */
    public function quote(Document $invoice): array
    {
        try {
            if (! BankTransferSettings::current()->usable($invoice->currency_code)) {
                throw new SubmissionRefused('disabled');
            }

            $this->assertPayable($invoice);

            $balance = $this->balance($invoice);
            $this->assertNothingPending($invoice);

            return ['payable' => true, 'reason' => null, 'balance' => $balance];
        } catch (SubmissionRefused $e) {
            return ['payable' => false, 'reason' => $e->reason, 'balance' => null];
        }
    }

    /**
     * @param  array{amount: ?string, paid_at: ?string, payer_name: ?string, bank_account_id: int, reference: ?string, payer_card_last4: ?string, receipt_text?: ?string}  $data
     *         amount, date and payer default to the balance, today and the invoice contact
     */
    public function submit(Document $invoice, array $data, ?UploadedFile $receipt, string $origin): Submission
    {
        $settings = BankTransferSettings::current();

        if (! $settings->usable($invoice->currency_code)) {
            throw new SubmissionRefused('disabled');
        }

        $this->assertPayable($invoice);

        // The card the customer paid to: one of the seller accounts shown on invoices. bank_account_id
        // is the Akaunting account the money arrives in, so approval books it there.
        $account = SellerAccounts::find(SellerAccounts::cardAccounts($invoice->currency_code), $data['bank_account_id']);

        if (! $account) {
            throw new SubmissionRefused('account');
        }

        $balance = $this->balance($invoice);

        $this->assertNothingPending($invoice);

        // The customer only pastes the receipt text: by default the declaration covers the balance.
        $data['amount'] = $data['amount'] ?? $balance;
        $data['paid_at'] = $data['paid_at'] ?? now()->toDateString();
        $data['payer_name'] = $data['payer_name'] ?? mb_substr((string) $invoice->contact_name, 0, 100);

        if (bccomp($data['amount'], $balance, 4) === 1) {
            throw new SubmissionRefused('exceeds_balance');
        }

        $uuid = (string) Str::uuid();
        $stored = null;

        if ($receipt) {
            $stored = $this->storeReceipt($receipt, $invoice->company_id, $uuid);
        }

        try {
            $submission = DB::transaction(function () use ($invoice, $data, $account, $origin, $uuid, $stored) {
                $submission = Submission::create([
                    'uuid' => $uuid,
                    'company_id' => $invoice->company_id,
                    'document_id' => $invoice->id,
                    'contact_id' => $invoice->contact_id,
                    'bank_account_id' => $account['account_id'],
                    'account_snapshot' => [
                        'source' => 'seller_account',
                        'holder_name' => $account['holder_name'],
                        'bank_name' => $account['bank_name'],
                        'card_number' => $account['card_number'],
                        'account_number' => $account['number'],
                        'sheba' => $account['iban'],
                    ],
                    'origin' => $origin === 'portal' ? 'portal' : 'signed',
                    'status' => Submission::PENDING,
                    'amount' => $data['amount'],
                    'currency_code' => $invoice->currency_code,
                    'paid_at' => $data['paid_at'],
                    'payer_name' => $data['payer_name'],
                    'reference' => $data['reference'] ?? null,
                    'payer_card_last4' => $data['payer_card_last4'] ?? null,
                    'receipt_path' => $stored['path'] ?? null,
                    'receipt_mime' => $stored['mime'] ?? null,
                    'receipt_size' => $stored['size'] ?? null,
                    'receipt_text' => isset($data['receipt_text']) ? mb_substr($data['receipt_text'], 0, 2000) : null,
                    'created_from' => 'bank-transfer::' . $origin,
                    'created_by' => auth()->id(),
                ]);

                $submission->record('submitted');

                return $submission;
            });
        } catch (Throwable $e) {
            if ($stored) {
                Storage::disk(config('bank-transfer.receipt.disk'))->delete($stored['path']);
            }

            throw $e;
        }

        $this->announce($submission, PaymentRequestUpdated::SUBMITTED);

        return $submission;
    }

    public function approve(Submission $submission, ?string $note = null): ReviewResult
    {
        $result = $this->withoutModelCache(fn () => DB::transaction(function () use ($submission, $note) {
            $locked = Submission::withoutGlobalScopes()->whereKey($submission->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== Submission::PENDING) {
                return new ReviewResult($locked, false, 'already_' . $locked->status);
            }

            $invoice = $this->lockInvoice($locked->document_id, $locked->company_id);

            if (! $invoice || ! in_array($invoice->status, self::PAYABLE_STATUSES, true) || $invoice->currency_code !== $locked->currency_code) {
                return $this->refuse($locked, 'not_payable');
            }

            if (bccomp((string) $locked->amount, $this->rawBalance($invoice), 4) === 1) {
                return $this->refuse($locked, 'exceeds_balance');
            }

            // Declarations since seller accounts point at the Akaunting account itself; older ones at a
            // card-to-card account whose ledger account received the money.
            $ledger_account_id = (($locked->account_snapshot['source'] ?? null) === 'seller_account')
                ? $locked->bank_account_id
                : BankAccount::withoutGlobalScopes()->withTrashed()->whereKey($locked->bank_account_id)->value('ledger_account_id');

            $ledger_account_id = $ledger_account_id ?: setting('default.account');

            try {
                $transaction = DB::transaction(fn () => $this->dispatch(new CreateBankingDocumentTransaction($invoice, [
                    'company_id' => $invoice->company_id,
                    'type' => 'income',
                    'number' => $this->getNextTransactionNumber(),
                    'account_id' => $ledger_account_id,
                    'paid_at' => $locked->paid_at->format('Y-m-d') . ' 00:00:00',
                    'amount' => (string) $locked->amount,
                    'currency_code' => $invoice->currency_code,
                    'currency_rate' => $invoice->currency_rate,
                    'document_id' => $invoice->id,
                    'contact_id' => $invoice->contact_id,
                    'category_id' => $invoice->category_id,
                    'payment_method' => BankTransferSettings::METHOD_CODE,
                    'reference' => trim('کارت به کارت ' . ($locked->reference ?? '')),
                    'description' => $locked->payer_name,
                    'notify' => 0,
                    'created_from' => 'bank-transfer::review',
                ])));
            } catch (Throwable $e) {
                report($e);

                return $this->refuse($locked, 'record_failed');
            }

            $locked->forceFill([
                'status' => Submission::APPROVED,
                'transaction_id' => $transaction->id,
                'reviewed_by' => auth()->id(),
                'reviewed_at' => now(),
                'review_note' => $note !== null && $note !== '' ? mb_substr($note, 0, 500) : null,
            ])->save();

            $locked->record('approved', $note);

            return new ReviewResult($locked, true);
        }));

        if ($result->changed) {
            $this->announce($result->submission, PaymentRequestUpdated::APPROVED);
        }

        return $result;
    }

    public function reject(Submission $submission, string $note): ReviewResult
    {
        $result = DB::transaction(function () use ($submission, $note) {
            $locked = Submission::withoutGlobalScopes()->whereKey($submission->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== Submission::PENDING) {
                return new ReviewResult($locked, false, 'already_' . $locked->status);
            }

            $locked->forceFill([
                'status' => Submission::REJECTED,
                'reviewed_by' => auth()->id(),
                'reviewed_at' => now(),
                'review_note' => mb_substr($note, 0, 500),
            ])->save();

            $locked->record('rejected', $note);

            return new ReviewResult($locked, true);
        });

        if ($result->changed) {
            $this->announce($result->submission, PaymentRequestUpdated::REJECTED, $note);
        }

        return $result;
    }

    /** Tell listeners (customer SMS) after the change is saved; a listener failure never undoes it. */
    protected function announce(Submission $submission, string $stage, ?string $reason = null): void
    {
        try {
            $invoice = Document::withoutGlobalScopes()->find($submission->document_id);

            if ($invoice) {
                event(new PaymentRequestUpdated($invoice, $stage, 'receipt', (string) $submission->amount, (string) $submission->currency_code, 'card:' . $submission->id, $reason));
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    protected function refuse(Submission $submission, string $reason): ReviewResult
    {
        // Committed on purpose: the attempt to approve is part of the history, the submission stays pending.
        $submission->record('approve_refused', $reason);

        return new ReviewResult($submission, false, $reason);
    }

    /** @return array{path: string, mime: string, size: int} */
    protected function storeReceipt(UploadedFile $file, int $company_id, string $uuid): array
    {
        $mime = $file->getMimeType();
        $extension = config('bank-transfer.receipt.mimetypes')[$mime] ?? null;

        if (! $extension) {
            throw new SubmissionRefused('receipt_type');
        }

        $directory = config('bank-transfer.receipt.directory') . '/' . $company_id;
        $name = $uuid . '.' . $extension;

        $path = $file->storeAs($directory, $name, config('bank-transfer.receipt.disk'));

        if (! $path) {
            throw new SubmissionRefused('receipt_store');
        }

        return ['path' => $path, 'mime' => $mime, 'size' => (int) $file->getSize()];
    }

    protected function assertPayable(Document $invoice): void
    {
        if ($invoice->type !== Document::INVOICE_TYPE || ! in_array($invoice->status, self::PAYABLE_STATUSES, true)) {
            throw new SubmissionRefused('not_payable');
        }

        if (! in_array($invoice->currency_code, self::CURRENCIES, true)) {
            throw new SubmissionRefused('currency');
        }
    }

    /** One declaration at a time: a new one waits until the pending one is approved or rejected. */
    protected function assertNothingPending(Document $invoice): void
    {
        if (Submission::where('document_id', $invoice->id)->where('status', Submission::PENDING)->exists()) {
            throw new SubmissionRefused('pending');
        }
    }

    protected function balance(Document $invoice): string
    {
        $balance = $this->rawBalance($invoice);

        if (bccomp($balance, '0', 4) <= 0) {
            throw new SubmissionRefused('nothing_due');
        }

        return $balance;
    }

    protected function rawBalance(Document $invoice): string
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

    protected function withoutModelCache(callable $callback)
    {
        $previous = config('laravel-model-caching.enabled');

        config(['laravel-model-caching.enabled' => false]);

        try {
            return $callback();
        } finally {
            config(['laravel-model-caching.enabled' => $previous]);
        }
    }
}
