<?php

namespace Modules\Cheques\Http\Requests;

use App\Abstracts\Http\FormRequest;

class Voucher extends FormRequest
{
    use ConvertsJalaliDates;

    protected $jalali_dates = ['paid_at', 'cheques.*.due_at', 'issued_cheques.*.due_at'];

    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        return [
            'type' => 'required|in:receipt,payment',
            'contact_id' => 'required|integer',
            'paid_at' => 'required|date',
            'account_id' => 'required|integer',
            'currency_code' => 'required|string|currency',
            'currency_rate' => 'nullable|numeric|gt:0',
            'cash_amount' => 'nullable|numeric|min:0',
            'transfer_amount' => 'nullable|numeric|min:0',
            'transfer_account_id' => 'nullable|integer',
            'discount' => 'nullable|numeric|min:0',
            'description' => 'nullable|string|max:1000',
            'documents' => 'nullable|array',
            'documents.*.document_id' => 'nullable|integer',
            'documents.*.amount' => 'nullable|numeric|min:0',
            'cheques' => 'nullable|array',
            'cheques.*.amount' => 'nullable|numeric|min:0',
            'cheques.*.due_at' => 'nullable|date',
            'cheques.*.sayad_id' => 'nullable|digits:16',
            'issued_cheques' => 'nullable|array',
            'issued_cheques.*.leaf_id' => 'nullable|integer',
            'issued_cheques.*.amount' => 'nullable|numeric|min:0',
            'issued_cheques.*.due_at' => 'nullable|date',
            'issued_cheques.*.sayad_id' => 'nullable|digits:16',
            'spent_cheque_ids' => 'nullable|array',
            'spent_cheque_ids.*' => 'integer',
        ];
    }
}
