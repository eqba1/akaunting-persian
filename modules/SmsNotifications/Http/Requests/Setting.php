<?php

namespace Modules\SmsNotifications\Http\Requests;

use App\Abstracts\Http\FormRequest;
use Illuminate\Validation\Validator;
use Modules\SmsNotifications\Support\SmsSettings;

class Setting extends FormRequest
{
    public function authorize()
    {
        return user()->can('update-sms-notifications-settings');
    }

    protected function prepareForValidation()
    {
        parent::prepareForValidation();

        $this->merge([
            'provider' => (string) $this->input('provider', SmsSettings::current()->provider()),
            'mode' => (string) $this->input('mode', SmsSettings::current()->mode()),
            'api_key' => trim((string) $this->input('api_key', '')),
            'ippanel_api_key' => trim((string) $this->input('ippanel_api_key', '')),
            'sender' => self::latinDigits(preg_replace('/\s+/u', '', (string) $this->input('sender', ''))),
        ]);
    }

    public function rules()
    {
        return [
            'enabled' => 'required|boolean',
            'provider' => 'required|in:' . implode(',', SmsSettings::PROVIDERS),
            'mode' => 'required|in:' . SmsSettings::MODE_LIVE . ',' . SmsSettings::MODE_MOCK,
            // Printable ASCII without spaces (Kavenegar puts the key in the URL path).
            'api_key' => ['nullable', 'string', 'regex:/^[\x21-\x7E]{10,200}$/'],
            'ippanel_api_key' => ['nullable', 'string', 'regex:/^[\x21-\x7E]{10,400}$/'],
            // IPPanel has no default line, so its sender number is required when SMS is on.
            'sender' => [
                $this->input('provider') === 'ippanel' && $this->boolean('enabled') ? 'required' : 'nullable',
                'string',
                'regex:/^\+?\d{4,20}$/',
            ],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($this->input('mode') === SmsSettings::MODE_MOCK && ! SmsSettings::mockAvailable((string) $this->input('provider'))) {
                $validator->errors()->add('mode', trans('sms-notifications::general.settings.mode_mock_unavailable'));
            }
        });
    }

    public function attributes()
    {
        return [
            'provider' => trans('sms-notifications::general.settings.provider_label'),
            'mode' => trans('sms-notifications::general.settings.mode'),
            'api_key' => trans('sms-notifications::general.settings.api_key'),
            'ippanel_api_key' => trans('sms-notifications::general.settings.ippanel_api_key'),
            'sender' => trans('sms-notifications::general.settings.sender'),
        ];
    }

    public static function latinDigits(string $value): string
    {
        return strtr($value, [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);
    }
}
