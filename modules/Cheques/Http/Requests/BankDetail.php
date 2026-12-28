<?php

namespace Modules\Cheques\Http\Requests;

use App\Abstracts\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Cheques\Support\BankRules;

/**
 * Bank details of an account; on the "new bank account" page also the account itself.
 * Persian/Arabic digits are accepted everywhere; national ID, Sheba and card are check-digit validated.
 */
class BankDetail extends FormRequest
{
    use ConvertsJalaliDates {
        prepareForValidation as convertJalaliDates;
    }

    protected $jalali_dates = ['opened_at'];

    public function authorize()
    {
        return true;
    }

    protected function prepareForValidation()
    {
        $digits = fn ($key) => $this->filled($key) ? BankRules::digits($this->input($key)) : null;

        $this->merge(array_filter([
            'holder_national_id' => $digits('holder_national_id'),
            'card_number' => $digits('card_number'),
            'branch_code' => $digits('branch_code'),
            'blocked_amount' => $digits('blocked_amount'),
            'number' => $digits('number'),
            'opening_balance' => $digits('opening_balance'),
            'iban' => $this->filled('iban') ? BankRules::sheba($this->input('iban')) : null,
            'opened_at' => $this->filled('opened_at') ? BankRules::digits($this->input('opened_at')) : null,
        ], fn ($value) => $value !== null));

        $this->convertJalaliDates();
    }

    public function rules()
    {
        $rules = [
            'kind' => 'required|in:bank,cash',
            'account_type' => 'nullable|in:current,savings,deposit,other',
            'branch_name' => 'nullable|string|max:191',
            'branch_code' => 'nullable|string|max:50',
            'iban' => ['nullable', 'regex:/^IR\d{24}$/', function ($attribute, $value, $fail) {
                if (preg_match('/^IR\d{24}$/', $value) && ! BankRules::isValidSheba($value)) {
                    $fail(trans('cheques::general.validation.sheba_checksum'));
                }
            }],
            'card_number' => ['nullable', 'digits:16', function ($attribute, $value, $fail) {
                if (preg_match('/^\d{16}$/', $value) && ! BankRules::isValidCard($value)) {
                    $fail(trans('cheques::general.validation.card_checksum'));
                }
            }],
            'opened_at' => 'nullable|date',
            'holder_name' => 'nullable|string|max:191',
            'holder_national_id' => ['nullable', 'digits:10', function ($attribute, $value, $fail) {
                if (preg_match('/^\d{10}$/', $value) && ! BankRules::isValidNationalId($value)) {
                    $fail(trans('cheques::general.validation.national_id_checksum'));
                }
            }],
            'show_on_invoice' => 'nullable|boolean',
            'blocked_amount' => 'nullable|numeric|min:0',
            'print_template' => 'nullable|in:default',
        ];

        // "New bank account" also creates the Akaunting account.
        if ($this->routeIs('cheques.bank-details.store')) {
            $rules += [
                'name' => 'required|string|max:191',
                'number' => 'required|string|max:191',
                'bank_name' => 'nullable|string|max:191',
                'currency_code' => ['required', Rule::exists('currencies', 'code')->where('company_id', company_id())->whereNull('deleted_at')],
                'opening_balance' => 'nullable|numeric',
            ];
        }

        // An account shown on invoices must say who receives the money.
        if ($this->boolean('show_on_invoice')) {
            $rules['holder_name'] = 'required|string|max:191';
        }

        return $rules;
    }

    public function attributes()
    {
        return [
            'name' => trans('general.name'),
            'number' => trans('cheques::general.fields.bank_account_number'),
            'bank_name' => trans('cheques::general.fields.bank_name'),
            'currency_code' => trans('cheques::general.fields.currency_code'),
            'opening_balance' => trans('accounts.opening_balance'),
            'kind' => trans('cheques::general.fields.kind'),
            'account_type' => trans('cheques::general.fields.account_type'),
            'branch_name' => trans('cheques::general.fields.branch_name'),
            'branch_code' => trans('cheques::general.fields.branch_code'),
            'iban' => trans('cheques::general.fields.iban'),
            'card_number' => trans('cheques::general.fields.card_number'),
            'opened_at' => trans('cheques::general.fields.opened_at'),
            'holder_name' => trans('cheques::general.fields.holder_name'),
            'holder_national_id' => trans('cheques::general.fields.holder_national_id'),
            'blocked_amount' => trans('cheques::general.fields.blocked_amount'),
            'print_template' => trans('cheques::general.fields.print_template'),
        ];
    }

    public function messages()
    {
        return [
            'iban.regex' => trans('cheques::general.validation.sheba_format'),
            'card_number.digits' => trans('cheques::general.validation.card_format'),
            'holder_national_id.digits' => trans('cheques::general.validation.national_id_format'),
            'holder_name.required' => trans('cheques::general.validation.holder_required'),
        ];
    }
}
