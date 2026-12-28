@stack('button_group_start')

@if (! $hideActionsDropdown)
    <x-dropdown id="show-more-actions-{{ $contact->type }}">
        <x-slot name="trigger">
            <span class="material-icons pointer-events-none">more_horiz</span>
        </x-slot>

        @stack('delete_button_start')

        @if (! $hideButtonDuplicate)
            @can($permissionCreate)
                <x-dropdown.link href="{{ route($routeButtonDuplicate, $contact->id) }}" id="show-more-actions-duplicate-{{ $contact->type }}">
                    {{ trans('general.duplicate') }}
                </x-dropdown.link>
            @endcan
        @endif

        @if ($contact->type === \App\Models\Common\Contact::CUSTOMER_TYPE && \App\Utilities\PostalLabels::enabled())
            @can('read-sales-postal-labels')
                <x-dropdown.link href="{{ route('customers.postal-label', $contact->id) }}" id="show-more-actions-postal-label-{{ $contact->type }}">
                    {{ trans('postal_labels.download') }}
                </x-dropdown.link>
            @endcan

            @can('create-sales-postal-labels')
                <x-dropdown.link href="{{ route('postal-labels.create', ['contact_ids' => [$contact->id]]) }}" id="show-more-actions-new-postal-label-{{ $contact->type }}">
                    {{ trans('general.title.new', ['type' => trans_choice('postal_labels.postal_labels', 1)]) }}
                </x-dropdown.link>
            @endcan
        @endif

        <x-dropdown.divider />

        @stack('delete_button_start')

        @if (! $hideButtonDelete)
            @can($permissionDelete)
                <x-delete-link :model="$contact" :route="$routeButtonDelete" :text="$textDeleteModal" />
            @endcan
        @endif

        @stack('delete_button_end')
    </x-dropdown>
@endif

@stack('button_group_end')
