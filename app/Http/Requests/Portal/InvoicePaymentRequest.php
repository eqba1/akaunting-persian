<?php

namespace App\Http\Requests\Portal;

use App\Abstracts\Http\FormRequest;
use App\Utilities\InvoicePaymentOptions;
use App\Utilities\Jalali;
use App\Utilities\SellerAccounts;
use Illuminate\Contracts\Validation\Validator;

/** A customer's cash, cheque or bank-transfer declaration, validated entirely on the server. */
class InvoicePaymentRequest extends FormRequest
{
    public function authorize()
    {
        return true;
    }

    protected function prepareForValidation()
    {
        $amount = Jalali::toLatinDigits((string) $this->input('amount', ''));
        $amount = preg_replace('/[\s,٬]|ریال|تومان/u', '', $amount);

        $digits = fn ($key) => preg_replace('/\D/', '', Jalali::toLatinDigits((string) $this->input($key, ''))) ?: null;
        $text = fn ($key) => trim((string) $this->input($key, '')) ?: null;

        $this->merge([
            'payment_method' => (string) $this->input('payment_method', ''),
            'amount' => $amount,
            'paid_at' => $this->toDate('paid_at'),
            'due_at' => $this->toDate('due_at'),
            'reference' => preg_replace('/[^0-9A-Za-z]/', '', Jalali::toLatinDigits((string) $this->input('reference', ''))) ?: null,
            'cheque_number' => $digits('cheque_number'),
            'sayad_id' => $digits('sayad_id'),
            'bank_name' => $text('bank_name'),
            'owner_name' => $text('owner_name'),
            'payer_name' => $text('payer_name'),
            'note' => $text('note'),
            'destination_account_id' => $digits('destination_account_id'),
            'receipt_text' => trim((string) $this->input('receipt_text', '')) ?: null,
        ]);
    }

    public function rules()
    {
        $option = InvoicePaymentOptions::optionOf($this->input('payment_method'));

        $rules = [
            'payment_method' => 'required|string|max:100',
            // A transfer is declared by its receipt text alone: the amount then defaults to the balance.
            'amount' => [$option === InvoicePaymentOptions::BANK_TRANSFER ? 'nullable' : 'required', 'regex:/^\d{1,13}(\.\d{1,4})?$/', 'not_regex:/^0+(\.0+)?$/'],
            'note' => 'nullable|string|max:500',
        ];

        return $rules + match ($option) {
            InvoicePaymentOptions::CHEQUE => [
                'cheque_number' => 'required|string|max:20',
                'sayad_id' => ['required', 'regex:/^\d{16}$/'],
                'bank_name' => 'required|string|max:100',
                'due_at' => 'required|date_format:Y-m-d|after:' . now()->subYear()->toDateString() . '|before:' . now()->addYears(2)->toDateString(),
                'owner_name' => 'nullable|string|max:100',
            ],
            InvoicePaymentOptions::BANK_TRANSFER => [
                // Which seller account the money went to; the service checks it is one shown on the invoice.
                'destination_account_id' => ($invoice = $this->route('invoice')) && SellerAccounts::transferAccounts($invoice->currency_code)
                    ? 'required|integer'
                    : 'nullable|integer',
                'receipt_text' => 'required|string|min:5|max:2000',
                'reference' => ['nullable', 'regex:/^[0-9A-Za-z]{4,64}$/'],
                'paid_at' => 'nullable|date_format:Y-m-d|before_or_equal:today|after:' . now()->subYear()->toDateString(),
                'payer_name' => 'nullable|string|max:100',
            ],
            default => [
                'paid_at' => 'required|date_format:Y-m-d|after:' . now()->subYear()->toDateString() . '|before:' . now()->addMonths(3)->toDateString(),
            ],
        };
    }

    public function attributes()
    {
        return trans('invoice_payments.fields');
    }

    /** The form lives inside a dynamic payment card that cannot render error bags: flash instead. */
    protected function failedValidation(Validator $validator)
    {
        flash(implode(' ', $validator->errors()->all()))->error()->important();

        parent::failedValidation($validator);
    }

    /** @return array<string, string> the amount plus the fields of the chosen option */
    public function details(): array
    {
        $keys = array_diff(array_keys($this->rules()), ['payment_method']);

        $details = array_filter($this->only($keys), fn ($value) => $value !== null && $value !== '');
        // No amount (a transfer declared by its receipt text): the service uses the balance.
        $details['amount'] = $this->filled('amount') ? bcadd((string) $this->input('amount'), '0', 4) : null;

        return $details;
    }

    /** Jalali or Gregorian Y/m/d (with Persian digits) to Gregorian Y-m-d. */
    protected function toDate(string $key): ?string
    {
        $value = str_replace('/', '-', trim(Jalali::toLatinDigits((string) $this->input($key, ''))));

        if ($value === '') {
            return null;
        }

        if (preg_match('/^\d{4}-\d{1,2}-\d{1,2}$/', $value)) {
            return Jalali::toGregorian($value) ?? $value;
        }

        return $value;
    }
}
