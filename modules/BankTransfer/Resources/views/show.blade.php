{{--
    Rendered into the invoice page's dynamic payment component, which Vue compiles at runtime.
    v-pre stops Vue from interpreting anything here, so customer-entered text can never become
    template code. Inline styles keep the card picture intact wherever the card is shown (the
    portal page does not load the invoice-link stylesheet). The form submits natively.
--}}
<div v-pre class="space-y-4 text-sm" data-testid="bank-transfer-payment" data-bt-root>
    @if (! $quote['payable'])
        <p @class(['rounded-lg p-3', 'bg-purple-50 text-purple font-medium' => $quote['reason'] === 'pending']) data-testid="bank-transfer-unavailable" role="status">{{ trans('bank-transfer::general.refused.' . $quote['reason']) }}</p>
    @else
        @php
            // Static scripts (no user data). This card is compiled by Vue at runtime, whose attribute decoder
            // understands &quot; &amp; &lt; &gt; but not Blade's zero-padded &#039;, so single quotes are left
            // unescaped (ENT_COMPAT) inside the double-quoted attribute; otherwise the handler is a syntax error.
            // Copy with visible feedback in every case: Clipboard API when allowed, execCommand when the
            // API is missing or refuses (no focus, permissions policy), and a "select and copy" hint if both fail.
            $copyScript = "(function(b){var t=b.getAttribute('data-copy');var ok=b.querySelector('[data-copied]');var ko=b.querySelector('[data-copy-failed]');"
                . "var show=function(el){if(!el){return;}el.hidden=false;setTimeout(function(){el.hidden=true;},2500);};"
                . "var legacy=function(){var a=document.createElement('textarea');a.value=t;a.setAttribute('readonly','');a.style.position='fixed';a.style.opacity='0';document.body.appendChild(a);a.select();var done=false;try{done=document.execCommand('copy');}catch(e){}document.body.removeChild(a);show(done?ok:ko);};"
                . "if(navigator.clipboard&&window.isSecureContext){navigator.clipboard.writeText(t).then(function(){show(ok);},legacy);}else{legacy();}})(this)";

            // Picking a bank tile: shows its card picture and makes it the destination of the declaration.
            $pickScript = "(function(b){var root=b.closest('[data-bt-root]');var key=b.getAttribute('data-bt-tile');"
                . "root.querySelectorAll('[data-bt-tile]').forEach(function(t){var on=t===b;t.setAttribute('aria-pressed',on?'true':'false');"
                . "t.style.borderColor=on?'#58508f':'#e2e4eb';t.style.background=on?'#efeef7':'#ffffff';t.style.color=on?'#58508f':'#272936';});"
                . "root.querySelectorAll('[data-bt-card]').forEach(function(c){c.hidden=c.getAttribute('data-bt-card')!==key;});"
                . "var input=root.querySelector('[name=bank_account_id]');if(input){input.value=b.getAttribute('data-account-id');}})(this)";

            $tileStyle = function (bool $on) {
                return 'display:flex;flex-direction:column;align-items:center;justify-content:center;gap:6px;width:96px;min-height:84px;padding:8px;'
                    . 'border:2px solid ' . ($on ? '#58508f' : '#e2e4eb') . ';border-radius:12px;background:' . ($on ? '#efeef7' : '#ffffff') . ';'
                    . 'color:' . ($on ? '#58508f' : '#272936') . ';font-size:12px;font-weight:700;line-height:1.4;text-align:center;cursor:pointer;';
            };
        @endphp

        {{-- Seller accounts with a card number, marked "show on invoice" (Receipts & Payments > Bank accounts). --}}
        @if (count($accounts) > 1)
            <div style="display:flex;flex-wrap:wrap;justify-content:center;gap:8px" role="group" aria-label="{{ trans('bank-transfer::general.fields.bank_account_id') }}">
                @foreach ($accounts as $i => $account)
                    <button
                        type="button"
                        data-bt-tile="{{ $i }}"
                        data-account-id="{{ $account['account_id'] }}"
                        data-testid="bank-transfer-tile"
                        aria-pressed="{{ $i === 0 ? 'true' : 'false' }}"
                        style="{{ $tileStyle($i === 0) }}"
                        onclick="{!! htmlspecialchars($pickScript, ENT_COMPAT | ENT_HTML5, 'UTF-8') !!}"
                    >
                        <span style="display:block;width:30px;height:20px;border-radius:4px;background:{{ \Modules\BankTransfer\Support\BankCardStyle::background($account['bank_name']) }}" aria-hidden="true"></span>
                        <span>{{ $account['bank_name'] ?: trans('bank-transfer::general.customer.card') }}</span>
                    </button>
                @endforeach
            </div>
        @endif

        @foreach ($accounts as $i => $account)
            @php
                $card = $account['card_number'] ? \Modules\BankTransfer\Support\IranianBanking::formatCard($account['card_number']) : null;
                $copyButton = function (string $field, string $raw) use ($copyScript) {
                    return '<button type="button" data-copy="' . e($raw) . '" data-testid="bank-transfer-copy-' . $field . '"'
                        . ' aria-label="' . e(trans('bank-transfer::general.customer.copy_label', ['field' => trans('bank-transfer::general.customer.' . $field)])) . '"'
                        . ' style="flex-shrink:0;border:1px solid rgba(255,255,255,.55);border-radius:6px;padding:2px 8px;background:rgba(255,255,255,.12);color:#fff;font-size:11px;font-weight:600;cursor:pointer"'
                        . ' onclick="' . htmlspecialchars($copyScript, ENT_COMPAT | ENT_HTML5, 'UTF-8') . '">'
                        . e(trans('bank-transfer::general.customer.copy'))
                        . ' <span data-copied hidden role="status">✓</span><span data-copy-failed hidden role="status">!</span></button>';
                };
            @endphp

            {{-- A bank-card picture: bank, card number and account number of the picked account. --}}
            <div data-bt-card="{{ $i }}" data-testid="bank-transfer-account" data-account-id="{{ $account['account_id'] }}" @if ($i !== 0) hidden @endif>
                <div style="position:relative;max-width:360px;aspect-ratio:1.586;margin:0 auto;padding:clamp(12px,4vw,18px) clamp(14px,4.5vw,20px);border-radius:16px;color:#fff;background:{{ \Modules\BankTransfer\Support\BankCardStyle::background($account['bank_name']) }};box-shadow:0 10px 24px rgba(20,18,45,.28);display:flex;flex-direction:column;justify-content:space-between;overflow:hidden">
                    <span aria-hidden="true" style="position:absolute;inset-inline-start:-40px;top:-60px;width:180px;height:180px;border-radius:50%;background:rgba(255,255,255,.08)"></span>

                    <div style="display:flex;justify-content:space-between;align-items:flex-start;position:relative">
                        <strong style="font-size:15px" data-testid="bank-transfer-bank">{{ $account['bank_name'] ? trans('bank-transfer::general.customer.bank_prefix', ['name' => $account['bank_name']]) : '' }}</strong>
                        <span aria-hidden="true" style="width:38px;height:28px;border-radius:6px;background:linear-gradient(135deg,#f5d77a,#c9a227);box-shadow:inset 0 0 0 1px rgba(0,0,0,.15)"></span>
                    </div>

                    @if ($card)
                        <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;position:relative">
                            <bdi dir="ltr" style="min-width:0;font-variant-numeric:tabular-nums;font-size:clamp(13px,4.2vw,19px);letter-spacing:.04em;white-space:nowrap" data-testid="bank-transfer-card">{{ $card }}</bdi>
                            {!! $copyButton('card', $account['card_number']) !!}
                        </div>
                    @endif

                    <div style="display:flex;align-items:flex-end;justify-content:space-between;gap:8px;position:relative;font-size:12px">
                        <div>
                            @if ($account['number'])
                                <span style="display:block;opacity:.75">{{ trans('bank-transfer::general.customer.account') }}</span>
                                <bdi dir="ltr" style="font-variant-numeric:tabular-nums;font-size:13px" data-testid="bank-transfer-account-number">{{ $account['number'] }}</bdi>
                            @endif
                        </div>
                        @if ($account['number'])
                            {!! $copyButton('account', $account['number']) !!}
                        @endif
                    </div>
                </div>
            </div>
        @endforeach

        {{-- The declaration: the card paid to (the tile above) and the text of the bank receipt. --}}
        <form method="POST" action="{{ $submit_url }}" class="space-y-3 rounded-lg border border-gray-200 p-3" data-testid="bank-transfer-form">
            @csrf
            <input type="hidden" name="bank_account_id" value="{{ $accounts[0]['account_id'] ?? '' }}">

            <label class="block">
                <span class="block mb-1 font-medium">{{ trans('bank-transfer::general.fields.receipt_text') }}</span>
                <textarea name="receipt_text" rows="5" required minlength="5" maxlength="2000" class="w-full rounded-lg border border-light-gray px-3 py-2" placeholder="{{ trans('bank-transfer::general.customer.receipt_text_placeholder') }}"></textarea>
            </label>

            <button type="submit" class="w-full h-11 rounded-lg bg-purple text-white font-medium hover:bg-purple-700 focus:outline-none focus:ring-2 focus:ring-purple-300" data-testid="bank-transfer-submit">{{ trans('bank-transfer::general.customer.submit') }}</button>
        </form>
    @endif

    @if ($submissions->isNotEmpty())
        <div class="space-y-2" data-testid="bank-transfer-history">
            <h3 class="font-medium">{{ trans('bank-transfer::general.customer.history') }}</h3>
            @foreach ($submissions as $submission)
                <div class="rounded-lg border border-gray-200 p-2 text-xs" data-testid="bank-transfer-submission" data-status="{{ $submission->status }}">
                    <div class="flex flex-wrap justify-between gap-2">
                        <span>{{ money($submission->amount, $submission->currency_code) }} — <x-date :date="$submission->paid_at" /></span>
                        <span class="font-medium">{{ trans('bank-transfer::general.statuses.' . $submission->status) }}</span>
                    </div>
                    @if ($submission->status === 'rejected' && $submission->review_note)
                        <p class="mt-1 text-red-700">{{ $submission->review_note }}</p>
                    @endif
                    @if (isset($receipt_urls[$submission->id]))
                        <a href="{{ $receipt_urls[$submission->id] }}" target="_blank" rel="noopener" class="text-purple" data-testid="bank-transfer-receipt-link">{{ trans('bank-transfer::general.customer.view_receipt') }}</a>
                    @endif
                </div>
            @endforeach
        </div>
    @endif
</div>
