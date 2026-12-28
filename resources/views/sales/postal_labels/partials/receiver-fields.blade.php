{{-- Receiver inputs. $label: the label being edited or null, $required: whether the name is required. --}}
@if ($required)
    <x-form.group.text name="receiver_name" label="{{ trans('postal_labels.name') }}" :value="$label?->receiver_name" />
@else
    <x-form.group.text name="receiver_name" label="{{ trans('postal_labels.name') }}" :value="$label?->receiver_name" not-required />
@endif

<x-form.group.text name="receiver_phone" label="{{ trans('postal_labels.phone') }}" :value="$label?->receiver_phone" not-required />

<x-form.group.text name="receiver_state" label="{{ trans('general.state') }}" :value="$label?->receiver_state" not-required />

<x-form.group.text name="receiver_city" label="{{ trans_choice('general.cities', 1) }}" :value="$label?->receiver_city" not-required />

<x-form.group.text name="receiver_zip_code" label="{{ trans('postal_labels.zip_code') }}" :value="$label?->receiver_zip_code" not-required />

<x-form.group.textarea name="receiver_address" label="{{ trans('postal_labels.address') }}" :value="$label?->receiver_address" not-required />
