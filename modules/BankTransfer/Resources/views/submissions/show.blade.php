<x-layouts.admin>
    <x-slot name="title">{{ trans('bank-transfer::general.submissions.details') }} — {{ $submission->document?->document_number }}</x-slot>

    <x-slot name="content">
        @include('bank-transfer::partials.flash')

        <div class="my-6 grid gap-6 lg:grid-cols-2" data-testid="bt-submission" data-status="{{ $submission->status }}">
            {{-- Customer-entered text under v-pre: this page is compiled by Vue at runtime. --}}
            <dl class="grid grid-cols-3 gap-y-2 text-sm" v-pre>
                <dt class="text-gray-500">{{ trans('bank-transfer::general.statuses.' . $submission->status) }}</dt><dd class="col-span-2"></dd>
                <dt class="text-gray-500">{{ trans('bank-transfer::general.submissions.invoice') }}</dt>
                <dd class="col-span-2">@if ($submission->document)<a class="text-purple" href="{{ route('invoices.show', $submission->document_id) }}">{{ $submission->document->document_number }}</a>@endif</dd>
                <dt class="text-gray-500">{{ trans('bank-transfer::general.fields.amount') }}</dt><dd class="col-span-2" data-testid="bt-submission-amount">{{ money($submission->amount, $submission->currency_code) }}</dd>
                <dt class="text-gray-500">{{ trans('bank-transfer::general.fields.paid_at') }}</dt><dd class="col-span-2"><x-date :date="$submission->paid_at" /></dd>
                <dt class="text-gray-500">{{ trans('bank-transfer::general.fields.payer_name') }}</dt><dd class="col-span-2">{{ $submission->payer_name }}</dd>
                <dt class="text-gray-500">{{ trans('bank-transfer::general.fields.reference') }}</dt><dd class="col-span-2" dir="ltr">{{ $submission->reference }}</dd>
                <dt class="text-gray-500">{{ trans('bank-transfer::general.fields.payer_card_last4') }}</dt><dd class="col-span-2" dir="ltr">{{ $submission->payer_card_last4 }}</dd>
                <dt class="text-gray-500">{{ trans('bank-transfer::general.submissions.account') }}</dt>
                <dd class="col-span-2">{{ $submission->account_snapshot['bank_name'] ?? '' }} — {{ $submission->account_snapshot['holder_name'] ?? '' }}</dd>
                @if ($submission->reviewed_at)
                    <dt class="text-gray-500">{{ trans('bank-transfer::general.submissions.reviewer') }}</dt>
                    <dd class="col-span-2">{{ $submission->reviewer?->name }} — <x-date :date="$submission->reviewed_at" /></dd>
                @endif
                @if ($submission->review_note)
                    <dt class="text-gray-500">{{ trans('bank-transfer::general.submissions.note') }}</dt><dd class="col-span-2">{{ $submission->review_note }}</dd>
                @endif
                @if ($submission->transaction_id)
                    <dt class="text-gray-500">{{ trans('bank-transfer::general.submissions.transaction') }}</dt>
                    <dd class="col-span-2"><a class="text-purple" href="{{ route('transactions.show', $submission->transaction_id) }}">#{{ $submission->transaction_id }}</a></dd>
                @endif
            </dl>

            <div v-pre>
                <h3 class="text-sm font-medium mb-2">{{ trans('bank-transfer::general.submissions.receipt') }}</h3>
                @if ($submission->receipt_text)
                    <pre class="whitespace-pre-wrap rounded-lg border border-gray-200 bg-gray-50 p-3 text-sm" style="font-family:inherit;overflow-wrap:anywhere" data-testid="bt-admin-receipt-text">{{ $submission->receipt_text }}</pre>
                @endif
                @if ($submission->receipt_path)
                    <a href="{{ route('bank-transfer.submissions.receipt', $submission->uuid) }}" target="_blank" rel="noopener" class="text-purple text-sm" data-testid="bt-admin-receipt">{{ trans('bank-transfer::general.customer.view_receipt') }}</a>
                    @if (str_starts_with((string) $submission->receipt_mime, 'image/'))
                        <img src="{{ route('bank-transfer.submissions.receipt', $submission->uuid) }}" alt="{{ trans('bank-transfer::general.submissions.receipt') }}" class="mt-2 max-h-80 rounded border">
                    @endif
                @elseif (! $submission->receipt_text)
                    <p class="text-sm text-gray-500">{{ trans('bank-transfer::general.submissions.no_receipt') }}</p>
                @endif
            </div>
        </div>

        @if ($submission->status === 'pending')
            <div class="grid gap-6 lg:grid-cols-2 mb-6">
                <form method="POST" action="{{ route('bank-transfer.submissions.approve', $submission->uuid) }}" class="space-y-2">
                    @csrf
                    @method('PATCH')
                    <label for="bt-approve-note" class="block text-sm">{{ trans('bank-transfer::general.submissions.note') }}</label>
                    <textarea id="bt-approve-note" name="note" rows="2" maxlength="500" class="w-full rounded-lg border border-light-gray text-sm px-3 py-2"></textarea>
                    <button type="submit" class="px-4 py-2 rounded-lg bg-green text-white text-sm" data-testid="bt-approve">{{ trans('bank-transfer::general.submissions.approve') }}</button>
                </form>

                <form method="POST" action="{{ route('bank-transfer.submissions.reject', $submission->uuid) }}" class="space-y-2">
                    @csrf
                    @method('PATCH')
                    <label for="bt-reject-note" class="block text-sm">{{ trans('bank-transfer::general.submissions.reject_note') }}</label>
                    <textarea id="bt-reject-note" name="note" rows="2" maxlength="500" required class="w-full rounded-lg border border-light-gray text-sm px-3 py-2"></textarea>
                    @error('note')<p role="alert" class="text-xs text-red-700">{{ $message }}</p>@enderror
                    <button type="submit" class="px-4 py-2 rounded-lg bg-red text-white text-sm" data-testid="bt-reject">{{ trans('bank-transfer::general.submissions.reject') }}</button>
                </form>
            </div>
        @endif

        <h3 class="text-sm font-medium mb-2">{{ trans('bank-transfer::general.submissions.history') }}</h3>
        <div class="overflow-x-auto mb-8">
            <table class="w-full text-sm" data-testid="bt-history">
                <thead>
                    <tr class="border-b text-gray-600">
                        <th class="py-2 ltr:text-left rtl:text-right">{{ trans('bank-transfer::general.submissions.at') }}</th>
                        <th class="py-2 ltr:text-left rtl:text-right">{{ trans('bank-transfer::general.submissions.history') }}</th>
                        <th class="py-2 ltr:text-left rtl:text-right">{{ trans('bank-transfer::general.submissions.user') }}</th>
                        <th class="py-2 ltr:text-left rtl:text-right">{{ trans('bank-transfer::general.submissions.note') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($submission->events as $event)
                        <tr class="border-b" data-testid="bt-history-row" data-event="{{ $event->event }}">
                            <td class="py-2"><x-date :date="$event->created_at" format="d M Y H:i" /></td>
                            <td class="py-2">{{ trans('bank-transfer::general.events.' . $event->event) }}</td>
                            <td class="py-2">{{ $event->user?->name }}</td>
                            <td class="py-2">{{ $event->event === 'approve_refused' ? trans('bank-transfer::general.review_refused.' . $event->note) : $event->note }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-slot>
</x-layouts.admin>
