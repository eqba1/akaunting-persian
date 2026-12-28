<div class="overflow-x-scroll large-overflow-unset mb-8">
    <table class="w-full small-table-width rp-border-collapse">
        <tbody>
            <tr class="border-t-2 border-purple">
                <td class="{{ $class->column_name_width }} w-24 py-2 ltr:text-left rtl:text-right text-black-400 uppercase font-bold">
                    {{ trans('reports.net_cash_flow') }}
                </td>

                @foreach($class->dates as $date)
                @php $value = $class->net_cash_flow[$date] ?? 0; @endphp
                <td class="{{ $class->column_value_width }} py-2 ltr:text-right rtl:text-left font-medium text-xs print-alignment {{ $value < 0 ? 'text-red-500' : 'text-black-400' }}">
                    @if ($value < 0)
                        ({{ \App\Utilities\DisplayScale::format(abs($value)) }})
                    @else
                        {{ \App\Utilities\DisplayScale::format($value) }}
                    @endif
                </td>
                @endforeach
            </tr>

            <tr class="border-t">
                <td class="{{ $class->column_name_width }} w-24 py-2 ltr:text-left rtl:text-right text-black-400 uppercase font-bold">
                    {{ trans('reports.closing_cash') }}
                </td>

                @foreach($class->dates as $date)
                @php $value = $class->closing_cash[$date] ?? 0; @endphp
                <td class="{{ $class->column_value_width }} py-2 ltr:text-right rtl:text-left font-medium text-xs print-alignment {{ $value < 0 ? 'text-red-500' : 'text-black-400' }}">
                    @if ($value < 0)
                        ({{ \App\Utilities\DisplayScale::format(abs($value)) }})
                    @else
                        {{ \App\Utilities\DisplayScale::format($value) }}
                    @endif
                </td>
                @endforeach
            </tr>
        </tbody>
    </table>
</div>
