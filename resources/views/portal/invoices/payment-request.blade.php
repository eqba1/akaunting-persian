{{--
    Cheque or bank-transfer card of the invoice link, rendered into the page's dynamic payment
    component, which Vue compiles at runtime. v-pre stops Vue from interpreting anything here, so
    customer-entered text can never become template code. The form submits natively.
--}}
<div v-pre class="si-request" data-testid="payment-request" data-option="{{ $option }}">
    @php
        $last = $requests->first();
        $dateHint = trans('invoice_payments.customer.date_hint', ['example' => $today]);
    @endphp

    @if ($pending)
        <p class="si-request__note si-request__note--pending" role="status" data-testid="payment-request-pending">
            {{ trans($pending->origin === 'admin' ? 'invoice_payments.customer.pending_admin' : 'invoice_payments.customer.pending', [
                'method' => trans('invoice_payments.options.' . $pending->option),
                'amount' => money($pending->amount, $pending->currency_code),
            ]) }}
        </p>
    @elseif (! $quote['payable'])
        <p class="si-request__note" role="status" data-testid="payment-request-unavailable">{{ trans('invoice_payments.refused.' . $quote['reason']) }}</p>
    @else
        @if ($last && $last->status === 'rejected' && $last->review_note)
            <p class="si-request__note si-request__note--rejected" role="status">
                {{ trans('invoice_payments.customer.rejected', ['note' => $last->review_note]) }}
            </p>
        @endif

        @unless ($option === 'bank_transfer' && $accounts)
            <p class="si-request__intro">{{ trans('invoice_payments.customer.intro.' . $option) }}</p>
        @endunless

        {{-- Where the money goes: managed in Receipts & Payments > Bank accounts ("show on invoice"). --}}
        @if ($option === 'cheque')
            <section class="si-request__payee" data-testid="payment-request-payees">
                <h3>{{ trans('invoice_payments.customer.payee_title') }}</h3>
                @forelse ($payees as $payee)
                    <dl class="si-request__kv" data-testid="payment-request-payee">
                        <dt>{{ trans('invoice_payments.customer.payee_name') }}</dt>
                        <dd>{{ $payee['holder_name'] }}</dd>
                        @if ($payee['holder_national_id'])
                            <dt>{{ trans('invoice_payments.customer.payee_national_id') }}</dt>
                            <dd><bdi dir="ltr" class="si-request__copyable">{{ $payee['holder_national_id'] }}</bdi></dd>
                        @endif
                    </dl>
                @empty
                    <p class="si-request__muted">{{ trans('invoice_payments.customer.no_accounts') }}</p>
                @endforelse
                @if ($payees)
                    <p class="si-request__muted">{{ trans('invoice_payments.customer.payee_hint') }}</p>
                @endif
            </section>
        @else
            @php
                // Static script (no user data). This card is compiled by Vue at runtime, whose attribute decoder
                // does not understand Blade's &#039;, so single quotes stay unescaped (ENT_COMPAT) as in bank-transfer::show.
                $pickScript = "(function(b){var box=b.closest('[data-accounts]');var key=b.getAttribute('data-account-tab');"
                    . "box.querySelectorAll('[data-account-tab]').forEach(function(t){var on=t===b;t.setAttribute('aria-selected',on?'true':'false');t.classList.toggle('si-request__bank--active',on);});"
                    . "box.querySelectorAll('[data-account-panel]').forEach(function(p){p.hidden=p.getAttribute('data-account-panel')!==key;});"
                    . "var hint=box.querySelector('[data-account-pick]');if(hint){hint.hidden=true;}"
                    . "var root=b.closest('[data-testid=payment-request]');var input=root&&root.querySelector('[name=destination_account_id]');"
                    . "if(input){input.value=b.getAttribute('data-account-id');}var missing=root&&root.querySelector('[data-account-missing]');if(missing){missing.hidden=true;}})(this)";

                // Button label: the bank; two accounts at the same bank are told apart by the account's last digits.
                $banks = array_count_values(array_map(fn ($account) => (string) $account['bank_name'], $accounts));
                $single = count($accounts) === 1;
            @endphp

            <section class="si-request__payee" data-testid="payment-request-accounts" data-accounts>
                <h3>{{ trans('invoice_payments.customer.accounts_title') }}</h3>

                @if ($accounts)
                    @unless ($single)
                        <div class="si-request__banks" role="tablist" aria-label="{{ trans('invoice_payments.customer.accounts_title') }}">
                            @foreach ($accounts as $i => $account)
                                @php
                                    $bank = $account['bank_name'] ?: ($account['holder_name'] ?: trans('invoice_payments.customer.account_number'));
                                    $tail = substr((string) ($account['number'] ?: $account['iban']), -4);
                                    $label = ($banks[(string) $account['bank_name']] ?? 0) > 1 && $tail ? $bank . ' — ' . $tail : $bank;
                                @endphp
                                <button
                                    type="button"
                                    role="tab"
                                    @class(['si-request__bank', 'si-request__bank--active' => $i === 0])
                                    aria-selected="{{ $i === 0 ? 'true' : 'false' }}"
                                    data-account-tab="{{ $i }}"
                                    data-account-id="{{ $account['account_id'] }}"
                                    data-testid="payment-request-bank"
                                    onclick="{!! htmlspecialchars($pickScript, ENT_COMPAT | ENT_HTML5, 'UTF-8') !!}"
                                >
                                    @if (class_exists(\Modules\BankTransfer\Support\BankCardStyle::class))
                                        <span class="si-request__bank-swatch" style="background: {{ \Modules\BankTransfer\Support\BankCardStyle::background($account['bank_name']) }}" aria-hidden="true"></span>
                                    @endif
                                    <span>{{ $label }}</span>
                                </button>
                            @endforeach
                        </div>
                    @endunless

                    @foreach ($accounts as $i => $account)
                        <dl class="si-request__kv" data-testid="payment-request-account" data-account-panel="{{ $i }}" role="tabpanel" @if ($i !== 0) hidden @endif>
                            @if ($account['holder_name'])
                                <dt>{{ trans('invoice_payments.customer.holder') }}</dt>
                                <dd>{{ $account['holder_name'] }}</dd>
                            @endif
                            @if ($account['bank_name'])
                                <dt>{{ trans('invoice_payments.customer.bank') }}</dt>
                                <dd>{{ $account['bank_name'] }}</dd>
                            @endif
                            @if ($account['number'])
                                <dt>{{ trans('invoice_payments.customer.account_number') }}</dt>
                                <dd><bdi dir="ltr" class="si-request__copyable">{{ $account['number'] }}</bdi></dd>
                            @endif
                            @if ($account['iban'])
                                <dt>{{ trans('invoice_payments.customer.iban') }}</dt>
                                <dd><bdi dir="ltr" class="si-request__copyable">{{ $account['iban'] }}</bdi></dd>
                            @endif
                        </dl>
                    @endforeach

                    <p class="si-request__muted">{{ trans('invoice_payments.customer.accounts_hint') }}</p>
                @else
                    <p class="si-request__muted">{{ trans('invoice_payments.customer.no_accounts') }}</p>
                @endif
            </section>
        @endif

        <div class="si-request__due">
            <span>{{ trans('invoice_payments.customer.amount_due') }}</span>
            <strong data-testid="payment-request-balance">{{ money($quote['balance'], $invoice->currency_code) }}</strong>
        </div>

        {{-- Inputs are nested in their labels: the page may render this card more than once. --}}
        @php
            // A transfer must say which seller account it went to; approval books it into that account.
            $needsAccount = $option === 'bank_transfer' && count($accounts) > 1;
            $checkScript = "var i=this.querySelector('[name=destination_account_id]');if(i&&i.value===''){var m=this.querySelector('[data-account-missing]');if(m){m.hidden=false;}var t=this.closest('[data-testid=payment-request]').querySelector('[data-account-tab]');if(t){t.focus();}return false;}return true;";
        @endphp
        <form method="POST" action="{{ $submit_url }}" @class(['si-request__form', 'space-y-3 rounded-lg border border-gray-200 p-3' => $option === 'bank_transfer']) data-testid="payment-request-form" @if ($needsAccount) onsubmit="{!! htmlspecialchars($checkScript, ENT_COMPAT | ENT_HTML5, 'UTF-8') !!}" @endif>
            @csrf
            <input type="hidden" name="payment_method" value="{{ $code }}">
            @if ($option === 'bank_transfer' && $accounts)
                <input type="hidden" name="destination_account_id" value="{{ $accounts[0]['account_id'] }}">
                @if ($needsAccount)
                    <p class="si-request__error" data-account-missing role="alert" hidden>{{ trans('invoice_payments.customer.account_missing') }}</p>
                @endif
            @endif

            @if ($option === 'bank_transfer')
                {{-- A transfer is declared with the text of the bank receipt, exactly like card-to-card
                     (bank-transfer::show); amount and date default to the balance and today. --}}
                <label class="block">
                    <span class="block mb-1 font-medium">{{ trans('invoice_payments.fields.receipt_text') }}</span>
                    <textarea name="receipt_text" rows="5" required minlength="5" maxlength="2000" class="w-full rounded-lg border border-light-gray px-3 py-2" placeholder="{{ trans('invoice_payments.customer.receipt_text_placeholder') }}" data-testid="payment-request-receipt-text"></textarea>
                </label>

                <button type="submit" class="w-full h-11 rounded-lg bg-purple text-white font-medium hover:bg-purple-700 focus:outline-none focus:ring-2 focus:ring-purple-300" data-testid="payment-request-submit">{{ trans('invoice_payments.customer.submit_receipt') }}</button>
            @else
                <div class="si-request__grid">
                    <label>
                        <span>{{ trans('invoice_payments.fields.amount') }}</span>
                        <input name="amount" type="text" inputmode="decimal" dir="ltr" required value="{{ rtrim(rtrim($quote['balance'], '0'), '.') }}">
                    </label>
                    <label>
                        <span>{{ trans('invoice_payments.fields.cheque_number') }}</span>
                        <input name="cheque_number" type="text" inputmode="numeric" dir="ltr" maxlength="20" required>
                    </label>
                    <label>
                        <span>{{ trans('invoice_payments.fields.sayad_id') }}</span>
                        <input name="sayad_id" type="text" inputmode="numeric" dir="ltr" maxlength="16" minlength="16" required>
                    </label>
                    <label>
                        <span>{{ trans('invoice_payments.fields.bank_name') }}</span>
                        <input name="bank_name" type="text" maxlength="100" required>
                    </label>
                    <label>
                        <span>{{ trans('invoice_payments.fields.due_at') }}</span>
                        <input name="due_at" type="text" inputmode="numeric" dir="ltr" required placeholder="{{ $today }}" title="{{ $dateHint }}">
                    </label>
                    <label>
                        <span>{{ trans('invoice_payments.fields.owner_name') }}</span>
                        <input name="owner_name" type="text" maxlength="100" value="{{ $invoice->contact_name }}">
                    </label>

                    <label class="si-request__wide">
                        <span>{{ trans('invoice_payments.fields.note') }}</span>
                        <textarea name="note" rows="2" maxlength="500"></textarea>
                    </label>
                </div>

                <button type="submit" class="si-btn si-btn--primary si-request__submit" data-testid="payment-request-submit">
                    {{ trans('invoice_payments.customer.submit') }}
                </button>
            @endif
        </form>
    @endif

    @if ($requests->isNotEmpty())
        <div class="si-request__history" data-testid="payment-request-history">
            <h3>{{ trans('invoice_payments.customer.history') }}</h3>
            <ul>
                @foreach ($requests as $item)
                    <li data-status="{{ $item->status }}">
                        <span>{{ trans('invoice_payments.options.' . $item->option) }} — {{ money($item->amount, $item->currency_code) }} — {{ company_date($item->created_at) }}</span>
                        <span class="si-request__status si-request__status--{{ $item->status }}">{{ trans('invoice_payments.statuses.' . $item->status) }}</span>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif
</div>
