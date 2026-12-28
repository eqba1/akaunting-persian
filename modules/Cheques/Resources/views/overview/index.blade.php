<x-layouts.admin>
    <x-slot name="title">{{ trans('cheques::general.menu.overview') }}</x-slot>

    <x-slot name="buttons">
        <button type="button" class="chq-btn" onclick="window.print()">{{ trans('cheques::general.buttons.print') }}</button>
    </x-slot>

    <x-slot name="content">
        @include('cheques::partials.styles')

        <form method="GET" action="{{ route('cheques.overview') }}" class="chq-card chq-noprint">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <div class="chq-grid">
                <div class="chq-field">
                    <label>{{ trans('cheques::general.fields.from') }}</label>
                    <input type="text" name="from" class="chq-input chq-jdate" autocomplete="off" value="{{ company_date_input($from) }}">
                </div>
                <div class="chq-field">
                    <label>{{ trans('cheques::general.fields.to') }}</label>
                    <input type="text" name="to" class="chq-input chq-jdate" autocomplete="off" value="{{ company_date_input($to) }}">
                </div>
                <div class="chq-field" style="align-self:end">
                    <button type="submit" class="chq-btn chq-btn-primary">{{ trans('cheques::general.buttons.filter') }}</button>
                </div>
            </div>
        </form>

        <div class="chq-tabs">
            @foreach (['banks', 'cash', 'contacts', 'received', 'issued'] as $item)
                <a href="{{ route('cheques.overview', ['tab' => $item, 'from' => $from, 'to' => $to]) }}" class="{{ $tab === $item ? 'active' : '' }}">{{ trans('cheques::general.overview.tabs.' . $item) }}</a>
            @endforeach
        </div>

        <div class="chq-card chq-table-wrap">
            @if (empty($data))
                <p class="chq-muted">{{ trans('cheques::general.labels.no_records') }}</p>
            @elseif (in_array($tab, ['banks', 'cash']))
                @php $columns = ['opening', 'receipts', 'payments', 'balance', 'blocked', 'payable', 'in_collection']; @endphp
                <table class="chq-table">
                    <thead>
                        <tr>
                            <th>{{ trans('cheques::general.fields.bank_account_number') }}</th>
                            <th>{{ trans('general.name') }}</th>
                            @foreach ($columns as $column)
                                <th class="chq-num">{{ trans('cheques::general.overview.' . $column) }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($data as $code => $group)
                            <tr class="chq-group"><td colspan="{{ count($columns) + 2 }}">{{ trans('cheques::general.overview.currency', ['code' => $code]) }} ({{ count($group['rows']) }})</td></tr>
                            @foreach ($group['rows'] as $row)
                                <tr>
                                    <td>{{ $row['number'] }}</td>
                                    <td>{{ $row['name'] }}</td>
                                    @foreach ($columns as $column)
                                        <td class="chq-num">{{ money($row[$column], $code)->format() }}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                            <tr>
                                <td colspan="2"><strong>{{ trans('cheques::general.labels.sum') }}</strong></td>
                                @foreach ($columns as $column)
                                    <td class="chq-num"><strong>{{ money($group['totals'][$column] ?? 0, $code)->format() }}</strong></td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @elseif ($tab === 'contacts')
                @php $columns = ['received' => 'received_open', 'bounced' => 'bounced', 'issued' => 'issued_open']; @endphp
                <table class="chq-table">
                    <thead>
                        <tr>
                            <th>{{ trans('cheques::general.fields.contact') }}</th>
                            @foreach ($columns as $key => $label)
                                <th class="chq-num">{{ trans('cheques::general.overview.' . $label) }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($data as $code => $group)
                            <tr class="chq-group"><td colspan="4">{{ trans('cheques::general.overview.currency', ['code' => $code]) }}</td></tr>
                            @foreach ($group['rows'] as $contact_id => $row)
                                <tr>
                                    <td><a href="{{ route('cheques.cheques.index', ['contact_id' => $contact_id]) }}" style="color:#55588b">{{ $row['name'] }}</a></td>
                                    @foreach ($columns as $key => $label)
                                        <td class="chq-num">
                                            @if (! empty($row[$key]))
                                                {{ money($row[$key], $code)->format() }} <span class="chq-muted">({{ $row[$key . '_count'] }})</span>
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                            <tr>
                                <td><strong>{{ trans('cheques::general.labels.sum') }}</strong></td>
                                @foreach ($columns as $key => $label)
                                    <td class="chq-num"><strong>{{ money($group['totals'][$key] ?? 0, $code)->format() }}</strong></td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @else
                <table class="chq-table">
                    <thead>
                        <tr>
                            <th>{{ trans('cheques::general.fields.status') }}</th>
                            <th class="chq-num">{{ trans('cheques::general.fields.count') }}</th>
                            <th class="chq-num">{{ trans('cheques::general.overview.total_all') }}</th>
                            <th class="chq-num">{{ trans('cheques::general.overview.total_period') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($data as $code => $group)
                            <tr class="chq-group"><td colspan="4">{{ trans('cheques::general.overview.currency', ['code' => $code]) }}</td></tr>
                            @foreach ($group['rows'] as $status => $row)
                                <tr>
                                    <td><a href="{{ route('cheques.cheques.index', ['direction' => $tab, 'status' => $status]) }}" style="color:#55588b">{{ trans('cheques::general.statuses.' . $tab . '.' . $status) }}</a></td>
                                    <td class="chq-num">{{ $row['count'] }}</td>
                                    <td class="chq-num">{{ money($row['total'], $code)->format() }}</td>
                                    <td class="chq-num">{{ money($row['period'], $code)->format() }}</td>
                                </tr>
                            @endforeach
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </x-slot>
</x-layouts.admin>
