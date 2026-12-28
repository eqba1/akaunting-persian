@foreach ($labels as $label)
    <div class="bordered-label">
        <table class="bordered-table">
            <tr>
                <td class="bordered-head">
                    <img src="{{ \App\Utilities\PostalLabels::icon('home') }}" width="18" height="18" alt="" />
                    {{ trans('postal_labels.sender') }}
                </td>
                <td>
                    @include('sales.postal_labels.partials.lines', ['side' => 'sender', 'order' => ['name', 'address', 'zip_code', 'phone']])
                </td>
            </tr>
            <tr>
                <td class="bordered-head">
                    <img src="{{ \App\Utilities\PostalLabels::icon('pin') }}" width="18" height="18" alt="" /><br />
                    {{ trans('postal_labels.receiver') }}
                </td>
                <td class="b">
                    @include('sales.postal_labels.partials.lines', ['side' => 'receiver', 'order' => ['name', 'address', 'zip_code', 'phone'], 'bold' => ['name', 'address', 'zip_code', 'phone']])
                </td>
            </tr>
        </table>

        @if ($options['show_fragile'])
            <table class="bordered-fragile">
                <tr><td>{{ $options['fragile_text'] }}</td></tr>
            </table>
        @endif

        @if ($options['website'] || $options['instagram'] || $options['whatsapp'])
            <div class="bordered-socials">
                @if ($options['website'])
                    <img src="{{ \App\Utilities\PostalLabels::icon('globe') }}" width="11" height="11" alt="" /> {{ $options['website'] }} &nbsp;&nbsp;
                @endif
                @if ($options['instagram'])
                    <img src="{{ \App\Utilities\PostalLabels::icon('instagram') }}" width="11" height="11" alt="" /> {{ $options['instagram'] }} &nbsp;&nbsp;
                @endif
                @if ($options['whatsapp'])
                    <img src="{{ \App\Utilities\PostalLabels::icon('whatsapp') }}" width="11" height="11" alt="" /> {{ $options['whatsapp'] }}
                @endif
            </div>
        @endif

        @if ($options['footer'])
            <div class="bordered-note">{{ $options['footer'] }}</div>
        @endif
    </div>
@endforeach
