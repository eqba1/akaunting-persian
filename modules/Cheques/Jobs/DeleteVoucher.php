<?php

namespace Modules\Cheques\Jobs;

use App\Abstracts\Job;
use App\Interfaces\Job\ShouldDelete;
use App\Jobs\Banking\DeleteTransaction;
use Exception;
use Modules\Cheques\Models\Cheque;
use Modules\Cheques\Models\ChequeLeaf;
use Modules\Cheques\Models\Operation;
use Modules\Cheques\Models\Voucher;
use Modules\Cheques\Support\Guard;

/**
 * A-03: removing a voucher reverses every transaction it booked. Allowed only while
 * none of its cheques has moved on since the voucher.
 */
class DeleteVoucher extends Job implements ShouldDelete
{
    public function handle(): bool
    {
        /** @var Voucher $voucher */
        $voucher = $this->model;

        $this->authorize();

        \DB::transaction(function () use ($voucher) {
            Guard::allow(function () use ($voucher) {
                foreach ($voucher->voucher_transactions()->with('transaction')->get() as $link) {
                    if ($link->transaction) {
                        $this->dispatch(new DeleteTransaction($link->transaction));
                    }

                    $link->delete();
                }
            });

            // Spent cheques go back to the cash box
            foreach (Operation::where('voucher_id', $voucher->id)->where('type', Cheque::OP_SPEND)->get() as $operation) {
                $operation->cheque?->update(['status' => $operation->from_status, 'holder_contact_id' => null]);
                $operation->delete();
            }

            foreach ($voucher->cheques as $cheque) {
                if ($cheque->leaf_id) {
                    ChequeLeaf::where('id', $cheque->leaf_id)->update(['status' => ChequeLeaf::UNUSED, 'cheque_id' => null]);
                }

                $cheque->operations()->delete();
                $cheque->delete();
            }

            $voucher->allocations()->delete();
            $voucher->delete();
        });

        return true;
    }

    public function authorize(): void
    {
        $voucher = $this->model;

        foreach ($voucher->cheques as $cheque) {
            if ($cheque->operations()->count() > 1) {
                throw new Exception(trans('cheques::general.errors.voucher_locked', ['number' => $cheque->number]));
            }
        }

        foreach (Operation::where('voucher_id', $voucher->id)->where('type', Cheque::OP_SPEND)->get() as $operation) {
            if ($operation->cheque && $operation->cheque->last_operation?->id !== $operation->id) {
                throw new Exception(trans('cheques::general.errors.voucher_locked', ['number' => $operation->cheque->number]));
            }
        }
    }
}
