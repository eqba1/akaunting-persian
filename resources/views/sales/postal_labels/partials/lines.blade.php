{{--
    The lines of one party on a label.
    $label, $side ('sender' | 'receiver'), $order (fields in print order), $bold (fields printed bold),
    optional $class for each line.
--}}
@php
    $class = $class ?? 'line';
    $bold = $bold ?? [];
    $values = [
        'name' => $label->{$side . '_name'},
        'address' => $side === 'sender' ? $label->sender_full_address : $label->receiver_full_address,
        'zip_code' => $label->{$side . '_zip_code'},
        'phone' => $label->{$side . '_phone'},
    ];
@endphp
@foreach ($order as $field)
    @if ($values[$field] !== null && $values[$field] !== '')
        <div class="{{ $class }} {{ in_array($field, $bold) ? 'b' : '' }}">
            {{ trans('postal_labels.' . $field) }}: {{ $values[$field] }}
        </div>
    @endif
@endforeach
