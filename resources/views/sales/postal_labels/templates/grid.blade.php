<table class="grid-table">
    @foreach ($labels->chunk(2) as $row)
        <tr>
            @foreach ($row as $label)
                <td class="grid-cell">
                    <table class="grid-card">
                        <tr>
                            <td class="grid-inner">
                                <table class="grid-title">
                                    <tr>
                                        <td>
                                            <img src="{{ \App\Utilities\PostalLabels::icon('home') }}" width="14" height="14" alt="" />
                                            {{ trans('postal_labels.sender_info') }}
                                        </td>
                                    </tr>
                                </table>
                                @include('sales.postal_labels.partials.lines', ['side' => 'sender', 'order' => ['name', 'address', 'phone', 'zip_code'], 'class' => 'grid-line'])

                                <table class="grid-title" style="margin-top: 3mm;">
                                    <tr>
                                        <td>
                                            <img src="{{ \App\Utilities\PostalLabels::icon('pin') }}" width="14" height="14" alt="" />
                                            {{ trans('postal_labels.receiver_info') }}
                                        </td>
                                    </tr>
                                </table>
                                @include('sales.postal_labels.partials.lines', ['side' => 'receiver', 'order' => ['name', 'address', 'phone', 'zip_code'], 'class' => 'grid-line'])

                                @if ($options['show_fragile'])
                                    <table class="grid-fragile">
                                        <tr><td>{{ $options['fragile_text'] }}</td></tr>
                                    </table>
                                @endif
                            </td>
                        </tr>
                    </table>
                </td>
            @endforeach

            @if ($row->count() < 2)
                <td class="grid-cell"></td>
            @endif
        </tr>
    @endforeach
</table>
