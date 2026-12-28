@php($isBill = \Illuminate\Support\Str::startsWith($type, 'bill'))
<style>
.shop-invoice { color:#111; font-size:12px; line-height:1.8; }
.shop-invoice table { width:100%; border-collapse:collapse; table-layout:fixed; }
.shop-invoice td, .shop-invoice th { padding:4px 6px; font-size:11px; line-height:1.6; vertical-align:top; overflow-wrap:anywhere; }
.shop-invoice .shop-header td { border:0; padding-bottom:22px; }
.shop-invoice .shop-logo { width:100px; max-height:110px; object-fit:contain; }
.shop-invoice .shop-buyer { border:1px solid #888; margin:8px 0 12px; }
.shop-invoice .shop-buyer-label { background:#ddd; width:10%; text-align:center; vertical-align:middle; }
.shop-invoice .shop-items th { background:#ddd; border-top:1px solid #888; border-bottom:1px solid #888; color:#111; text-align:{{ language()->direction() === "rtl" ? "right" : "left" }}; }
.shop-invoice .shop-items td { border-bottom:1px solid #999; }
.shop-invoice .shop-items thead { display:table-header-group; }
.shop-invoice .shop-items tr { page-break-inside:avoid; }
.shop-invoice .shop-summary { margin-top:12px; }
.shop-invoice .shop-summary td { border-bottom:1px solid #bbb; }
.shop-invoice .shop-signatures { margin-top:35px; page-break-inside:avoid; }
.shop-invoice .shop-signatures td { text-align:center; height:115px; }
.shop-invoice .shop-footer { text-align:center; color:#666; font-size:9px; margin-top:45px; }
@media print { .shop-invoice .shop-footer { position:fixed; bottom:0; left:0; right:0; } }
</style>
<div class="print-template shop-invoice" data-testid="shop-invoice" dir="{{ language()->direction() }}">
    <table class="shop-header"><tr>
        <td style="width:18%">@if (! $isBill && ! $hideCompanyLogo)<img class="shop-logo" src="{{ $logo }}" alt="{{ setting('company.name') }}">@endif</td>
        <td style="width:52%;">
            @if ($isBill)
                @if (! $hideContactName)<strong>{{ $document->contact_name }}</strong><br>@endif
                @if (! $hideContactAddress)<x-nl2br :value="$document->contact_address" /> <x-nl2br :value="$document->contact_location" /><br>@endif
                @if (! $hideContactPhone){{ $document->contact_phone }}<br>@endif
                @if (! $hideContactEmail)<span dir="ltr">{{ $document->contact_email }}</span><br>@endif
                @if (! $hideContactTaxNumber && $document->contact_tax_number){{ trans('general.tax_number') }}: {{ $document->contact_tax_number }}@endif
            @elseif (! $hideCompanyDetails)
                @if (! $hideCompanyName)<strong>{{ setting('company.name') }}</strong><br>@endif
                @if (! $hideCompanyAddress)<x-nl2br :value="setting('company.address')" /><br>@endif
                @if (! $hideCompanyPhone){{ setting('company.phone') }}<br>@endif
                @if (! $hideCompanyEmail)<span dir="ltr">{{ setting('company.email') }}</span><br>@endif
                @if (! $hideCompanyTaxNumber && setting('company.tax_number')){{ trans('general.tax_number') }}: {{ setting('company.tax_number') }}@endif
            @endif
        </td>
        <td style="width:30%; text-align:left">
            <strong data-testid="shop-document-title">{{ trans_choice($isBill ? 'general.bills' : 'general.invoices', 1) }}</strong><br>
            @if (! $hideDocumentNumber){{ trans($textDocumentNumber) }}: <span dir="ltr">{{ $document->document_number }}</span><br>@endif
            @if (! $hideIssuedAt){{ trans($textIssuedAt) }}: @date($document->issued_at)<br>@endif
            @if (! $hideDueAt){{ trans($textDueAt) }}: @date($document->due_at)@endif
        </td>
    </tr></table>
    <table class="shop-buyer" data-testid="shop-buyer"><tr>
        <td class="shop-buyer-label"><strong>{{ trans('shop_invoice.buyer') }}</strong></td>
        <td>
            @if ($isBill)
                @if (! $hideCompanyName)<strong>{{ setting('company.name') }}</strong><br>@endif
                @if (! $hideCompanyAddress)<x-nl2br :value="setting('company.address')" />@endif
            @else
                @if (! $hideContactName)<strong>{{ $document->contact_name }}</strong><br>@endif
                @if (! $hideContactAddress)<x-nl2br :value="$document->contact_address" /> <x-nl2br :value="$document->contact_location" />@endif
            @endif
        </td>
        <td style="width:34%">
            @if ($isBill)
                @if (! $hideCompanyPhone){{ setting('company.phone') }}<br>@endif
                @if (! $hideCompanyEmail)<span dir="ltr">{{ setting('company.email') }}</span><br>@endif
                @if (! $hideCompanyTaxNumber && setting('company.tax_number')){{ trans('general.tax_number') }}: {{ setting('company.tax_number') }}@endif
            @else
                @if (! $hideContactPhone){{ $document->contact_phone }}<br>@endif
                @if (! $hideContactEmail)<span dir="ltr">{{ $document->contact_email }}</span><br>@endif
                @if (! $hideContactTaxNumber && $document->contact_tax_number){{ trans('general.tax_number') }}: {{ $document->contact_tax_number }}@endif
            @endif
        </td>
    </tr></table>
    @if (! $hideItems)
    <table class="shop-items"><thead><tr>
        <th style="width:8%">{{ trans('shop_invoice.row') }}</th>
        <th style="width:38%">{{ trans_choice($textItems, 2) }}</th>
        @if (! $hideQuantity)<th>{{ trans($textQuantity) }}</th>@endif
        @if (! $hidePrice)<th>{{ trans($textPrice) }}</th>@endif
        @if (! $hideDiscount && in_array(setting('localisation.discount_location', 'total'), ['item', 'both']))<th>{{ trans('invoices.discount') }}</th>@endif
        @if (! $hideAmount)<th>{{ trans($textAmount) }}</th>@endif
    </tr></thead><tbody>
        @foreach ($document->items as $item)
        <tr>
            <td>{{ $loop->iteration }}</td>
            <td>@if (! $hideName){{ $item->name }}@endif
                @if (! $hideDescription && $item->description)<br><small><x-nl2br :value="$item->description" /></small>@endif
            </td>
            @if (! $hideQuantity)<td>{{ $item->quantity }}</td>@endif
            @if (! $hidePrice)<td><x-money :amount="$item->price" :currency="$document->currency_code" /></td>@endif
            @if (! $hideDiscount && in_array(setting('localisation.discount_location', 'total'), ['item', 'both']))
                <td>@if ($item->discount_type === 'percentage'){{ $item->discount }}%@else<x-money :amount="$item->discount" :currency="$document->currency_code" />@endif</td>
            @endif
            @if (! $hideAmount)<td><x-money :amount="$item->total" :currency="$document->currency_code" /></td>@endif
        </tr>
        @endforeach
    </tbody></table>
    @endif
    <table style="margin-top:12px"><tr><td style="width:52%">
        @if (! $hideNote && $document->notes)<x-nl2br :value="$document->notes" />@endif
    </td><td>
        <table class="shop-summary">
        @foreach ($document->totals_sorted as $total)
            @continue($total->code === 'item_discount')
            <tr><td>{{ trans($total->title) }}</td><td><x-money :amount="$total->amount" :currency="$document->currency_code" /></td></tr>
        @endforeach
        @if ($document->paid)
            <tr><td>{{ trans('invoices.paid') }}</td><td><x-money :amount="$document->paid" :currency="$document->currency_code" /></td></tr>
        @endif
        <tr><td><strong>{{ trans('shop_invoice.amount_due') }}</strong></td><td><strong><x-money :amount="$document->amount_due" :currency="$document->currency_code" /></strong></td></tr>
        </table>
    </td></tr></table>
    <table class="shop-signatures"><tr>
        <td>{{ trans('shop_invoice.buyer_signature') }}</td>
        <td>{{ trans('shop_invoice.seller_signature') }}</td>
    </tr></table>
    <div class="shop-footer" @if ($print) style="position:fixed; bottom:0; left:0; right:0; text-align:center; font-size:9px; color:#666" @endif>{{ setting('company.name') }}</div>
</div>
