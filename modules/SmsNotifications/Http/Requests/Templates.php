<?php

namespace Modules\SmsNotifications\Http\Requests;

use App\Abstracts\Http\FormRequest;
use Modules\SmsNotifications\Support\SmsSettings;

/** On/off and text of every automatic SMS (the templates page). */
class Templates extends FormRequest
{
    public function authorize()
    {
        return user()->can('update-sms-notifications-settings');
    }

    protected function prepareForValidation()
    {
        $patterns = [];

        foreach ((array) $this->input('patterns', []) as $event => $code) {
            $patterns[$event] = trim((string) $code);
        }

        $this->merge(['patterns' => $patterns]);
    }

    public function rules()
    {
        $rules = [];

        foreach (SmsSettings::EVENTS as $event) {
            $rules['events.' . $event] = 'required|boolean';
            $rules['templates.' . $event] = 'required|string|max:1000';
            // An IPPanel pattern code (letters, digits, - and _), or empty to send the text.
            $rules['patterns.' . $event] = ['nullable', 'string', 'regex:/^[A-Za-z0-9_-]{2,64}$/'];
        }

        return $rules;
    }

    public function attributes()
    {
        $attributes = [];

        foreach (SmsSettings::EVENTS as $event) {
            $attributes['templates.' . $event] = trans('sms-notifications::general.templates_page.events.' . $event);
            $attributes['patterns.' . $event] = trans('sms-notifications::general.templates_page.pattern') . ' — ' . trans('sms-notifications::general.templates_page.events.' . $event);
        }

        return $attributes;
    }
}
