@php
    $totals = array_replace(
        array_fill_keys($class->dates ?? [], 0),
        $class->footer_totals[$table_key] ?? []
    );
@endphp

<tfoot>
    <tr>
        <td class="{{ $class->column_name_width }} w-24 py-4 ltr:text-left rtl:text-right text-black-400 font-bold uppercase">
            {{ trans('reports.net_cash_from_' . $table_key) }}
        </td>

        @foreach($totals as $total)
        <td class="{{ $class->column_value_width }} py-4 ltr:text-right rtl:text-left text-black-400 font-medium text-xs print-alignment {{ $total < 0 ? 'text-red-500' : '' }}">
            @if ($total < 0)
                ({{ \App\Utilities\DisplayScale::format(abs($total)) }})
            @else
                {{ \App\Utilities\DisplayScale::format($total) }}
            @endif
        </td>
        @endforeach
    </tr>
</tfoot>
