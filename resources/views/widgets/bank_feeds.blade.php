{{-- Only the Bank Feeds app's own widget is shown; without the app nothing is rendered (no advert). --}}
@if (! empty($module))
    {!! $module !!}
@endif
