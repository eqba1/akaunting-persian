@php
    $requests = $invoice->payment_requests()->orderByDesc('id')->limit(10)->get();
    $pending = $requests->firstWhere('status', \App\Models\Document\PaymentRequest::PENDING);

    // Card-to-card declarations (with a receipt) are reviewed on the module's page; list them here too.
    $cards = module_is_enabled('bank-transfer')
        ? \Modules\BankTransfer\Models\Submission::where('document_id', $invoice->id)->where('status', 'pending')->orderByDesc('id')->get()
        : collect();
@endphp

@if ($requests->isNotEmpty() || $cards->isNotEmpty())
    {{-- Customer-entered text is shown under v-pre: this page is compiled by Vue at runtime. --}}
    <x-show.accordion type="payment_request" :open="(bool) $pending" data-testid="invoice-payment-request">
        <x-slot name="head">
            <x-show.accordion.head
                title="{{ trans('invoice_payments.review.title') }}"
                description="{{ $pending
                    ? trans('invoice_payments.badges.' . $pending->option)
                    : ($cards->isNotEmpty() ? trans('invoice_payments.badges.receipt') : trans('invoice_payments.review.history')) }}"
            />
        </x-slot>

        <x-slot name="body">
            @foreach ($cards as $card)
                <div class="mb-3 rounded-lg border border-purple-200 bg-purple-50 p-3 space-y-2 text-sm" data-testid="invoice-card-submission" v-pre>
                    <div class="flex flex-wrap justify-between gap-2">
                        <span class="font-medium">{{ trans('invoice_payments.options.receipt') }} — {{ money($card->amount, $card->currency_code) }}</span>
                        <span>{{ company_date($card->paid_at) }}</span>
                    </div>
                    <div class="text-gray-600">
                        {{ $card->account_snapshot['bank_name'] ?? '' }} — {{ $card->account_snapshot['holder_name'] ?? '' }}
                        @if ($card->reference) — {{ trans('invoice_payments.fields.reference') }}: <bdi dir="ltr">{{ $card->reference }}</bdi>@endif
                    </div>
                    @if ($card->receipt_text)
                        <pre class="whitespace-pre-wrap rounded-lg border border-purple-200 bg-white p-2 text-xs" style="font-family:inherit;overflow-wrap:anywhere">{{ $card->receipt_text }}</pre>
                    @endif
                    <a href="{{ route('bank-transfer.submissions.show', $card->uuid) }}" class="inline-block px-3 py-1.5 rounded-lg text-sm font-medium bg-purple text-white hover:bg-purple-700">
                        {{ trans('invoice_payments.review.open_card') }}
                    </a>
                </div>
            @endforeach

            @if ($pending)
                <div class="rounded-lg border border-purple-200 bg-purple-50 p-3 space-y-3 text-sm" data-testid="invoice-payment-request-pending">
                    <dl class="grid grid-cols-2 gap-x-4 gap-y-2" v-pre>
                        <dt class="text-gray-600">{{ trans('invoice_payments.review.method') }}</dt>
                        <dd class="font-medium">{{ trans('invoice_payments.options.' . $pending->option) }}</dd>

                        <dt class="text-gray-600">{{ trans('invoice_payments.review.amount') }}</dt>
                        <dd class="font-semibold">{{ money($pending->amount, $pending->currency_code) }}</dd>

                        @foreach (\Illuminate\Support\Arr::except((array) $pending->details, ['account_id']) as $key => $value)
                            <dt class="text-gray-600">{{ trans('invoice_payments.fields.' . $key) }}</dt>
                            <dd @class(['font-medium', 'col-span-2 whitespace-pre-wrap rounded-lg bg-white p-2' => $key === 'receipt_text']) style="overflow-wrap:anywhere">
                                @if (in_array($key, ['paid_at', 'due_at'], true))
                                    {{ company_date($value) }}
                                @elseif (in_array($key, ['reference', 'cheque_number', 'sayad_id'], true))
                                    <bdi dir="ltr">{{ $value }}</bdi>
                                @else
                                    {{ $value }}
                                @endif
                            </dd>
                        @endforeach

                        <dt class="text-gray-600">{{ trans('invoice_payments.review.submitted_at') }}</dt>
                        <dd>{{ company_date($pending->created_at) }}@if ($pending->origin === 'admin') — {{ trans('invoice_payments.review.by_admin') }}@endif</dd>
                    </dl>

                    @can('update-sales-invoices')
                        <form method="POST" action="{{ route('invoices.payment-requests.approve', [$invoice->id, $pending->id]) }}" class="space-y-2" data-testid="invoice-payment-request-approve-form">
                            @csrf

                            <label class="block">
                                <span class="block mb-1 text-gray-700">
                                    {{ $pending->option === 'cheque' ? trans('invoice_payments.review.account_cheque') : trans('invoice_payments.review.account') }}
                                </span>
                                @php $accounts = \App\Models\Banking\Account::enabled()->where('currency_code', $pending->currency_code)->orderBy('name')->get(); @endphp
                                <select name="account_id" required class="w-full rounded-lg border border-light-gray px-3 py-2">
                                    @foreach ($accounts as $account)
                                        <option value="{{ $account->id }}" @selected($account->id == ($pending->details['account_id'] ?? setting('default.account')))>{{ $account->name }}</option>
                                    @endforeach
                                </select>
                            </label>

                            @if ($accounts->isEmpty())
                                <p class="text-xs text-red">{{ trans('invoice_payments.review.no_account', ['currency' => $pending->currency_code]) }}</p>
                            @endif

                            @if ($pending->option === 'cheque' && module_is_enabled('cheques'))
                                <p class="text-xs text-gray-600">{{ trans('invoice_payments.review.cheque_hint') }}</p>
                            @endif

                            <label class="block">
                                <span class="block mb-1 text-gray-700">{{ trans('invoice_payments.review.note') }}</span>
                                <input type="text" name="review_note" maxlength="500" class="w-full rounded-lg border border-light-gray px-3 py-2">
                            </label>

                            <button type="submit" class="px-3 py-1.5 rounded-lg text-sm font-medium bg-green text-white hover:bg-green-700" data-testid="invoice-payment-request-approve">
                                {{ $pending->option === 'cash' ? trans('invoice_payments.cash.approve') : trans('invoice_payments.review.approve') }}
                            </button>
                        </form>

                        <form method="POST" action="{{ route('invoices.payment-requests.reject', [$invoice->id, $pending->id]) }}" class="space-y-2 border-t border-purple-200 pt-3" data-testid="invoice-payment-request-reject-form">
                            @csrf

                            <label class="block">
                                <span class="block mb-1 text-gray-700">{{ $pending->origin === 'admin' ? trans('invoice_payments.review.note') : trans('invoice_payments.review.reject_note') }}</span>
                                <input type="text" name="review_note" required maxlength="500" class="w-full rounded-lg border border-light-gray px-3 py-2">
                            </label>

                            <button type="submit" class="px-3 py-1.5 rounded-lg text-sm font-medium border border-red text-red hover:bg-red-100" data-testid="invoice-payment-request-reject">
                                {{ $pending->option === 'cash' ? trans('invoice_payments.cash.cancel') : trans('invoice_payments.review.reject') }}
                            </button>
                        </form>
                    @endcan
                </div>
            @endif

            @php $history = $requests->reject(fn ($item) => $pending && $item->id === $pending->id); @endphp

            @if ($history->isNotEmpty())
                <div class="mt-3 space-y-2 text-xs" v-pre>
                    <h3 class="font-medium text-sm">{{ trans('invoice_payments.review.history') }}</h3>
                    @foreach ($history as $item)
                        <div class="rounded-lg border border-gray-200 p-2">
                            <div class="flex flex-wrap justify-between gap-2">
                                <span>{{ trans('invoice_payments.options.' . $item->option) }} — {{ money($item->amount, $item->currency_code) }} — {{ company_date($item->created_at) }}</span>
                                <span class="font-medium">{{ trans('invoice_payments.statuses.' . $item->status) }}</span>
                            </div>
                            @if ($item->review_note)
                                <p class="mt-1 text-gray-600">{{ $item->review_note }}</p>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif
        </x-slot>
    </x-show.accordion>
@endif
