@foreach ($labels as $label)
    <div class="card-frame">
        <table class="card-head">
            <tr>
                <td class="card-shop">
                    @if ($options['logo'])
                        <img src="{{ $options['logo'] }}" style="max-height: 14mm; max-width: 35mm;" alt="" />&nbsp;
                    @endif
                    {{ $options['shop_name'] }}
                </td>
                <td style="text-align: {{ $end }};">
                    <img src="{{ \App\Utilities\PostalLabels::icon('mailbox') }}" width="44" height="44" alt="" />
                </td>
            </tr>
        </table>

        <table class="card-parties">
            <tr>
                <td class="card-party">
                    <div class="card-title">
                        <img src="{{ \App\Utilities\PostalLabels::icon('pin') }}" width="18" height="18" alt="" />
                        <span>{{ trans('postal_labels.receiver') }}</span>
                    </div>
                    @include('sales.postal_labels.partials.lines', ['side' => 'receiver', 'order' => ['name', 'address', 'phone', 'zip_code'], 'bold' => ['name']])
                </td>
                <td class="card-gap"></td>
                <td class="card-party">
                    <div class="card-title">
                        <img src="{{ \App\Utilities\PostalLabels::icon('home') }}" width="18" height="18" alt="" />
                        <span>{{ trans('postal_labels.sender') }}</span>
                    </div>
                    @include('sales.postal_labels.partials.lines', ['side' => 'sender', 'order' => ['name', 'address', 'phone', 'zip_code'], 'bold' => ['name']])
                </td>
            </tr>
        </table>

        @if ($options['show_fragile'])
            <table class="card-fragile">
                <tr>
                    <td>
                        <img src="{{ \App\Utilities\PostalLabels::icon('fragile') }}" width="60" height="60" alt="" /><br />
                        {{ $options['fragile_text'] }}
                    </td>
                </tr>
            </table>
        @endif

        @if ($options['footer'])
            <table class="card-note">
                <tr><td>{{ $options['footer'] }}</td></tr>
            </table>
        @endif

        @if ($label->reference)
            <div class="center muted" style="margin-top: 3mm;">{{ trans('postal_labels.reference') }}: {{ $label->reference }} &nbsp;|&nbsp; {{ trans('postal_labels.order_date') }}: {{ $label->order_date }}</div>
        @endif
    </div>
@endforeach
