<?php

namespace Modules\Cheques\Listeners;

use App\Events\Banking\TransferDeleting as Event;
use Exception;
use Modules\Cheques\Models\Operation;
use Modules\Cheques\Support\Guard;

class ProtectTransfers
{
    public function handle(Event $event)
    {
        if (Guard::allowed()) {
            return;
        }

        if (Operation::where('transfer_id', $event->transfer->id)->exists()) {
            throw new Exception(trans('cheques::general.errors.protected_transfer'));
        }
    }
}
