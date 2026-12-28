@foreach ($labels as $label)
    <div class="simple-label">
        <table class="simple-table">
            <tr>
                <td class="simple-head">{{ trans('postal_labels.receiver') }}</td>
                <td class="simple-head simple-head-sender">{{ trans('postal_labels.sender') }}</td>
            </tr>
            <tr>
                <td>
                    @include('sales.postal_labels.partials.lines', ['side' => 'receiver', 'order' => ['name', 'address', 'zip_code', 'phone'], 'bold' => ['name', 'phone']])
                </td>
                <td>
                    @include('sales.postal_labels.partials.lines', ['side' => 'sender', 'order' => ['name', 'address', 'zip_code', 'phone']])
                </td>
            </tr>
        </table>

        @if ($options['footer'])
            <div class="simple-note">{{ $options['footer'] }}</div>
        @endif
    </div>
@endforeach
