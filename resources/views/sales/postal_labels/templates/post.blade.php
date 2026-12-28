@foreach ($labels as $label)
    <div class="post-card">
        <table>
            <tr>
                <td class="post-side">
                    <div class="post-logo">
                        @if ($options['logo'])
                            <img src="{{ $options['logo'] }}" style="max-height: 22mm; max-width: 40mm;" alt="" />
                        @else
                            <img src="{{ \App\Utilities\PostalLabels::icon('mailbox', '#f5c400') }}" width="70" height="70" alt="" />
                        @endif
                    </div>

                    <div class="post-shop">{{ $options['shop_name'] }}</div>

                    <table class="post-method">
                        <tr><td><table class="post-inner"><tr><td class="post-pill">{{ $options['shipping_method'] }}</td></tr></table></td></tr>
                    </table>

                    <table class="post-date">
                        <tr>
                            <td>
                                <table class="post-inner">
                                    <tr>
                                        <td class="post-date-inner">
                                            <div class="post-date-title">{{ trans('postal_labels.print_date') }}</div>
                                            <div class="post-date-value">{{ $options['print_date'] }}</div>
                                        </td>
                                    </tr>
                                </table>
                            </td>
                        </tr>
                    </table>

                    @if ($options['show_fragile'])
                        <table class="post-fragile">
                            <tr><td>« {{ $options['fragile_text'] }} »</td></tr>
                        </table>
                    @endif

                    @if ($label->reference)
                        <div class="center muted" style="margin-top: 2mm;">{{ trans('postal_labels.reference') }}: {{ $label->reference }}</div>
                    @endif
                </td>

                <td class="post-main">
                    <table class="post-box">
                        <tr>
                            <td>
                                <div class="post-box-title">{{ trans('postal_labels.sender') }}</div>
                                @include('sales.postal_labels.partials.lines', ['side' => 'sender', 'order' => ['name', 'address', 'zip_code', 'phone'], 'bold' => ['name']])
                            </td>
                        </tr>
                    </table>

                    <table class="post-box">
                        <tr>
                            <td>
                                <div class="post-box-title">{{ trans('postal_labels.receiver') }}</div>
                                @include('sales.postal_labels.partials.lines', ['side' => 'receiver', 'order' => ['name', 'address', 'zip_code', 'phone'], 'bold' => ['phone']])
                            </td>
                        </tr>
                    </table>

                    @if ($options['footer'])
                        <table class="post-note">
                            <tr><td>{{ $options['footer'] }}</td></tr>
                        </table>
                    @endif
                </td>
            </tr>
        </table>
    </div>
@endforeach
