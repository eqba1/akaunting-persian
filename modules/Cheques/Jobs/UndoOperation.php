<?php

namespace Modules\Cheques\Jobs;

use App\Abstracts\Job;
use App\Interfaces\Job\ShouldDelete;
use App\Jobs\Banking\DeleteTransfer;
use Exception;
use Modules\Cheques\Models\Cheque;
use Modules\Cheques\Models\Operation;
use Modules\Cheques\Support\Guard;

/**
 * A-03: undo the last transfer-based operation of a cheque.
 */
class UndoOperation extends Job implements ShouldDelete
{
    public function handle(): bool
    {
        /** @var Cheque $cheque */
        $cheque = $this->model;

        if (! $cheque->canUndoLastOperation()) {
            throw new Exception(trans('cheques::general.errors.cannot_undo'));
        }

        $operation = $cheque->last_operation;

        \DB::transaction(function () use ($cheque, $operation) {
            if ($operation->transfer) {
                Guard::allow(fn () => $this->dispatch(new DeleteTransfer($operation->transfer)));
            }

            $operation->delete();

            $previous = Operation::where('cheque_id', $cheque->id)
                ->whereNotNull('account_id')
                ->whereIn('type', [Cheque::OP_RECEIVE, Cheque::OP_DEPOSIT, Cheque::OP_CASH, Cheque::OP_ISSUE, Cheque::OP_RETURN_FROM_SPEND])
                ->orderByDesc('id')
                ->first();

            $cheque->status = $operation->from_status;
            $cheque->location_account_id = $previous?->account_id ?? $cheque->location_account_id;
            $cheque->save();
        });

        return true;
    }
}
