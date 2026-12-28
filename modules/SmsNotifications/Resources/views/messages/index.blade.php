<x-layouts.admin>
    <x-slot name="title">{{ trans('sms-notifications::general.messages.title') }}</x-slot>

    <x-slot name="content">
        @include('sms-notifications::partials.flash')

        <p class="my-4 text-sm"><a href="{{ route('sms-notifications.settings.edit') }}" class="text-purple">{{ trans('sms-notifications::general.messages.back') }}</a></p>

        <div class="overflow-x-auto mb-8">
            @if ($messages->isEmpty())
                <p class="text-sm" data-testid="sms-empty">{{ trans('sms-notifications::general.messages.empty') }}</p>
            @else
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b text-gray-600">
                            <th class="py-2 px-2 ltr:text-left rtl:text-right">{{ trans('sms-notifications::general.messages.date') }}</th>
                            <th class="py-2 px-2 ltr:text-left rtl:text-right">{{ trans('sms-notifications::general.messages.event') }}</th>
                            <th class="py-2 px-2 ltr:text-left rtl:text-right">{{ trans('sms-notifications::general.messages.receptor') }}</th>
                            <th class="py-2 px-2 ltr:text-left rtl:text-right">{{ trans('sms-notifications::general.messages.invoice') }}</th>
                            <th class="py-2 px-2 ltr:text-left rtl:text-right">{{ trans('sms-notifications::general.messages.status') }}</th>
                            <th class="py-2 px-2 ltr:text-left rtl:text-right">{{ trans('sms-notifications::general.messages.detail') }}</th>
                            <th class="py-2 px-2 ltr:text-left rtl:text-right">{{ trans('sms-notifications::general.messages.attempts') }}</th>
                            <th class="py-2 px-2"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($messages as $message)
                            <tr class="border-b align-top" data-testid="sms-row" data-id="{{ $message->id }}" data-status="{{ $message->status }}" data-event="{{ $message->event }}">
                                <td class="py-2 px-2 whitespace-nowrap"><x-date :date="$message->created_at" /></td>
                                <td class="py-2 px-2">{{ trans('sms-notifications::general.events.' . $message->event) }}</td>
                                <td class="py-2 px-2" dir="ltr"><bdi>{{ $message->maskedReceptor() }}</bdi></td>
                                <td class="py-2 px-2">{{ $message->document?->document_number }}</td>
                                <td class="py-2 px-2" data-testid="sms-status">{{ trans('sms-notifications::general.statuses.' . $message->status) }}</td>
                                <td class="py-2 px-2" data-testid="sms-detail">{{ \Modules\SmsNotifications\Http\Controllers\Messages::errorText($message) }}</td>
                                <td class="py-2 px-2">{{ $message->attempts }}</td>
                                <td class="py-2 px-2 whitespace-nowrap space-x-2 rtl:space-x-reverse">
                                    @can('update-sms-notifications-messages')
                                        @if (in_array($message->status, \Modules\SmsNotifications\Models\Message::OPEN, true))
                                            <form method="POST" action="{{ route('sms-notifications.messages.refresh', $message->id) }}" class="inline">
                                                @csrf
                                                @method('PATCH')
                                                <button type="submit" class="text-purple" data-testid="sms-refresh">{{ trans('sms-notifications::general.messages.refresh') }}</button>
                                            </form>
                                        @endif

                                        @if ($message->status === \Modules\SmsNotifications\Models\Message::REFUSED && $message->receptor)
                                            <form method="POST" action="{{ route('sms-notifications.messages.retry', $message->id) }}" class="inline">
                                                @csrf
                                                @method('PATCH')
                                                <button type="submit" class="text-purple" data-testid="sms-retry">{{ trans('sms-notifications::general.messages.retry') }}</button>
                                            </form>
                                        @endif
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>

                <div class="mt-4">{{ $messages->withQueryString()->links() }}</div>
            @endif
        </div>
    </x-slot>
</x-layouts.admin>
