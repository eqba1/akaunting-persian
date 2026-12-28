@stack('add_new_button_start')

@if (! $hideCreate)
    @can($permissionCreate)
        <x-link href="{{ route($createRoute) }}" kind="primary" id="show-more-actions-new-{{ $document->type }}">
            {{ trans('general.title.new', ['type' => trans_choice($textPage, 1)]) }}
        </x-link>
    @endcan
@endif

@stack('edit_button_start')

@if (! in_array($document->status, $hideButtonStatuses))
    @if (! $hideEdit)
        @can($permissionUpdate)
            <x-link href="{{ route($editRoute, $document->id) }}" id="show-more-actions-edit-{{ $document->type }}">
                {{ trans('general.edit') }}
            </x-link>
        @endcan
    @endif
@endif

@stack('edit_button_end')

@if ($document->type === \App\Models\Document\Document::INVOICE_TYPE && \App\Utilities\PostalLabels::enabled())
    @can('read-sales-postal-labels')
        <x-link href="{{ route('invoices.postal-label', $document->id) }}" id="show-more-actions-postal-label-{{ $document->type }}">
            {{ trans('postal_labels.download') }}
        </x-link>
    @endcan
@endif
