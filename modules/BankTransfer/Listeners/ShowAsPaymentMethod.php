<?php

namespace Modules\BankTransfer\Listeners;

use App\Events\Module\PaymentMethodShowing as Event;
use Modules\BankTransfer\Support\BankTransferSettings;

class ShowAsPaymentMethod
{
    public function handle(Event $event): void
    {
        $settings = BankTransferSettings::current();

        if (! $settings->usable()) {
            return;
        }

        $event->modules->payment_methods[] = [
            'code' => BankTransferSettings::METHOD_CODE,
            'name' => $settings->name(),
            'customer' => 1,
            'order' => $settings->order(),
            'description' => '',
        ];
    }
}
