<x-layouts.admin>
    <x-slot name="title">{{ trans('bank-transfer::general.submissions.title') }}</x-slot>

    <x-slot name="content">
        @include('bank-transfer::partials.flash')

        <nav class="my-6 flex gap-4 text-sm" aria-label="{{ trans('bank-transfer::general.submissions.title') }}">
            @foreach (['pending', 'approved', 'rejected'] as $tab)
                <a href="{{ route('bank-transfer.submissions.index', ['status' => $tab]) }}" class="{{ $status === $tab ? 'font-bold text-purple' : 'text-gray-600' }}" @if ($status === $tab) aria-current="page" @endif>{{ trans('bank-transfer::general.statuses.' . $tab) }}</a>
            @endforeach
        </nav>

        <div class="overflow-x-auto mb-8">
            @if ($submissions->isEmpty())
                <p class="text-sm">{{ trans('bank-transfer::general.submissions.empty') }}</p>
            @else
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b text-gray-600">
                            <th class="py-2 ltr:text-left rtl:text-right">{{ trans('bank-transfer::general.fields.paid_at') }}</th>
                            <th class="py-2 ltr:text-left rtl:text-right">{{ trans('bank-transfer::general.submissions.invoice') }}</th>
                            <th class="py-2 ltr:text-left rtl:text-right">{{ trans('bank-transfer::general.fields.payer_name') }}</th>
                            <th class="py-2 ltr:text-left rtl:text-right">{{ trans('bank-transfer::general.fields.amount') }}</th>
                            <th class="py-2 ltr:text-left rtl:text-right">{{ trans('bank-transfer::general.fields.reference') }}</th>
                            <th class="py-2"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($submissions as $submission)
                            <tr class="border-b" data-testid="bt-submission-row" data-uuid="{{ $submission->uuid }}">
                                <td class="py-2"><x-date :date="$submission->paid_at" /></td>
                                <td class="py-2">{{ $submission->document?->document_number }}</td>
                                <td class="py-2">{{ $submission->payer_name }}</td>
                                <td class="py-2">{{ money($submission->amount, $submission->currency_code) }}</td>
                                <td class="py-2" dir="ltr">{{ $submission->reference }}</td>
                                <td class="py-2"><a href="{{ route('bank-transfer.submissions.show', $submission->uuid) }}" class="text-purple">{{ trans('bank-transfer::general.submissions.details') }}</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>

                <div class="mt-4">{{ $submissions->withQueryString()->links() }}</div>
            @endif
        </div>
    </x-slot>
</x-layouts.admin>
