<x-layouts.admin>
    <x-slot name="title">{{ trans('cheques::general.menu.search') }}</x-slot>

    <x-slot name="content">
        @include('cheques::partials.styles')

        <form method="GET" action="{{ route('cheques.cheques.search') }}" class="chq-card">
            <div class="chq-grid">
                <div class="chq-field">
                    <label>{{ trans('cheques::general.fields.number') }} / {{ trans('cheques::general.fields.sayad_id') }}</label>
                    <input type="text" name="q" class="chq-input" value="{{ request('q') }}" autofocus>
                </div>
                <div class="chq-field" style="align-self:end">
                    <button type="submit" class="chq-btn chq-btn-primary">{{ trans('cheques::general.fields.search') }}</button>
                </div>
            </div>
            <p class="chq-muted" style="margin-top:10px">{{ trans('cheques::general.labels.search_hint') }}</p>
        </form>
    </x-slot>
</x-layouts.admin>
