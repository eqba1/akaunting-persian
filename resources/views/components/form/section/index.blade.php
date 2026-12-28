<div {{ ((! $attributes->has('override')) || ($attributes->has('override') && ! in_array('class', explode(',', $attributes->get('override'))))) ? $attributes->merge(['class' => 'as-section mb-14']) : $attributes }}>
    @if (!empty($head) && $head->isNotEmpty())
        {!! $head !!}
    @endif

    @if (! empty($body) && $body->isNotEmpty())
        <div
            @class([
                'as-section-body grid my-3.5',
                $spacingVertical,
                $spacingHorizontal,
                $columnNumber,
            ])
        >
            {!! $body !!}
        </div>
    @endif

    @if (! empty($foot) && $foot->isNotEmpty())
        {!! $foot !!}
    @endif
</div>
