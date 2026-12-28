<x-layouts.print>
    <x-slot name="title">
        {{ trans_choice('general.bills', 1) . ': ' . $bill->document_number }}
    </x-slot>

    <x-slot name="content">
        @php
            $billTemplate = in_array($bill->template, ['classic', 'modern', 'shop'], true)
                ? $bill->template
                : 'default';
        @endphp

        @switch($billTemplate)
            @case('classic')
                <x-documents.template.classic type="bill" :document="$bill" hide-discount hide-footer />
                @break
            @case('modern')
                <x-documents.template.modern type="bill" :document="$bill" hide-discount hide-footer />
                @break
            @case('shop')
                <x-documents.template.shop type="bill" :document="$bill" hide-discount hide-footer />
                @break
            @default
                <x-documents.template.ddefault type="bill" :document="$bill" hide-discount hide-footer />
        @endswitch
    </x-slot>
</x-layouts.print>
