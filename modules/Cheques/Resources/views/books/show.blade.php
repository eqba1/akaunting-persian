<x-layouts.admin>
    <x-slot name="title">{{ trans_choice('cheques::general.books', 1) }} {{ $book->account->name }} ({{ $book->serial_start }} - {{ $book->serial_end }})</x-slot>

    <x-slot name="buttons">
        <a href="{{ route('cheques.cheque-books.index') }}" class="chq-btn">{{ trans('cheques::general.buttons.back') }}</a>
        @can('delete-cheques-cheque-books')
            <form method="POST" action="{{ route('cheques.cheque-books.destroy', $book->id) }}" style="display:inline" onsubmit="return confirm({{ \Illuminate\Support\Js::from(trans('cheques::general.buttons.delete') . '?') }})">
                @csrf
                @method('DELETE')
                <button type="submit" class="chq-btn chq-btn-danger">{{ trans('cheques::general.buttons.delete') }}</button>
            </form>
        @endcan
    </x-slot>

    <x-slot name="content">
        @include('cheques::partials.styles')

        <div class="chq-card chq-table-wrap">
            <table class="chq-table">
                <thead>
                    <tr>
                        <th>{{ trans('cheques::general.fields.number') }}</th>
                        <th>{{ trans('cheques::general.fields.sayad_id') }}</th>
                        <th>{{ trans('cheques::general.fields.status') }}</th>
                        <th>{{ trans_choice('cheques::general.cheques', 1) }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($book->leaves as $leaf)
                        <tr>
                            <td>{{ $leaf->serial_number }}</td>
                            <td>{{ $leaf->sayad_id }}</td>
                            <td><span class="chq-badge chq-badge-{{ $leaf->status }}">{{ trans('cheques::general.leaf_statuses.' . $leaf->status) }}</span></td>
                            <td>
                                @if ($leaf->cheque)
                                    <a href="{{ route('cheques.cheques.show', $leaf->cheque_id) }}" style="color:#55588b">{{ money($leaf->cheque->amount, $leaf->cheque->currency_code)->format() }} — {{ $leaf->cheque->contact->name }}</a>
                                @endif
                            </td>
                            <td>
                                @if ($leaf->status === 'unused')
                                    @can('update-cheques-cheque-books')
                                        <form method="POST" action="{{ route('cheques.cheque-books.void-leaf', $leaf->id) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from(trans('cheques::general.buttons.void') . ' ' . $leaf->serial_number . '?') }})">
                                            @csrf
                                            <button type="submit" class="chq-btn chq-btn-danger chq-btn-sm">{{ trans('cheques::general.buttons.void') }}</button>
                                        </form>
                                    @endcan
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-slot>
</x-layouts.admin>
