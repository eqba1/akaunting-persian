<?php

namespace Modules\InvoiceNumbers\Listeners;

use App\Events\Menu\SettingsCreated as Event;

class ShowInSettingsMenu
{
    public function handle(Event $event): void
    {
        // Numbering is configured inside the core invoice settings page. Keeping a second
        // settings-menu destination made two screens look like separate sources of truth.
    }
}
