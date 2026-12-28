@php $rows = $class->row_values[$table_key][$id] ?? []; @endphp

<tr class="hover:bg-gray-100 border-b">
    <td class="{{ $class->column_name_width }} w-24 py-2 ltr:text-left rtl:text-right text-black-400" title="{{ $row_name }}">
        {{ $row_name }}
    </td>

    @foreach($rows as $date => $cell_value)
    <td class="{{ $class->column_value_width }} py-2 ltr:text-right rtl:text-left text-alignment-right text-black-400 text-xs {{ $cell_value < 0 ? 'text-red-500' : '' }}">
        @if ($cell_value < 0)
            ({{ \App\Utilities\DisplayScale::format(abs($cell_value)) }})
        @else
            {{ \App\Utilities\DisplayScale::format($cell_value) }}
        @endif
    </td>
    @endforeach
</tr>
