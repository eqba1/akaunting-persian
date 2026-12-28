<p data-testid="report-display-scale" class="text-sm my-3">{{ trans('display_scale.notice', ['scale' => \App\Utilities\DisplayScale::label()]) }}</p>
@include($class->views['detail.content.header'])

<div class="overflow-x-scroll large-overflow-unset mb-8">
    <table class="w-full small-table-width rp-border-collapse">
        <tbody>
            <tr class="border-b">
                <td class="{{ $class->column_name_width }} w-24 py-2 ltr:text-left rtl:text-right text-black-400 uppercase font-bold">
                    {{ trans('reports.opening_cash') }}
                </td>

                @foreach($class->dates as $date)
                @php $value = $class->opening_cash[$date] ?? 0; @endphp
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

@foreach($class->tables as $table_key => $table_name)
    @include($class->views['detail.table'])
@endforeach

@include($class->views['detail.content.footer'])
