<?php

namespace Modules\Cheques\Http\Requests;

use App\Abstracts\Http\FormRequest;

class ChequeBook extends FormRequest
{
    use ConvertsJalaliDates;

    protected $jalali_dates = ['received_at'];

    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        return [
            'account_id' => 'required|integer',
            'serial_start' => 'required|digits_between:1,20',
            'leaves_count' => 'required|integer|min:1|max:500',
            'received_at' => 'required|date',
            'sayad_ids' => 'nullable|string',
            'description' => 'nullable|string|max:1000',
        ];
    }
}
