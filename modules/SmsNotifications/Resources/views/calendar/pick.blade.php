{{-- Jalali day, month and year as native phone lists. $value is a date. --}}
@php
    $picked = array_map('intval', explode('-', \App\Utilities\Jalali::format($value, 'Y-n-j')));
    $thisYear = \App\Utilities\Jalali::yearOf($today);
@endphp
<fieldset class="as-pick">
    <legend>تاریخ سررسید</legend>
    <select name="date" aria-label="روز">@for ($i = 1; $i <= 31; ++$i)<option value="{{ $i }}" @selected($i === $picked[2])>{{ $fa($i) }}</option>@endfor</select>
    <select name="month" aria-label="ماه">@foreach (array_values(\App\Utilities\Jalali::months()) as $i => $name)<option value="{{ $i + 1 }}" @selected($i + 1 === $picked[1])>{{ $name }}</option>@endforeach</select>
    <select name="year" aria-label="سال">@for ($i = min($picked[0], $thisYear - 1); $i <= max($picked[0], $thisYear + 5); ++$i)<option value="{{ $i }}" @selected($i === $picked[0])>{{ $fa($i) }}</option>@endfor</select>
</fieldset>
