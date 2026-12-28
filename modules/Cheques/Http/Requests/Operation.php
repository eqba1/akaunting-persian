<?php

namespace Modules\Cheques\Http\Requests;

use App\Abstracts\Http\FormRequest;

class Operation extends FormRequest
{
    use ConvertsJalaliDates;

    protected $jalali_dates = ['operated_at'];

    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        return [
            'type' => 'required|string',
            'operated_at' => 'required|date',
            'account_id' => 'nullable|integer',
            'description' => 'nullable|string|max:1000',
        ];
    }
}
