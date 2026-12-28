<x-layouts.admin>
    <x-slot name="title">
        {{ trans('general.title.new', ['type' => trans_choice('postal_labels.postal_labels', 1)]) }}
    </x-slot>

    <x-slot name="favorite"
        title="{{ trans('general.title.new', ['type' => trans_choice('postal_labels.postal_labels', 1)]) }}"
        icon="local_shipping"
        route="postal-labels.create"
    ></x-slot>

    <x-slot name="content">
        <x-form.container>
            <x-form id="postal-label" route="postal-labels.store">
                <x-form.section>
                    <x-slot name="head">
                        <x-form.section.head title="{{ trans('postal_labels.receivers') }}" description="{{ trans('postal_labels.form_description.general') }}" />
                    </x-slot>

                    <x-slot name="body">
                        <x-form.group.select
                            multiple
                            name="contact_ids"
                            label="{{ trans_choice('general.customers', 2) }}"
                            :options="$customers"
                            :selected="$selected"
                            searchable
                            not-required
                            form-group-class="sm:col-span-6"
                        />
                    </x-slot>
                </x-form.section>

                <x-form.section>
                    <x-slot name="head">
                        <x-form.section.head title="{{ trans('postal_labels.manual_receiver') }}" description="{{ trans('postal_labels.form_description.manual') }}" />
                    </x-slot>

                    <x-slot name="body">
                        {{-- Collapsed until the user asks for it; closing it clears what was typed. --}}
                        <div class="sm:col-span-6" v-if="! manual_receiver">
                            <button type="button" @click="onToggleManualReceiver" id="postal-label-add-manual-receiver"
                                class="w-full flex items-center justify-center gap-2 px-3 py-3 rounded-lg border border-dashed border-light-gray text-purple text-sm hover:bg-lilac-100">
                                <span class="material-icons text-lg">add</span>
                                {{ trans('postal_labels.add_manual_receiver') }}
                            </button>
                        </div>

                        <div class="sm:col-span-6 grid sm:grid-cols-6 gap-x-8 gap-y-6" v-show="manual_receiver" style="display: none;">
                            @include('sales.postal_labels.partials.receiver-fields', ['label' => null, 'required' => false])

                            <div class="sm:col-span-6 flex justify-end">
                                <button type="button" @click="onToggleManualReceiver" id="postal-label-remove-manual-receiver"
                                    class="flex items-center gap-1 text-sm text-red hover:underline">
                                    <span class="material-icons text-base">close</span>
                                    {{ trans('postal_labels.remove_manual_receiver') }}
                                </button>
                            </div>
                        </div>
                    </x-slot>
                </x-form.section>

                <x-form.section>
                    <x-slot name="head">
                        <x-form.section.head title="{{ trans('postal_labels.template') }}" description="{{ trans('postal_labels.form_description.template') }}" />
                    </x-slot>

                    <x-slot name="body">
                        @include('sales.postal_labels.partials.template-picker', ['selected' => $template])

                        <x-form.group.text name="reference" label="{{ trans('postal_labels.reference') }}" not-required />

                        <x-form.group.textarea name="notes" label="{{ trans_choice('general.notes', 2) }}" not-required />
                    </x-slot>
                </x-form.section>

                <x-form.section>
                    <x-slot name="foot">
                        <x-form.buttons cancel-route="postal-labels.index" />
                    </x-slot>
                </x-form.section>
            </x-form>
        </x-form.container>
    </x-slot>

    <x-script folder="sales" file="postal-labels" />
</x-layouts.admin>
