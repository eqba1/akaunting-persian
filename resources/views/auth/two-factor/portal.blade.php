<x-layouts.portal>
    <x-slot name="title">{{ trans('two_factor.title') }}</x-slot>

    <x-slot name="content">
        @include('auth.two-factor._panel')
    </x-slot>
</x-layouts.portal>
