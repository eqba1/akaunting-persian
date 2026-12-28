<!DOCTYPE html>
<html dir="{{ language()->direction() }}" lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <title>{{ trans('cheques::general.buttons.print_cheque') }} {{ $cheque->number }}</title>
    <link rel="stylesheet" href="{{ asset('public/vendor/vazirmatn/css/vazirmatn.css?v=' . version('short')) }}" type="text/css">
    <style>
        @page { size: 180mm 80mm; margin: 0; }
        body { font-family: Vazirmatn, Tahoma, sans-serif; margin: 0; }
        .leaf { position: relative; width: 180mm; height: 80mm; }
        .leaf div { position: absolute; font-size: 14px; }
        .date { top: 12mm; left: 12mm; direction: ltr; }
        .payee { top: 30mm; right: 20mm; }
        .amount { top: 44mm; left: 12mm; direction: ltr; font-weight: bold; }
        .sayad { top: 4mm; left: 12mm; direction: ltr; font-size: 11px; }
    </style>
</head>
<body onload="window.print()">
    <div class="leaf">
        <div class="sayad">{{ $cheque->sayad_id }}</div>
        <div class="date">{{ company_date($cheque->due_at) }}</div>
        <div class="payee">{{ trans('cheques::general.labels.pay_to') }}: {{ $cheque->contact->name }}</div>
        <div class="amount">{{ money($cheque->amount, $cheque->currency_code)->format() }}</div>
    </div>
</body>
</html>
