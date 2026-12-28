<?php

namespace Modules\SmsNotifications\Listeners;

use App\Events\Menu\SettingsCreated as Event;
use App\Traits\Modules;
use App\Traits\Permissions;

class ShowInSettingsMenu
{
    use Modules, Permissions;

    public function handle(Event $event): void
    {
        if (! $this->moduleIsEnabled('sms-notifications')) {
            return;
        }

        $title = trans('sms-notifications::general.name');

        if ($this->canAccessMenuItem($title, ['read-sms-notifications-settings', 'read-sms-notifications-messages'])) {
            $event->menu->route('sms-notifications.settings.edit', $title, [], 92, [
                'icon' => 'sms',
                'search_keywords' => trans('sms-notifications::general.description'),
            ]);
        }

        $templates = trans('sms-notifications::general.templates_page.title');

        if ($this->canAccessMenuItem($templates, 'read-sms-notifications-settings')) {
            $event->menu->route('sms-notifications.templates.edit', $templates, [], 93, [
                'icon' => 'textsms',
                'search_keywords' => trans('sms-notifications::general.templates_page.description'),
            ]);
        }
    }
}
