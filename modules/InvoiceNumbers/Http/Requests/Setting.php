<?php

namespace Modules\InvoiceNumbers\Http\Requests;

use App\Abstracts\Http\FormRequest;

class Setting extends FormRequest
{
    public function authorize()
    {
        return user()->can('update-invoice-numbers-settings');
    }

    public function rules()
    {
        $digits = config('invoice-numbers.digits');

        return [
            'random' => 'required|boolean',
            'digits' => 'required|integer|min:' . $digits['min'] . '|max:' . $digits['max'],
        ];
    }

    public function attributes()
    {
        return [
            'digits' => trans('invoice-numbers::general.settings.digits'),
        ];
    }
}
