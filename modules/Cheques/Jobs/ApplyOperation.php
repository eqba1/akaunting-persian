<?php

namespace Modules\Cheques\Jobs;

use App\Abstracts\Job;
use App\Interfaces\Job\HasOwner;
use App\Interfaces\Job\HasSource;
use App\Interfaces\Job\ShouldCreate;
use App\Jobs\Banking\CreateTransfer;
use App\Jobs\Banking\DeleteTransaction;
use App\Models\Banking\Account;
use Exception;
use Modules\Cheques\Models\Cheque;
use Modules\Cheques\Models\ChequeLeaf;
use Modules\Cheques\Models\IntermediateAccount;
use Modules\Cheques\Models\Operation;
use Modules\Cheques\Support\Guard;
use Modules\Cheques\Support\IntermediateAccounts;
use Modules\Cheques\Support\Numbers;
use Modules\Cheques\Support\PaymentMethods;

/**
 * C-01..C-10: manual cheque operations and their bookkeeping.
 *
 *  deposit        اسناد دریافتنی / واخواستی  → در جریان وصول
 *  clear          در جریان وصول              → بانک
 *  bounce         در جریان وصول              → اسناد واخواستی
 *  cash           اسناد دریافتنی             → صندوق / بانک
 *  return_from_spend  payment to vendor reversed, cheque back in hand
 *  refund         receipt reversed (invoice reopens), cheque handed back
 *  clear_issued   بانک                       → اسناد پرداختنی
 *  refund_issued  payment reversed (bill reopens), leaf voided
 */
class ApplyOperation extends Job implements HasOwner, HasSource, ShouldCreate
{
    protected Cheque $cheque;

    public function __construct(Cheque $cheque, $request)
    {
        $this->cheque = $cheque;

        parent::__construct($request);
    }

    public function handle(): Operation
    {
        $type = (string) $this->request->get('type');
        $cheque = $this->cheque;

        if (! in_array($type, Cheque::MANUAL_OPERATIONS, true) || ! $cheque->canApply($type)) {
            throw new Exception(trans('cheques::general.errors.invalid_operation', ['number' => $cheque->number]));
        }

        $account = null;

        if (in_array($type, Cheque::OPERATIONS_WITH_ACCOUNT, true)) {
            $account = Account::find($this->request->get('account_id'));

            if (! $account || in_array($account->id, IntermediateAccounts::ids(), true)) {
                throw new Exception(trans('cheques::general.errors.account_required'));
            }
        }

        $date = \Modules\Cheques\Support\Dates::toGregorian($this->request->get('operated_at') ?: now()->toDateString());

        \DB::transaction(function () use ($type, $cheque, $account, $date) {
            $from_status = $cheque->status;
            $transfer = null;
            $account_id = $account?->id ?? $cheque->location_account_id;
            $contact_id = $cheque->contact_id;
            $currency = $cheque->currency_code;

            switch ($type) {
                case Cheque::OP_DEPOSIT:
                    $from_role = $from_status === Cheque::BOUNCED ? IntermediateAccount::PROTESTED : IntermediateAccount::RECEIVABLE;
                    $transfer = $this->transfer(
                        IntermediateAccounts::get($from_role, $currency)->id,
                        IntermediateAccounts::get(IntermediateAccount::IN_COLLECTION, $currency)->id,
                        $date
                    );
                    $cheque->location_account_id = $account->id;
                    break;

                case Cheque::OP_CLEAR:
                    $transfer = $this->transfer(
                        IntermediateAccounts::get(IntermediateAccount::IN_COLLECTION, $currency)->id,
                        $cheque->location_account_id,
                        $date
                    );
                    break;

                case Cheque::OP_BOUNCE:
                    $transfer = $this->transfer(
                        IntermediateAccounts::get(IntermediateAccount::IN_COLLECTION, $currency)->id,
                        IntermediateAccounts::get(IntermediateAccount::PROTESTED, $currency)->id,
                        $date
                    );
                    break;

                case Cheque::OP_CASH:
                    $transfer = $this->transfer(
                        IntermediateAccounts::get(IntermediateAccount::RECEIVABLE, $currency)->id,
                        $account->id,
                        $date
                    );
                    $cheque->location_account_id = $account->id;
                    break;

                case Cheque::OP_RETURN_FROM_SPEND:
                    $contact_id = $cheque->holder_contact_id;
                    $this->reverse($cheque, 'spent_cheque');
                    $cheque->holder_contact_id = null;
                    $account_id = $cheque->operations()->where('type', Cheque::OP_RECEIVE)->value('account_id');
                    $cheque->location_account_id = $account_id;
                    break;

                case Cheque::OP_REFUND:
                    if ($from_status === Cheque::BOUNCED) {
                        // the amount sits in protested documents; bring it back before reversing the receipt
                        $transfer = $this->transfer(
                            IntermediateAccounts::get(IntermediateAccount::PROTESTED, $currency)->id,
                            IntermediateAccounts::get(IntermediateAccount::RECEIVABLE, $currency)->id,
                            $date
                        );
                    }
                    $this->reverse($cheque, 'cheque');
                    break;

                case Cheque::OP_CLEAR_ISSUED:
                    $transfer = $this->transfer(
                        $cheque->location_account_id,
                        IntermediateAccounts::get(IntermediateAccount::PAYABLE, $currency)->id,
                        $date
                    );
                    break;

                case Cheque::OP_REFUND_ISSUED:
                    $this->reverse($cheque, 'cheque');
                    if ($cheque->leaf_id) {
                        ChequeLeaf::where('id', $cheque->leaf_id)->update(['status' => ChequeLeaf::VOID]);
                    }
                    break;
            }

            $cheque->status = Cheque::TRANSITIONS[$type][2];
            $cheque->save();

            $this->model = Operation::create([
                'company_id' => company_id(),
                'cheque_id' => $cheque->id,
                'type' => $type,
                'number' => Numbers::nextOperation(),
                'from_status' => $from_status,
                'to_status' => $cheque->status,
                'operated_at' => $date,
                'account_id' => $account_id,
                'contact_id' => $contact_id,
                'transfer_id' => $transfer?->id,
                'description' => $this->request->get('description'),
                'created_from' => $this->request->get('created_from'),
                'created_by' => $this->request->get('created_by'),
            ]);
        });

        return $this->model;
    }

    protected function transfer($from_account_id, $to_account_id, string $date)
    {
        $cheque = $this->cheque;

        return $this->dispatch(new CreateTransfer([
            'company_id' => company_id(),
            'from_account_id' => $from_account_id,
            'to_account_id' => $to_account_id,
            'transferred_at' => $date . ' ' . now()->format('H:i:s'),
            'amount' => $cheque->amount,
            'description' => trim(trans('cheques::general.operations.' . $this->request->get('type'))
                . ' - ' . trans('cheques::general.cheque_reference', ['number' => $cheque->number])
                . ' ' . $this->request->get('description')),
            'payment_method' => PaymentMethods::cheque(),
            'reference' => trans('cheques::general.cheque_reference', ['number' => $cheque->number]),
            'created_from' => 'cheques::operation',
            'created_by' => $this->request->get('created_by'),
        ]));
    }

    /**
     * Deletes the voucher transactions booked for this cheque, which reopens the
     * related invoice/bill through the core transaction observer.
     */
    protected function reverse(Cheque $cheque, string $method): void
    {
        Guard::allow(function () use ($cheque, $method) {
            foreach ($cheque->voucher_transactions()->where('method', $method)->with('transaction')->get() as $link) {
                if ($link->transaction) {
                    $this->dispatch(new DeleteTransaction($link->transaction));
                }

                $link->delete();
            }
        });
    }
}
