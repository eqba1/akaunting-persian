{{-- One document in a desktop list. $detail shows its kind, otherwise its date. --}}
@php
    $icons = ['bill' => 'receipt-text', 'cheque' => 'banknote', 'invoice' => 'arrow-down-left'];
    $routes = ['bill' => ['bills.show', 'read-purchases-bills'], 'invoice' => ['invoices.show', 'read-sales-invoices'], 'cheque' => ['cheques.cheques.show', 'read-cheques-cheques']];
@endphp
<a class="as-doc" href="{{ route($routes[$entry['kind']][0], $entry['id']) }}" title="مشاهده سند">
    <span class="as-tile as-{{ $entry['tone'] }}">{{ \App\Utilities\Ashkra::icon($icons[$entry['kind']]) }}</span>
    <span class="as-two"><strong>{{ $entry['name'] }}</strong><small>{{ $detail ? $entry['title'] : \App\Utilities\Jalali::format(\App\Utilities\Date::parse($entry['day']), 'j F Y', true) }}</small></span>
    <span class="as-two as-end"><span class="as-chip as-{{ $entry['tone'] }}">{{ $entry['state'] }}</span><b>{{ $entry['amount'] }}</b></span>
</a>
