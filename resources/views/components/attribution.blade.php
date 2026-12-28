{{-- Akaunting's license does not allow a distributed copy without its name and branding. Keep this on every page. --}}
<div {{ $attributes->merge(['class' => 'text-sm font-light', 'data-testid' => 'attribution']) }}>
    {{ trans('footer.powered') }}:
    <a href="{{ trans('footer.link') }}" target="_blank" rel="noopener">{{ trans('footer.software') }}</a>
</div>
