@foreach ($labels as $label)
    <div class="express-card">
        <table>
            <tr>
                <td class="express-shop">
                    <div class="express-shop-name">{{ $options['shop_name'] }}</div>

                    <table class="express-date">
                        <tr>
                            <td>
                                <div class="b">{{ trans('postal_labels.order_date') }}:</div>
                                <div>{{ $label->order_date }}</div>
                                @if ($label->reference)
                                    <div class="b" style="margin-top: 1mm;">{{ trans('postal_labels.reference') }}:</div>
                                    <div>{{ $label->reference }}</div>
                                @endif
                            </td>
                        </tr>
                    </table>
                </td>

                <td class="express-party">
                    <div class="express-title">
                        <img src="{{ \App\Utilities\PostalLabels::icon('home') }}" width="16" height="16" alt="" />
                        {{ trans('postal_labels.sender') }}:
                    </div>

                    <table class="express-box">
                        <tr>
                            <td>
                                @include('sales.postal_labels.partials.lines', ['side' => 'sender', 'order' => ['name', 'address', 'zip_code', 'phone']])
                            </td>
                        </tr>
                    </table>
                </td>

                <td class="express-arrows">
                    <img src="{{ \App\Utilities\PostalLabels::icon('arrows') }}" width="36" height="36" alt="" style="{{ language()->direction() === 'rtl' ? '' : 'transform: scaleX(-1);' }}" />
                </td>

                <td class="express-party">
                    <div class="express-title">
                        <img src="{{ \App\Utilities\PostalLabels::icon('pin') }}" width="16" height="16" alt="" />
                        {{ trans('postal_labels.receiver') }}:
                        @if ($options['show_fragile'])
                            &nbsp;<span class="express-badge">{{ trans('postal_labels.fragile') }}</span>
                        @endif
                    </div>

                    <table class="express-box">
                        <tr>
                            <td>
                                @include('sales.postal_labels.partials.lines', ['side' => 'receiver', 'order' => ['name', 'address', 'zip_code', 'phone'], 'bold' => ['phone']])
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>

            <tr class="express-foot">
                <td colspan="4">{{ trans('postal_labels.thanks') }} | {{ $options['shop_name'] }}</td>
            </tr>
        </table>
    </div>
@endforeach
