<div class="overflow-x-scroll large-overflow-unset mb-8">
    <table class="w-full small-table-width rp-border-collapse">
        <tbody>
            <tr class="border-t-2 border-purple">
                <td class="{{ $class->column_name_width }} w-24 py-2 ltr:text-left rtl:text-right text-black-400 uppercase font-bold">
                    {{ trans('reports.total_liabilities_and_equity') }}
                </td>

                @foreach($class->dates as $date)
                @php $value = $class->total_liabilities_and_equity[$date] ?? 0; @endphp
                <td class="{{ $class->column_value_width }} py-2 ltr:text-right rtl:text-left font-medium text-xs print-alignment {{ $value < 0 ? 'text-red-500' : 'text-black-400' }}">
                    @if ($value < 0)
                        ({{ \App\Utilities\DisplayScale::format(abs($value)) }})
                    @else
                        {{ \App\Utilities\DisplayScale::format($value) }}
                    @endif
                </td>
                @endforeach
            </tr>

            {{-- A non-zero difference means assets do not equal liabilities plus equity. --}}
            @php
                $out_of_balance = collect($class->dates)->contains(function ($date) use ($class) {
                    $assets = $class->total_assets[$date] ?? 0;
                    $claims = $class->total_liabilities_and_equity[$date] ?? 0;

                    return round($assets - $claims, 2) != 0;
                });
            @endphp

            @if ($out_of_balance)
            <tr>
                <td class="{{ $class->column_name_width }} w-24 py-2 ltr:text-left rtl:text-right text-red-500 uppercase font-bold">
                    {{ trans('reports.out_of_balance') }}
                </td>

                @foreach($class->dates as $date)
                @php $difference = ($class->total_assets[$date] ?? 0) - ($class->total_liabilities_and_equity[$date] ?? 0); @endphp
                <td class="{{ $class->column_value_width }} py-2 ltr:text-right rtl:text-left font-medium text-xs print-alignment text-red-500">
                    {{ \App\Utilities\DisplayScale::format($difference) }}
                </td>
                @endforeach
            </tr>
            @endif
        </tbody>
    </table>
</div>
