<x-layouts.admin>
    <x-slot name="title">{{ trans_choice('cheques::general.books', 2) }}</x-slot>

    <x-slot name="buttons">
        @can('create-cheques-cheque-books')
            <a href="{{ route('cheques.cheque-books.create') }}" class="chq-btn chq-btn-primary">{{ trans('cheques::general.buttons.new_book') }}</a>
        @endcan
    </x-slot>

    <x-slot name="content">
        @include('cheques::partials.styles')

        <div class="chq-card chq-table-wrap">
            <table class="chq-table">
                <thead>
                    <tr>
                        <th>{{ trans('cheques::general.kinds.bank') }}</th>
                        <th>{{ trans('cheques::general.fields.serial_start') }}</th>
                        <th>{{ trans('cheques::general.fields.serial_end') }}</th>
                        <th>{{ trans('cheques::general.fields.received_at') }}</th>
                        <th>{{ trans('cheques::general.fields.unused') }}</th>
                        <th>{{ trans('cheques::general.fields.used') }}</th>
                        <th>{{ trans('cheques::general.fields.void') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($books as $book)
                        <tr>
                            <td><a href="{{ route('cheques.cheque-books.show', $book->id) }}" style="color:#55588b;font-weight:600">{{ $book->account->name }}</a></td>
                            <td>{{ $book->serial_start }}</td>
                            <td>{{ $book->serial_end }}</td>
                            <td>{{ company_date($book->received_at) }}</td>
                            <td>{{ $book->unused_count }}</td>
                            <td>{{ $book->used_count }}</td>
                            <td>{{ $book->void_count }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="chq-muted">{{ trans('cheques::general.labels.no_records') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{ $books->links() }}
    </x-slot>
</x-layouts.admin>
