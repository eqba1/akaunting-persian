<!DOCTYPE html>
<html dir="{{ language()->direction() }}" lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <title>{{ trans('cheques::general.labels.print_title', ['direction' => trans('cheques::general.directions.' . $direction)]) }}</title>
    <link rel="stylesheet" href="{{ asset('public/vendor/vazirmatn/css/vazirmatn.css?v=' . version('short')) }}" type="text/css">
    <style>
        body { font-family: Vazirmatn, Tahoma, sans-serif; font-size: 12px; margin: 20px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #999; padding: 4px 6px; }
        th { background: #eee; }
        .num { text-align: left; direction: ltr; }
    </style>
</head>
<body onload="window.print()">
    <h2>{{ company()->name }} — {{ trans('cheques::general.labels.print_title', ['direction' => trans('cheques::general.directions.' . $direction)]) }}</h2>
    <table>
        <thead>
            <tr>
                <th>#</th>
                <th>{{ trans('cheques::general.fields.number') }}</th>
                <th>{{ trans('cheques::general.fields.sayad_id') }}</th>
                <th>{{ trans('cheques::general.fields.amount') }}</th>
                <th>{{ trans('cheques::general.fields.due_at') }}</th>
                <th>{{ trans('cheques::general.fields.bank_name') }}</th>
                <th>{{ trans('cheques::general.fields.status') }}</th>
                <th>{{ trans('cheques::general.fields.contact') }}</th>
                <th>{{ trans('cheques::general.fields.location') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($cheques as $i => $cheque)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>{{ $cheque->number }}</td>
                    <td>{{ $cheque->sayad_id }}</td>
                    <td class="num">{{ money($cheque->amount, $cheque->currency_code)->format() }}</td>
                    <td>{{ company_date($cheque->due_at) }}</td>
                    <td>{{ $cheque->bank_name }}</td>
                    <td>{{ trans('cheques::general.statuses.' . $cheque->direction . '.' . $cheque->status) }}</td>
                    <td>{{ $cheque->contact->name }}</td>
                    <td>{{ $cheque->location->name }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <th colspan="3">{{ trans('cheques::general.labels.sum') }} ({{ $cheques->count() }})</th>
                <th class="num">
                    @foreach ($cheques->groupBy('currency_code') as $code => $items)
                        <div>{{ money($items->sum('amount'), $code)->format() }}</div>
                    @endforeach
                </th>
                <th colspan="5"></th>
            </tr>
        </tfoot>
    </table>
</body>
</html>
