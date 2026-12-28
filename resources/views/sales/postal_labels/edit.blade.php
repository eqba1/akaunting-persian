<x-layouts.admin>
    <x-slot name="title">
        {{ trans('general.title.edit', ['type' => trans_choice('postal_labels.postal_labels', 1)]) }}
    </x-slot>

    <x-slot name="buttons">
        <x-link href="{{ route('postal-labels.print', $postal_label->id) }}" target="_blank" id="postal-label-print">
            {{ trans('general.print') }}
        </x-link>

        <x-link href="{{ route('postal-labels.pdf', $postal_label->id) }}" kind="primary" id="postal-label-pdf">
            {{ trans('general.download_pdf') }}
        </x-link>
    </x-slot>

    <x-slot name="content">
        <x-form.container>
            <x-form id="postal-label" method="PATCH" :route="['postal-labels.update', $postal_label->id]" :model="$postal_label">
                <x-form.section>
                    <x-slot name="head">
                        <x-form.section.head title="{{ trans('postal_labels.receiver') }}" description="{{ trans('postal_labels.form_description.receiver') }}" />
                    </x-slot>

                    <x-slot name="body">
                        @include('sales.postal_labels.partials.receiver-fields', ['label' => $postal_label, 'required' => true])
                    </x-slot>
                </x-form.section>

                <x-form.section>
                    <x-slot name="head">
                        <x-form.section.head title="{{ trans('postal_labels.sender') }}" description="{{ trans('postal_labels.settings.form_description.sender') }}" />
                    </x-slot>

                    <x-slot name="body">
                        <x-form.group.text name="sender_name" label="{{ trans('postal_labels.name') }}" :value="$postal_label->sender_name" not-required />

                        <x-form.group.text name="sender_phone" label="{{ trans('postal_labels.phone') }}" :value="$postal_label->sender_phone" not-required />

                        <x-form.group.text name="sender_state" label="{{ trans('general.state') }}" :value="$postal_label->sender_state" not-required />

                        <x-form.group.text name="sender_city" label="{{ trans_choice('general.cities', 1) }}" :value="$postal_label->sender_city" not-required />

                        <x-form.group.text name="sender_zip_code" label="{{ trans('postal_labels.zip_code') }}" :value="$postal_label->sender_zip_code" not-required />

                        <x-form.group.textarea name="sender_address" label="{{ trans('postal_labels.address') }}" :value="$postal_label->sender_address" not-required />
                    </x-slot>
                </x-form.section>

                <x-form.section>
                    <x-slot name="head">
                        <x-form.section.head title="{{ trans('postal_labels.template') }}" description="{{ trans('postal_labels.form_description.template') }}" />
                    </x-slot>

                    <x-slot name="body">
                        @include('sales.postal_labels.partials.template-picker', ['selected' => $postal_label->template ?: \App\Utilities\PostalLabels::defaultTemplate()])

                        <x-form.group.text name="reference" label="{{ trans('postal_labels.reference') }}" :value="$postal_label->reference" not-required />

                        <x-form.group.textarea name="notes" label="{{ trans_choice('general.notes', 2) }}" :value="$postal_label->notes" not-required />
                    </x-slot>
                </x-form.section>

                @can('update-sales-postal-labels')
                    <x-form.section>
                        <x-slot name="foot">
                            <x-form.buttons cancel-route="postal-labels.index" />
                        </x-slot>
                    </x-form.section>
                @endcan
            </x-form>
        </x-form.container>
    </x-slot>

    <x-script folder="sales" file="postal-labels" />
</x-layouts.admin>
