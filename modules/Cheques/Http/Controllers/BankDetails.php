<?php

namespace Modules\Cheques\Http\Controllers;

use App\Abstracts\Http\Controller;
use App\Jobs\Banking\CreateAccount;
use App\Models\Banking\Account;
use App\Models\Setting\Currency;
use Illuminate\Support\Facades\DB;
use Modules\Cheques\Http\Requests\BankDetail as Request;
use Modules\Cheques\Models\BankDetail;
use Modules\Cheques\Support\IntermediateAccounts;

/**
 * B-01..B-04
 */
class BankDetails extends Controller
{
    public function __construct()
    {
        parent::__construct();

        // A new bank account here is an Akaunting account plus its bank details.
        $this->middleware('permission:create-banking-accounts')->only('newAccount', 'storeAccount');
        $this->middleware('permission:update-cheques-bank-details')->only('newAccount', 'storeAccount');
    }

    public function newAccount()
    {
        $account = new Account(['currency_code' => default_currency(), 'opening_balance' => 0]);
        $detail = new BankDetail(['kind' => BankDetail::KIND_BANK]);
        $currencies = Currency::enabled()->orderBy('name')->pluck('name', 'code');

        return view('cheques::bank_details.edit', compact('account', 'detail', 'currencies'));
    }

    public function storeAccount(Request $request)
    {
        // Account fields are validated by the request on this route.
        DB::transaction(function () use ($request) {
            $account = $this->dispatch(new CreateAccount([
                'company_id' => company_id(),
                'type' => 'bank',
                'name' => $request->input('name'),
                'number' => $request->input('number'),
                'currency_code' => $request->input('currency_code'),
                'opening_balance' => (float) $request->input('opening_balance', 0),
                'bank_name' => $request->input('bank_name'),
                'enabled' => 1,
                'default_account' => 0,
                'created_from' => 'cheques::bank-details',
            ]));

            $this->saveDetail($account, $request);
        });

        flash(trans('messages.success.added', ['type' => $request->input('name')]))->success();

        return redirect()->route('cheques.bank-details.index');
    }

    public function index()
    {
        $accounts = Account::whereNotIn('id', IntermediateAccounts::ids())->orderBy('name')->get();
        $details = BankDetail::whereIn('account_id', $accounts->pluck('id'))->get()->keyBy('account_id');

        return view('cheques::bank_details.index', compact('accounts', 'details'));
    }

    public function edit(Account $account)
    {
        abort_if(in_array($account->id, IntermediateAccounts::ids(), true), 404);

        $detail = BankDetail::firstOrNew(['account_id' => $account->id], ['kind' => BankDetail::KIND_BANK]);

        return view('cheques::bank_details.edit', compact('account', 'detail'));
    }

    public function update(Account $account, Request $request)
    {
        abort_if(in_array($account->id, IntermediateAccounts::ids(), true), 404);

        $this->saveDetail($account, $request);

        flash(trans('messages.success.updated', ['type' => $account->name]))->success();

        return redirect()->route('cheques.bank-details.index');
    }

    protected function saveDetail(Account $account, Request $request): void
    {
        $values = $request->only([
            'kind', 'account_type', 'branch_name', 'branch_code', 'iban', 'card_number', 'opened_at', 'holder_name',
            'holder_national_id', 'blocked_amount', 'print_template',
        ]);

        // Shown to customers on the invoice page (bank transfer and cheque payee).
        $values['show_on_invoice'] = $request->boolean('show_on_invoice');

        $values['blocked_amount'] = (float) ($values['blocked_amount'] ?? 0);

        if (! empty($values['iban']) && stripos($values['iban'], 'IR') !== 0) {
            $values['iban'] = 'IR' . $values['iban'];
        }

        BankDetail::updateOrCreate(
            ['company_id' => company_id(), 'account_id' => $account->id],
            array_merge($values, ['created_by' => user_id(), 'created_from' => 'cheques::bank-details'])
        );

        // Card-to-card is offered while a shown account has a card number; the method list is cached.
        \App\Utilities\Modules::clearPaymentMethodsCache();
    }
}
