<x-layouts.admin>
    <x-slot name="title">{{ trans_choice('cheques::general.cheques', 2) }}</x-slot>

    <x-slot name="buttons">
        <a href="{{ route('cheques.cheques.export', request()->query() + ['direction' => $direction]) }}" class="chq-btn">{{ trans('cheques::general.buttons.export') }}</a>
        <a href="{{ route('cheques.cheques.print', request()->query() + ['direction' => $direction]) }}" target="_blank" class="chq-btn">{{ trans('cheques::general.buttons.print') }}</a>
    </x-slot>

    <x-slot name="content">
        @include('cheques::partials.styles')

        <div class="chq-tabs">
            <a href="{{ route('cheques.cheques.index', ['direction' => 'received']) }}" class="{{ $direction === 'received' ? 'active' : '' }}">{{ trans('cheques::general.directions.received') }}</a>
            <a href="{{ route('cheques.cheques.index', ['direction' => 'issued']) }}" class="{{ $direction === 'issued' ? 'active' : '' }}">{{ trans('cheques::general.directions.issued') }}</a>
        </div>

        {{-- L-04 --}}
        <form method="GET" action="{{ route('cheques.cheques.index') }}" class="chq-card">
            <input type="hidden" name="direction" value="{{ $direction }}">
            <div class="chq-grid">
                <div class="chq-field">
                    <label>{{ trans('cheques::general.fields.search') }}</label>
                    <input type="text" name="q" class="chq-input" value="{{ request('q') }}" placeholder="{{ trans('cheques::general.fields.number') }} / {{ trans('cheques::general.fields.sayad_id') }}">
                </div>
                <div class="chq-field">
                    <label>{{ trans('cheques::general.fields.status') }}</label>
                    <select name="status" class="chq-input">
                        <option value="">—</option>
                        @foreach ($statuses as $status)
                            <option value="{{ $status }}" @selected(request('status') === $status)>{{ trans('cheques::general.statuses.' . $direction . '.' . $status) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="chq-field">
                    <label>{{ trans('cheques::general.fields.due_at') }} ({{ trans('cheques::general.fields.from') }})</label>
                    <input type="text" name="due_from" class="chq-input chq-jdate" autocomplete="off" value="{{ company_date_input(request('due_from')) }}">
                </div>
                <div class="chq-field">
                    <label>{{ trans('cheques::general.fields.due_at') }} ({{ trans('cheques::general.fields.to') }})</label>
                    <input type="text" name="due_to" class="chq-input chq-jdate" autocomplete="off" value="{{ company_date_input(request('due_to')) }}">
                </div>
                <div class="chq-field">
                    <label>{{ trans('cheques::general.fields.contact') }}</label>
                    <select name="contact_id" class="chq-input">
                        <option value="">—</option>
                        @foreach ($contacts as $id => $name)
                            <option value="{{ $id }}" @selected(request('contact_id') == $id)>{{ $name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="chq-field">
                    <label>{{ trans('cheques::general.fields.bank_name') }}</label>
                    <input type="text" name="bank" class="chq-input" value="{{ request('bank') }}">
                </div>
            </div>
            <div class="chq-actions" style="margin-top:12px">
                <button type="submit" class="chq-btn chq-btn-primary">{{ trans('cheques::general.buttons.filter') }}</button>
                <a href="{{ route('cheques.cheques.index', ['direction' => $direction]) }}" class="chq-btn">{{ trans('cheques::general.buttons.clear') }}</a>
            </div>
        </form>

        {{-- L-02, L-03 --}}
        <div class="chq-card chq-table-wrap">
            <table class="chq-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>{{ trans('cheques::general.fields.number') }}</th>
                        <th>{{ trans('cheques::general.fields.sayad_id') }}</th>
                        <th class="chq-num">{{ trans('cheques::general.fields.amount') }}</th>
                        <th>{{ trans('cheques::general.fields.due_at') }}</th>
                        <th>{{ trans('cheques::general.fields.bank_name') }}</th>
                        <th>{{ trans('cheques::general.fields.branch_code') }}</th>
                        <th>{{ trans('cheques::general.fields.status') }}</th>
                        <th>{{ trans('cheques::general.fields.description') }}</th>
                        <th>{{ trans('cheques::general.fields.location') }}</th>
                        <th>{{ trans('cheques::general.fields.contact') }}</th>
                        <th>{{ $direction === 'received' ? trans('cheques::general.fields.holder') : trans('cheques::general.fields.owner_name') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($cheques as $index => $cheque)
                        <tr>
                            <td>{{ $cheques->firstItem() + $index }}</td>
                            <td><a href="{{ route('cheques.cheques.show', $cheque->id) }}" style="color:#55588b;font-weight:600">{{ $cheque->number }}</a></td>
                            <td>{{ $cheque->sayad_id }}</td>
                            <td class="chq-num"><x-money :amount="$cheque->amount" :currency="$cheque->currency_code" /></td>
                            <td class="{{ $cheque->is_overdue ? 'chq-overdue' : '' }}">{{ company_date($cheque->due_at) }}</td>
                            <td>{{ $cheque->bank_name }}</td>
                            <td>{{ $cheque->branch_code }}</td>
                            <td>@include('cheques::partials.status', ['cheque' => $cheque])</td>
                            <td>{{ \Illuminate\Support\Str::limit($cheque->description, 40) }}</td>
                            <td>{{ $cheque->location->name }}</td>
                            <td>{{ $cheque->contact->name }}</td>
                            <td>{{ $direction === 'received' ? $cheque->holder->name : $cheque->owner_name }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="12" class="chq-muted">{{ trans('cheques::general.labels.no_records') }}</td></tr>
                    @endforelse
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="3">{{ trans('cheques::general.labels.sum') }} ({{ $totals['count'] }})</td>
                        <td class="chq-num">
                            @foreach ($totals['amount'] as $code => $sum)
                                <div><x-money :amount="$sum" :currency="$code" /></div>
                            @endforeach
                        </td>
                        <td colspan="8"></td>
                    </tr>
                </tfoot>
            </table>
        </div>

        {{ $cheques->links() }}
    </x-slot>
</x-layouts.admin>
