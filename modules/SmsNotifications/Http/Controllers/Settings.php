<?php

namespace Modules\SmsNotifications\Http\Controllers;

use App\Abstracts\Http\Controller;
use Modules\SmsNotifications\Http\Requests\Setting as Request;
use Modules\SmsNotifications\Http\Requests\Templates as TemplatesRequest;
use Modules\SmsNotifications\Http\Requests\TestMessage;
use Modules\SmsNotifications\Models\Message;
use Modules\SmsNotifications\Services\Outbox;
use Modules\SmsNotifications\Support\SmsSettings;

class Settings extends Controller
{
    public function __construct()
    {
        parent::__construct();

        // The templates page is part of the settings (not one of the CRUD method names).
        $this->middleware('permission:read-sms-notifications-settings')->only('templates');
        $this->middleware('permission:update-sms-notifications-settings')->only('saveTemplates');
    }

    public function edit()
    {
        $settings = SmsSettings::current();

        $counts = Message::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return view('sms-notifications::settings.edit', compact('settings', 'counts'));
    }

    public function update(Request $request)
    {
        $settings = SmsSettings::current();

        $provider = (string) $request->input('provider');
        $enabled = $request->boolean('enabled');

        // One key per service: switching back and forth never loses or mixes them up.
        $keys = [
            'kavenegar' => (string) $request->input('api_key', ''),
            'ippanel' => (string) $request->input('ippanel_api_key', ''),
        ];

        if ($enabled && $keys[$provider] === '' && ! $settings->hasApiKey($provider)) {
            return redirect()->route('sms-notifications.settings.edit')
                ->withErrors([$provider === 'kavenegar' ? 'api_key' : 'ippanel_api_key' => trans('sms-notifications::general.settings.api_key_required')])
                ->withInput($request->except(['api_key', 'ippanel_api_key']));
        }

        setting()->set([
            SmsSettings::PREFIX . 'enabled' => $enabled ? '1' : '0',
            SmsSettings::PREFIX . 'provider' => $provider,
            SmsSettings::PREFIX . 'mode' => (string) $request->input('mode'),
            SmsSettings::PREFIX . 'sender' => (string) $request->input('sender', ''),
        ]);

        foreach ($keys as $code => $key) {
            if ($key !== '') {
                setting()->set(SmsSettings::apiKeySetting($code), SmsSettings::encrypt($key));
            }
        }

        setting()->save();

        flash(trans('sms-notifications::general.settings.saved'))->success();

        return redirect()->route('sms-notifications.settings.edit');
    }

    /** Every automatic SMS: on/off and its text. */
    public function templates()
    {
        $settings = SmsSettings::current();

        return view('sms-notifications::settings.templates', compact('settings'));
    }

    public function saveTemplates(TemplatesRequest $request)
    {
        $values = [];

        foreach (SmsSettings::EVENTS as $event) {
            $values[SmsSettings::PREFIX . 'events.' . $event] = $request->boolean('events.' . $event) ? '1' : '0';
            $values[SmsSettings::PREFIX . 'templates.' . $event] = (string) $request->input('templates.' . $event);
            $values[SmsSettings::PREFIX . 'ippanel_patterns.' . $event] = (string) $request->input('patterns.' . $event, '');
        }

        setting()->set($values);
        setting()->save();

        flash(trans('sms-notifications::general.templates_page.saved'))->success();

        return redirect()->route('sms-notifications.templates.edit');
    }

    public function test(TestMessage $request, Outbox $outbox)
    {
        $settings = SmsSettings::current();

        if (! $settings->hasApiKey()) {
            return redirect()->route('sms-notifications.settings.edit')
                ->withErrors(['receptor' => trans('sms-notifications::general.settings.test_not_configured')])
                ->withInput($request->only('message'));
        }

        $text = trim((string) $request->input('message', ''));

        if ($text === '') {
            $text = trans('sms-notifications::general.settings.test_default', ['company' => (string) setting('company.name')]);
        }

        $message = $outbox->sendTest((string) $request->input('receptor'), $text, user()?->id);

        $result = trans('sms-notifications::general.settings.test_result', [
            'receptor' => $message->maskedReceptor(),
            'status' => trans('sms-notifications::general.statuses.' . $message->status),
        ]);

        if (in_array($message->status, [Message::SENT, Message::DELIVERED], true)) {
            flash($result)->success();
        } elseif ($message->status === Message::UNKNOWN) {
            flash($result . ' ' . Messages::errorText($message))->warning()->important();
        } else {
            flash($result . ' ' . Messages::errorText($message))->error()->important();
        }

        return redirect()->route('sms-notifications.settings.edit');
    }
}
