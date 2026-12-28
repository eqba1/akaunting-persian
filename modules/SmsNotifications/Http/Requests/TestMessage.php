<?php

namespace Modules\SmsNotifications\Http\Requests;

use App\Abstracts\Http\FormRequest;
use Modules\SmsNotifications\Support\IranianMobile;

class TestMessage extends FormRequest
{
    public function authorize()
    {
        return user()->can('update-sms-notifications-settings');
    }

    protected function prepareForValidation()
    {
        parent::prepareForValidation();

        $this->merge([
            'receptor' => IranianMobile::normalize((string) $this->input('receptor', '')) ?? '',
            'receptor_typed' => (string) $this->input('receptor', ''),
        ]);
    }

    public function rules()
    {
        return [
            'receptor' => ['required', 'regex:/^09\d{9}$/'],
            'message' => 'nullable|string|max:500',
        ];
    }

    public function messages()
    {
        return [
            'receptor.required' => trans('sms-notifications::general.settings.invalid_mobile'),
            'receptor.regex' => trans('sms-notifications::general.settings.invalid_mobile'),
        ];
    }
}
