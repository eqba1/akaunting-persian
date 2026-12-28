<?php

namespace Modules\Cheques\Listeners;

use App\Events\Menu\AdminCreated as Event;
use App\Traits\Permissions;

class AddAdminMenu
{
    use Permissions;

    public function handle(Event $event)
    {
        $items = [
            ['cheques.process', 'cheques::general.menu.process', 'read-cheques-process'],
            ['cheques.vouchers.index', 'cheques::general.menu.receipts', 'read-cheques-vouchers', ['type' => 'receipt']],
            ['cheques.vouchers.index', 'cheques::general.menu.payments', 'read-cheques-vouchers', ['type' => 'payment']],
            ['cheques.cheques.index', 'cheques::general.menu.cheques', 'read-cheques-cheques'],
            ['cheques.cheques.search', 'cheques::general.menu.search', 'read-cheques-cheques'],
            ['cheques.cheque-books.index', 'cheques::general.menu.books', 'read-cheques-cheque-books'],
            ['cheques.bank-details.index', 'cheques::general.menu.bank_details', 'read-cheques-bank-details'],
            ['cheques.overview', 'cheques::general.menu.overview', 'read-cheques-overview'],
        ];

        $title = trim(trans('cheques::general.menu.treasury'));

        if (! $this->canAccessMenuItem($title, array_unique(array_column($items, 2)))) {
            return;
        }

        $event->menu->dropdown($title, function ($sub) use ($items) {
            $order = 10;

            foreach ($items as $item) {
                $label = trim(trans($item[1]));

                if ($this->canAccessMenuItem($label, $item[2])) {
                    $sub->route($item[0], $label, $item[3] ?? [], $order, ['icon' => '']);
                }

                $order += 10;
            }
        }, 55, [
            'title' => $title,
            'icon' => 'request_quote',
        ]);
    }
}
