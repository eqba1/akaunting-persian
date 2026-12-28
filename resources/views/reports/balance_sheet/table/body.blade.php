<tbody>
    @if (! empty($class->row_names[$table_key]))
        @foreach($class->row_names[$table_key] as $id => $row_name)
            @include($class->views['detail.table.row'], ['id' => $id, 'row_name' => $row_name])
        @endforeach
    @else
        <tr>
            <td colspan="{{ count($class->dates) + 1 }}">
                <div class="text-muted pl-0">{{ trans('general.no_records') }}</div>
            </td>
        </tr>
    @endif
</tbody>
