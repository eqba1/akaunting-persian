<?php

namespace Modules\Cheques\Listeners;

use App\Events\Banking\TransactionDeleting as Event;
use Exception;
use Modules\Cheques\Models\VoucherTransaction;
use Modules\Cheques\Support\Guard;

class ProtectTransactions
{
    public function handle(Event $event)
    {
        if (Guard::allowed()) {
            return;
        }

        $link = VoucherTransaction::with('voucher')->where('transaction_id', $event->transaction->id)->first();

        if ($link) {
            throw new Exception(trans('cheques::general.errors.protected_transaction', ['number' => $link->voucher?->number]));
        }
    }
}
