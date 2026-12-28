<?php

namespace Modules\Cheques\Jobs;

use App\Abstracts\Job;
use App\Interfaces\Job\HasOwner;
use App\Interfaces\Job\HasSource;
use App\Interfaces\Job\ShouldCreate;
use App\Jobs\Banking\CreateBankingDocumentTransaction;
use App\Jobs\Banking\CreateTransaction;
use App\Models\Banking\Transaction;
use App\Models\Document\Document;
use App\Traits\Transactions;
use Exception;
use Modules\Cheques\Models\Cheque;
use Modules\Cheques\Models\ChequeLeaf;
use Modules\Cheques\Models\IntermediateAccount;
use Modules\Cheques\Models\Operation;
use Modules\Cheques\Models\Voucher;
use Modules\Cheques\Models\VoucherDocument;
use Modules\Cheques\Models\VoucherTransaction;
use Modules\Cheques\Support\Categories;
use Modules\Cheques\Support\IntermediateAccounts;
use Modules\Cheques\Support\Numbers;
use Modules\Cheques\Support\PaymentMethods;

/**
 * R-01..R-07 (receipt) and P-01..P-03 (payment).
 *
 * A voucher mixes cash, bank transfer, cheques and discount and may settle several
 * invoices/bills. Every part is split over the allocations in order and booked as a
 * core transaction, so invoice/bill statuses keep working as usual.
 */
class CreateVoucher extends Job implements HasOwner, HasSource, ShouldCreate
{
    use Transactions;

    protected float $precision_step = 0.0001;

    public function handle(): Voucher
    {
        $this->prepare();

        \DB::transaction(function () {
            $this->model = Voucher::create($this->voucherAttributes());

            $allocations = $this->createAllocations();

            $parts = $this->createCheques();

            $this->book($parts, $allocations);
        });

        return $this->model;
    }

    protected function prepare(): void
    {
        $type = $this->request->get('type');

        if (! in_array($type, [Voucher::RECEIPT, Voucher::PAYMENT], true)) {
            throw new Exception(trans('cheques::general.errors.voucher_type'));
        }

        if (empty($this->request->get('currency_code'))) {
            $this->request->merge(['currency_code' => default_currency()]);
        }

        if (empty($this->request->get('currency_rate'))) {
            $this->request->merge(['currency_rate' => currency($this->request->get('currency_code'))->getRate()]);
        }

        if (empty($this->request->get('number'))) {
            $this->request->merge(['number' => Numbers::nextVoucher($type)]);
        }

        if (Voucher::where('type', $type)->where('number', $this->request->get('number'))->exists()) {
            throw new Exception(trans('cheques::general.errors.number_exists', ['number' => $this->request->get('number')]));
        }

        // Jobs may be dispatched with Jalali dates directly (outside HTTP)
        $this->request->merge(['paid_at' => \Modules\Cheques\Support\Dates::toGregorian($this->request->get('paid_at'))]);

        $jalali_rows = fn ($rows) => collect($rows)->map(function ($row) {
            if (isset($row['due_at'])) {
                $row['due_at'] = \Modules\Cheques\Support\Dates::toGregorian($row['due_at']);
            }

            return $row;
        })->all();

        $this->request->merge([
            'cheques' => $jalali_rows($this->request->get('cheques', [])),
            'issued_cheques' => $jalali_rows($this->request->get('issued_cheques', [])),
        ]);

        $cheques = collect($this->request->get('cheques', []))->filter(fn ($row) => (float) ($row['amount'] ?? 0) > 0)->values();
        $issued = collect($this->request->get('issued_cheques', []))->filter(fn ($row) => (float) ($row['amount'] ?? 0) > 0)->values();
        $spent_ids = collect($this->request->get('spent_cheque_ids', []))->filter()->map(fn ($id) => (int) $id)->unique()->values();

        if ($type === Voucher::RECEIPT && ($issued->count() || $spent_ids->count())) {
            throw new Exception(trans('cheques::general.errors.receipt_issued'));
        }

        if ($type === Voucher::PAYMENT && $cheques->count()) {
            throw new Exception(trans('cheques::general.errors.payment_received'));
        }

        $spent = Cheque::received()->whereIn('id', $spent_ids)->get();

        if ($spent->count() != $spent_ids->count()) {
            throw new Exception(trans('messages.error.not_found', ['type' => trans_choice('cheques::general.cheques', 1)]));
        }

        foreach ($spent as $cheque) {
            if (! $cheque->canApply(Cheque::OP_SPEND)) {
                throw new Exception(trans('cheques::general.errors.invalid_operation', ['number' => $cheque->number]));
            }

            if ($cheque->currency_code != $this->request->get('currency_code')) {
                throw new Exception(trans('cheques::general.errors.currency_mismatch', ['number' => $cheque->number]));
            }
        }

        $total = (float) $this->request->get('cash_amount', 0)
            + (float) $this->request->get('transfer_amount', 0)
            + (float) $this->request->get('discount', 0)
            + $cheques->sum(fn ($row) => (float) $row['amount'])
            + $issued->sum(fn ($row) => (float) $row['amount'])
            + $spent->sum('amount');

        if ($total <= 0) {
            throw new Exception(trans('cheques::general.errors.empty_voucher'));
        }

        if ((float) $this->request->get('transfer_amount', 0) > 0 && empty($this->request->get('transfer_account_id'))) {
            throw new Exception(trans('cheques::general.errors.transfer_account'));
        }

        $this->request->merge([
            'cheques' => $cheques->all(),
            'issued_cheques' => $issued->all(),
            'spent_cheques' => $spent,
            'total' => round($total, 4),
        ]);
    }

    protected function voucherAttributes(): array
    {
        return [
            'company_id' => company_id(),
            'type' => $this->request->get('type'),
            'kind' => $this->request->get('kind'),
            'number' => $this->request->get('number'),
            'contact_id' => $this->request->get('contact_id'),
            'paid_at' => $this->request->get('paid_at'),
            'account_id' => $this->request->get('account_id'),
            'currency_code' => $this->request->get('currency_code'),
            'currency_rate' => $this->request->get('currency_rate'),
            'cash_amount' => (float) $this->request->get('cash_amount', 0),
            'transfer_amount' => (float) $this->request->get('transfer_amount', 0),
            'transfer_account_id' => $this->request->get('transfer_account_id') ?: null,
            'transfer_reference' => $this->request->get('transfer_reference'),
            'discount' => (float) $this->request->get('discount', 0),
            'total' => $this->request->get('total'),
            'description' => $this->request->get('description'),
            'created_from' => $this->request->get('created_from'),
            'created_by' => $this->request->get('created_by'),
        ];
    }

    /**
     * R-02: amounts left empty are filled oldest-due first with what is left of the total.
     *
     * @return array<int, array{document: Document, amount: float}>
     */
    protected function createAllocations(): array
    {
        $document_type = $this->model->isReceipt() ? Document::INVOICE_TYPE : Document::BILL_TYPE;

        $rows = collect($this->request->get('documents', []))
            ->filter(fn ($row) => ! empty($row['document_id']))
            ->keyBy(fn ($row) => (int) $row['document_id']);

        if ($rows->isEmpty()) {
            return [];
        }

        $documents = Document::where('type', $document_type)
            ->where('contact_id', $this->model->contact_id)
            ->whereIn('id', $rows->keys())
            ->orderBy('due_at')
            ->orderBy('id')
            ->get();

        if ($documents->count() != $rows->count()) {
            throw new Exception(trans('messages.error.not_found', ['type' => trans_choice('general.' . $document_type . 's', 1)]));
        }

        $remaining = (float) $this->model->total;
        $allocations = [];

        // Manual amounts first, then fill the rest in due-date order
        foreach ([true, false] as $manual_pass) {
            foreach ($documents as $document) {
                $row = $rows[$document->id];
                $has_amount = isset($row['amount']) && $row['amount'] !== '' && $row['amount'] !== null;

                if ($has_amount !== $manual_pass) {
                    continue;
                }

                if ($document->currency_code != $this->model->currency_code) {
                    throw new Exception(trans('cheques::general.errors.document_currency', ['number' => $document->document_number]));
                }

                if (in_array($document->status, ['paid', 'cancelled'], true)) {
                    throw new Exception(trans('cheques::general.errors.document_closed', ['number' => $document->document_number]));
                }

                $open = round($document->amount - $document->paid, 4);
                $amount = $has_amount ? (float) $row['amount'] : min($open, $remaining);

                if ($amount <= 0) {
                    continue;
                }

                if ($amount - $open > $this->precision_step) {
                    throw new Exception(trans('cheques::general.errors.over_allocation', ['number' => $document->document_number]));
                }

                $remaining = round($remaining - $amount, 4);

                if ($remaining < -$this->precision_step) {
                    throw new Exception(trans('cheques::general.errors.allocation_exceeds_total'));
                }

                VoucherDocument::create([
                    'company_id' => company_id(),
                    'voucher_id' => $this->model->id,
                    'document_id' => $document->id,
                    'amount' => $amount,
                    'created_from' => $this->model->created_from,
                    'created_by' => $this->model->created_by,
                ]);

                $allocations[] = ['document' => $document, 'amount' => $amount];
            }
        }

        // keep due-date order for booking
        usort($allocations, fn ($a, $b) => [$a['document']->due_at, $a['document']->id] <=> [$b['document']->due_at, $b['document']->id]);

        return $allocations;
    }

    /**
     * Creates the cheque records and returns the payment parts to book.
     */
    protected function createCheques(): array
    {
        $voucher = $this->model;
        $currency = $voucher->currency_code;
        $parts = [];

        if ($voucher->cash_amount > 0) {
            $parts[] = ['method' => 'cash', 'account_id' => $voucher->account_id, 'amount' => $voucher->cash_amount, 'cheque' => null];
        }

        if ($voucher->transfer_amount > 0) {
            $parts[] = ['method' => 'transfer', 'account_id' => $voucher->transfer_account_id, 'amount' => $voucher->transfer_amount, 'cheque' => null];
        }

        // Received cheques (R-04, R-07)
        foreach ($this->request->get('cheques', []) as $row) {
            $this->validateSayad($row['sayad_id'] ?? null);

            if (empty($row['number']) || empty($row['due_at'])) {
                throw new Exception(trans('cheques::general.errors.cheque_fields'));
            }

            $cheque = Cheque::create([
                'company_id' => company_id(),
                'direction' => Cheque::RECEIVED,
                'status' => Cheque::IN_HAND,
                'number' => $row['number'],
                'sayad_id' => $row['sayad_id'] ?? null,
                'amount' => (float) $row['amount'],
                'currency_code' => $currency,
                'currency_rate' => $voucher->currency_rate,
                'due_at' => $row['due_at'],
                'bank_name' => $row['bank_name'] ?? null,
                'branch_code' => $row['branch_code'] ?? null,
                'branch_name' => $row['branch_name'] ?? null,
                'bank_account_number' => $row['bank_account_number'] ?? null,
                'owner_name' => $row['owner_name'] ?? null,
                'contact_id' => $voucher->contact_id,
                'location_account_id' => $voucher->account_id,
                'voucher_id' => $voucher->id,
                'sayad_registered' => ! empty($row['sayad_registered']),
                'sayad_confirmed' => ! empty($row['sayad_confirmed']),
                'description' => $row['description'] ?? null,
                'created_from' => $voucher->created_from,
                'created_by' => $voucher->created_by,
            ]);

            $this->log($cheque, Cheque::OP_RECEIVE, null, $voucher->account_id);

            $parts[] = [
                'method' => 'cheque',
                'account_id' => IntermediateAccounts::get(IntermediateAccount::RECEIVABLE, $currency)->id,
                'amount' => $cheque->amount,
                'cheque' => $cheque,
            ];
        }

        // Our own cheques (P-02, P-03, K-04)
        foreach ($this->request->get('issued_cheques', []) as $row) {
            $leaf = ChequeLeaf::with('book')->find($row['leaf_id'] ?? 0);

            if (! $leaf || $leaf->status !== ChequeLeaf::UNUSED) {
                throw new Exception(trans('cheques::general.errors.leaf_unavailable'));
            }

            if (empty($row['due_at'])) {
                throw new Exception(trans('cheques::general.errors.cheque_fields'));
            }

            $sayad_id = ! empty($row['sayad_id']) ? $row['sayad_id'] : $leaf->sayad_id;
            $this->validateSayad($sayad_id);

            $bank = $leaf->book->account;

            if ($bank->currency_code != $currency) {
                throw new Exception(trans('cheques::general.errors.currency_mismatch', ['number' => $leaf->serial_number]));
            }

            $cheque = Cheque::create([
                'company_id' => company_id(),
                'direction' => Cheque::ISSUED,
                'status' => Cheque::OUTSTANDING,
                'number' => $leaf->serial_number,
                'sayad_id' => $sayad_id,
                'amount' => (float) $row['amount'],
                'currency_code' => $currency,
                'currency_rate' => $voucher->currency_rate,
                'due_at' => $row['due_at'],
                'bank_name' => $bank->bank_name ?: $bank->name,
                'bank_account_number' => $bank->number,
                'owner_name' => company()->name,
                'contact_id' => $voucher->contact_id,
                'location_account_id' => $bank->id,
                'leaf_id' => $leaf->id,
                'voucher_id' => $voucher->id,
                'sayad_registered' => ! empty($row['sayad_registered']),
                'sayad_confirmed' => ! empty($row['sayad_confirmed']),
                'description' => $row['description'] ?? null,
                'created_from' => $voucher->created_from,
                'created_by' => $voucher->created_by,
            ]);

            $leaf->update(['status' => ChequeLeaf::USED, 'cheque_id' => $cheque->id, 'sayad_id' => $sayad_id]);

            $this->log($cheque, Cheque::OP_ISSUE, null, $bank->id);

            $parts[] = [
                'method' => 'cheque',
                'account_id' => IntermediateAccounts::get(IntermediateAccount::PAYABLE, $currency)->id,
                'amount' => $cheque->amount,
                'cheque' => $cheque,
            ];
        }

        // Spending received cheques (C-04)
        foreach ($this->request->get('spent_cheques', []) as $cheque) {
            $from = $cheque->status;

            $cheque->update(['status' => Cheque::SPENT, 'holder_contact_id' => $voucher->contact_id]);

            $this->log($cheque, Cheque::OP_SPEND, $from, $cheque->location_account_id, $voucher->contact_id);

            $parts[] = [
                'method' => 'spent_cheque',
                'account_id' => IntermediateAccounts::get(IntermediateAccount::RECEIVABLE, $currency)->id,
                'amount' => $cheque->amount,
                'cheque' => $cheque,
            ];
        }

        if ($voucher->discount > 0) {
            $parts[] = ['method' => 'discount', 'account_id' => $voucher->account_id, 'amount' => $voucher->discount, 'cheque' => null];
        }

        return $parts;
    }

    protected function book(array $parts, array $allocations): void
    {
        $index = 0;
        $left = $allocations[0]['amount'] ?? 0;

        foreach ($parts as $part) {
            $amount = $part['amount'];

            while ($amount > $this->precision_step) {
                $document = $allocations[$index]['document'] ?? null;
                $portion = $document ? min($amount, $left) : $amount;

                $this->bookPortion($part, round($portion, 4), $document);

                $amount = round($amount - $portion, 4);

                if ($document) {
                    $left = round($left - $portion, 4);

                    if ($left <= $this->precision_step) {
                        $index++;
                        $left = $allocations[$index]['amount'] ?? 0;
                    }
                }
            }
        }
    }

    protected function bookPortion(array $part, float $amount, ?Document $document): void
    {
        $voucher = $this->model;
        $receipt = $voucher->isReceipt();
        $cheque = $part['cheque'];

        $payment_method = match ($part['method']) {
            'cheque', 'spent_cheque' => PaymentMethods::cheque(),
            'transfer' => PaymentMethods::transfer(),
            default => PaymentMethods::cash(),
        };

        $reference = $cheque
            ? trans('cheques::general.cheque_reference', ['number' => $cheque->number])
            : ($part['method'] === 'transfer' ? $voucher->transfer_reference : null);

        $request = [
            'company_id' => company_id(),
            'type' => $receipt ? Transaction::INCOME_TYPE : Transaction::EXPENSE_TYPE,
            'number' => $this->getNextTransactionNumber(),
            'account_id' => $part['account_id'],
            'paid_at' => $voucher->paid_at->toDateString() . ' ' . now()->format('H:i:s'),
            'amount' => $amount,
            'currency_code' => $voucher->currency_code,
            'currency_rate' => $voucher->currency_rate,
            'contact_id' => $voucher->contact_id,
            'payment_method' => $payment_method,
            'reference' => $reference,
            'description' => trim($voucher->number . ' ' . $voucher->description),
            'created_from' => 'cheques::voucher',
            'created_by' => $voucher->created_by,
        ];

        if ($document) {
            $transaction = $this->dispatch(new CreateBankingDocumentTransaction($document, $request));

            $document->refresh();
        } else {
            $request['category_id'] = $receipt ? setting('default.income_category') : setting('default.expense_category');

            $transaction = $this->dispatch(new CreateTransaction($request));
        }

        $this->track($transaction, $part['method'], $cheque, $document);

        if ($part['method'] !== 'discount') {
            return;
        }

        // Discount counter entry: keeps the cash box balance, books the discount as expense/income
        $counter = array_merge($request, [
            'type' => $receipt ? Transaction::EXPENSE_TYPE : Transaction::INCOME_TYPE,
            'number' => $this->getNextTransactionNumber(),
            'category_id' => $receipt ? Categories::salesDiscount() : Categories::purchaseDiscount(),
            'description' => trans('cheques::general.discount_of', ['number' => $voucher->number]),
        ]);

        $transaction = $this->dispatch(new CreateTransaction($counter));

        $this->track($transaction, 'discount', null, null);
    }

    protected function track(Transaction $transaction, string $method, ?Cheque $cheque, ?Document $document): void
    {
        VoucherTransaction::create([
            'company_id' => company_id(),
            'voucher_id' => $this->model->id,
            'transaction_id' => $transaction->id,
            'method' => $method,
            'cheque_id' => $cheque?->id,
            'document_id' => $document?->id,
            'created_from' => $this->model->created_from,
            'created_by' => $this->model->created_by,
        ]);
    }

    protected function log(Cheque $cheque, string $type, ?string $from, $account_id, $contact_id = null): void
    {
        Operation::create([
            'company_id' => company_id(),
            'cheque_id' => $cheque->id,
            'type' => $type,
            'number' => Numbers::nextOperation(),
            'from_status' => $from,
            'to_status' => Cheque::TRANSITIONS[$type][2],
            'operated_at' => $this->model->paid_at,
            'account_id' => $account_id,
            'contact_id' => $contact_id ?: $this->model->contact_id,
            'voucher_id' => $this->model->id,
            'description' => $this->model->number,
            'created_from' => $this->model->created_from,
            'created_by' => $this->model->created_by,
        ]);
    }

    protected function validateSayad(?string $sayad_id): void
    {
        if (empty($sayad_id)) {
            return;
        }

        if (! preg_match('/^\d{16}$/', $sayad_id)) {
            throw new Exception(trans('cheques::general.errors.sayad_format'));
        }
    }
}
