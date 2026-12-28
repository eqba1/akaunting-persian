<x-layouts.admin>
    <x-slot name="title">
        {{ trans_choice('postal_labels.postal_labels', 2) }}
    </x-slot>

    <x-slot name="favorite"
        title="{{ trans_choice('postal_labels.postal_labels', 2) }}"
        icon="local_shipping"
        route="postal-labels.index"
    ></x-slot>

    <x-slot name="buttons">
        @can('create-sales-postal-labels')
            <x-link href="{{ route('postal-labels.create') }}" kind="primary" id="index-more-actions-new-postal-label">
                {{ trans('general.title.new', ['type' => trans_choice('postal_labels.postal_labels', 1)]) }}
            </x-link>
        @endcan
    </x-slot>

    <x-slot name="content">
        @if ($created)
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg bg-green-100 text-green-800 px-5 py-3 my-5" id="postal-labels-created">
                <span class="text-sm">{{ trans('postal_labels.messages.download_created') }}</span>

                <div class="flex items-center gap-3">
                    <x-link href="{{ route('postal-labels.print-selected', ['ids' => $created]) }}" target="_blank" id="postal-labels-created-print">
                        {{ trans('general.print') }}
                    </x-link>

                    <x-link href="{{ route('postal-labels.pdf-selected', ['ids' => $created]) }}" kind="primary" id="postal-labels-created-pdf">
                        {{ trans('general.download_pdf') }}
                    </x-link>
                </div>
            </div>
        @endif

        @if ($postal_labels->count() || request()->get('search', false))
            <x-index.container>
                <x-index.search
                    search-string="App\Models\Sale\PostalLabel"
                    bulk-action="App\BulkActions\Sales\PostalLabels"
                />

                <x-table>
                    <x-table.thead>
                        <x-table.tr>
                            <x-table.th kind="bulkaction">
                                <x-index.bulkaction.all />
                            </x-table.th>

                            <x-table.th class="w-4/12">
                                <x-sortablelink column="receiver_name" title="{{ trans('postal_labels.receiver') }}" />
                            </x-table.th>

                            <x-table.th class="w-3/12" hidden-mobile>
                                <x-sortablelink column="receiver_city" title="{{ trans('postal_labels.address') }}" />
                            </x-table.th>

                            <x-table.th class="w-2/12" hidden-mobile>
                                <x-sortablelink column="reference" title="{{ trans('postal_labels.reference') }}" />
                            </x-table.th>

                            <x-table.th class="w-3/12">
                                <x-slot name="first">
                                    <x-sortablelink column="created_at" title="{{ trans('general.created_date') }}" />
                                </x-slot>
                                <x-slot name="second">
                                    <x-sortablelink column="template" title="{{ trans('postal_labels.template') }}" />
                                </x-slot>
                            </x-table.th>
                        </x-table.tr>
                    </x-table.thead>

                    <x-table.tbody>
                        @foreach($postal_labels as $item)
                            <x-table.tr href="{{ route('postal-labels.edit', $item->id) }}">
                                <x-table.td kind="bulkaction">
                                    <x-index.bulkaction.single id="{{ $item->id }}" name="{{ $item->receiver_name }}" />
                                </x-table.td>

                                <x-table.td class="w-4/12">
                                    <x-slot name="first" class="font-bold truncate" override="class">
                                        {{ $item->receiver_name }}
                                    </x-slot>
                                    <x-slot name="second">
                                        {{ $item->receiver_phone }}
                                    </x-slot>
                                </x-table.td>

                                <x-table.td class="w-3/12 truncate" hidden-mobile>
                                    <x-slot name="first">
                                        {{ $item->receiver_city ?: '-' }}
                                    </x-slot>
                                    <x-slot name="second">
                                        {{ $item->receiver_zip_code }}
                                    </x-slot>
                                </x-table.td>

                                <x-table.td class="w-2/12" hidden-mobile>
                                    @if ($item->document_id && $item->document)
                                        <x-link href="{{ route('invoices.show', $item->document_id) }}" override="class" class="border-b border-black border-dashed">
                                            {{ $item->reference ?: $item->document->document_number }}
                                        </x-link>
                                    @else
                                        {{ $item->reference ?: '-' }}
                                    @endif
                                </x-table.td>

                                <x-table.td class="w-3/12">
                                    <x-slot name="first">
                                        <x-date date="{{ $item->created_at }}" />
                                    </x-slot>
                                    <x-slot name="second">
                                        {{ $item->template_name }}
                                    </x-slot>
                                </x-table.td>

                                <x-table.td kind="action">
                                    <x-table.actions :model="$item" />
                                </x-table.td>
                            </x-table.tr>
                        @endforeach
                    </x-table.tbody>
                </x-table>

                <x-pagination :items="$postal_labels" />
            </x-index.container>
        @else
            <x-empty-page
                group="sales"
                page="postal-labels"
                title="{{ trans('postal_labels.empty.title') }}"
                description="{{ trans('postal_labels.empty.description') }}"
                create-button-title="{{ trans_choice('postal_labels.postal_labels', 1) }}"
                image-empty-page="public/img/empty_pages/default.png"
                permission-create="create-sales-postal-labels"
                hide-button-import
            />
        @endif
    </x-slot>

    <x-script folder="sales" file="postal-labels" />
</x-layouts.admin>
