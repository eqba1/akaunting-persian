<?php

namespace Modules\BankTransfer\Http\Requests;

use App\Abstracts\Http\FormRequest;
use App\Utilities\Jalali;
use Illuminate\Contracts\Validation\Validator;
use Modules\BankTransfer\Support\IranianBanking;

/** A customer's card-to-card declaration, validated entirely on the server. */
class Submission extends FormRequest
{
    public function authorize()
    {
        return true;
    }

    protected function prepareForValidation()
    {
        $amount = Jalali::toLatinDigits((string) $this->input('amount', ''));
        $amount = preg_replace('/[\s,٬]|ریال|تومان/u', '', $amount);

        $paid_at = trim(Jalali::toLatinDigits((string) $this->input('paid_at', '')));
        $paid_at = str_replace('/', '-', $paid_at);

        if (preg_match('/^\d{4}-\d{1,2}-\d{1,2}$/', $paid_at)) {
            // Jalali years are converted; Gregorian passes through (App\Utilities\Jalali::toGregorian).
            $paid_at = Jalali::toGregorian($paid_at) ?? $paid_at;
        }

        $this->merge([
            'amount' => $amount !== '' ? $amount : null,
            'paid_at' => $paid_at !== '' ? $paid_at : null,
            'payer_name' => trim((string) $this->input('payer_name', '')) ?: null,
            'reference' => IranianBanking::digits($this->input('reference')) ?: null,
            'payer_card_last4' => IranianBanking::digits($this->input('payer_card_last4')) ?: null,
            'receipt_text' => trim((string) $this->input('receipt_text', '')),
        ]);
    }

    /**
     * The customer picks the card they paid to and pastes the text of their bank receipt. Amount, date
     * and payer default to the invoice balance, today and the invoice contact; there is no image upload.
     */
    public function rules()
    {
        return [
            'bank_account_id' => 'required|integer',
            'receipt_text' => 'required|string|min:5|max:2000',
            'amount' => ['nullable', 'regex:/^\d{1,13}(\.\d{1,4})?$/', 'not_regex:/^0+(\.0+)?$/'],
            'paid_at' => 'nullable|date_format:Y-m-d|before_or_equal:today|after:' . now()->subYear()->toDateString(),
            'payer_name' => 'nullable|string|max:100',
            'reference' => ['nullable', 'regex:/^[0-9A-Za-z]{4,64}$/'],
            'payer_card_last4' => ['nullable', 'regex:/^\d{4}$/'],
        ];
    }

    public function attributes()
    {
        return trans('bank-transfer::general.fields');
    }

    /** The form lives inside a dynamic payment card that cannot render error bags: flash instead. */
    protected function failedValidation(Validator $validator)
    {
        flash(implode(' ', $validator->errors()->all()))->error()->important();

        parent::failedValidation($validator);
    }

    /** @return array{amount: ?string, paid_at: ?string, payer_name: ?string, bank_account_id: int, reference: ?string, payer_card_last4: ?string, receipt_text: string} */
    public function declaration(): array
    {
        return [
            'amount' => $this->input('amount') !== null ? bcadd((string) $this->input('amount'), '0', 4) : null,
            'paid_at' => $this->input('paid_at'),
            'payer_name' => $this->input('payer_name'),
            'bank_account_id' => (int) $this->input('bank_account_id'),
            'reference' => $this->input('reference'),
            'payer_card_last4' => $this->input('payer_card_last4'),
            'receipt_text' => $this->input('receipt_text'),
        ];
    }
}
