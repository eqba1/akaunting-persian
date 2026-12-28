<x-layouts.admin>
    <x-slot name="title">{{ trans('postal_labels.settings.name') }}</x-slot>

    <x-slot name="content">
        <x-form.container>
            <x-form id="setting" method="PATCH" route="settings.postal-label.update">
                <x-form.section>
                    <x-slot name="head">
                        <x-form.section.head title="{{ trans('general.general') }}" description="{{ trans('postal_labels.settings.form_description.general') }}" />
                    </x-slot>

                    <x-slot name="body">
                        <x-form.group.toggle name="enabled" label="{{ trans('postal_labels.settings.enabled') }}" :value="$enabled" not-required form-group-class="sm:col-span-6" />
                    </x-slot>
                </x-form.section>

                <x-form.section>
                    <x-slot name="head">
                        <x-form.section.head title="{{ trans('postal_labels.default_template') }}" description="{{ trans('postal_labels.settings.form_description.template') }}" />
                    </x-slot>

                    <x-slot name="body">
                        @include('sales.postal_labels.partials.template-picker', ['selected' => $template])
                    </x-slot>
                </x-form.section>

                <x-form.section>
                    <x-slot name="head">
                        <x-form.section.head title="{{ trans('postal_labels.sender') }}" description="{{ trans('postal_labels.settings.form_description.sender') }}" />
                    </x-slot>

                    <x-slot name="body">
                        <x-form.group.text name="sender_name" label="{{ trans('postal_labels.name') }}" value="{{ setting('postal_label.sender_name') }}" placeholder="{{ setting('company.name') }}" not-required />

                        <x-form.group.text name="sender_phone" label="{{ trans('postal_labels.phone') }}" value="{{ setting('postal_label.sender_phone') }}" placeholder="{{ setting('company.phone') }}" not-required />

                        <x-form.group.text name="sender_state" label="{{ trans('general.state') }}" value="{{ setting('postal_label.sender_state') }}" placeholder="{{ setting('company.state') }}" not-required />

                        <x-form.group.text name="sender_city" label="{{ trans_choice('general.cities', 1) }}" value="{{ setting('postal_label.sender_city') }}" placeholder="{{ setting('company.city') }}" not-required />

                        <x-form.group.text name="sender_zip_code" label="{{ trans('postal_labels.zip_code') }}" value="{{ setting('postal_label.sender_zip_code') }}" placeholder="{{ setting('company.zip_code') }}" not-required />

                        <x-form.group.textarea name="sender_address" label="{{ trans('postal_labels.address') }}" :value="setting('postal_label.sender_address')" placeholder="{{ setting('company.address') }}" not-required />
                    </x-slot>
                </x-form.section>

                <x-form.section>
                    <x-slot name="head">
                        <x-form.section.head title="{{ trans('postal_labels.settings.content') }}" description="{{ trans('postal_labels.settings.form_description.content') }}" />
                    </x-slot>

                    <x-slot name="body">
                        <x-form.group.text name="shop_name" label="{{ trans('postal_labels.settings.shop_name') }}" value="{{ setting('postal_label.shop_name') }}" placeholder="{{ setting('company.name') }}" not-required />

                        <x-form.group.text name="shipping_method" label="{{ trans('postal_labels.settings.shipping_method') }}" value="{{ setting('postal_label.shipping_method') }}" placeholder="{{ trans('postal_labels.defaults.shipping_method') }}" not-required />

                        <x-form.group.text name="fragile_text" label="{{ trans('postal_labels.settings.fragile_text') }}" value="{{ setting('postal_label.fragile_text') }}" placeholder="{{ trans('postal_labels.defaults.fragile_text') }}" not-required />

                        <x-form.group.text name="website" label="{{ trans('postal_labels.settings.website') }}" value="{{ setting('postal_label.website') }}" not-required />

                        <x-form.group.text name="instagram" label="{{ trans('postal_labels.settings.instagram') }}" value="{{ setting('postal_label.instagram') }}" not-required />

                        <x-form.group.text name="whatsapp" label="{{ trans('postal_labels.settings.whatsapp') }}" value="{{ setting('postal_label.whatsapp') }}" not-required />

                        <x-form.group.textarea name="footer" label="{{ trans('postal_labels.settings.footer') }}" :value="setting('postal_label.footer')" placeholder="{{ trans('postal_labels.defaults.footer') }}" form-group-class="sm:col-span-6" not-required />

                        <div class="sm:col-span-6 flex gap-10">
                            <x-form.group.toggle name="show_fragile" label="{{ trans('postal_labels.settings.show_fragile') }}" :value="setting('postal_label.show_fragile')" not-required />

                            <x-form.group.toggle name="show_logo" label="{{ trans('postal_labels.settings.show_logo') }}" :value="setting('postal_label.show_logo')" not-required />
                        </div>
                    </x-slot>
                </x-form.section>

                @can('update-settings-postal-label')
                    <x-form.section>
                        <x-slot name="foot">
                            <x-form.buttons :cancel="url()->previous()" />
                        </x-slot>
                    </x-form.section>
                @endcan

                <x-form.input.hidden name="_prefix" value="postal_label" />
            </x-form>
        </x-form.container>
    </x-slot>

    <x-script folder="settings" file="settings" />
</x-layouts.admin>
