<?php

namespace App\Http\Controllers\Settings;

use App\Abstracts\Http\SettingController;
use App\Utilities\PostalLabels;

class PostalLabel extends SettingController
{
    public function edit()
    {
        $templates = PostalLabels::TEMPLATES;

        $template = PostalLabels::defaultTemplate();

        $enabled = PostalLabels::enabled();

        $sender = PostalLabels::sender();

        return view('settings.postal_label.edit', compact('templates', 'template', 'enabled', 'sender'));
    }
}
