@if (\App\Utilities\Ashkra::active())
@can('update-common-dashboards')
<details class="as-pop" data-testid="display-scale">
    <summary class="as-act as-white">{{ \App\Utilities\Ashkra::icon('sliders-horizontal') }} {{ \App\Utilities\DisplayScale::divisor() === 1 ? 'مقیاس اعداد' : \App\Utilities\DisplayScale::label() . (in_array(default_currency(), ['IRR', 'IRT'], true) ? ' تومان' : '') }}</summary>
    <form method="POST" action="{{ route('dashboards.display-scale') }}">
        @csrf
        <label for="display-scale">{{ trans('display_scale.title') }}</label>
        <select id="display-scale" name="scale">
            @foreach (\App\Utilities\DisplayScale::VALUES as $scale)
                <option value="{{ $scale }}" @selected(\App\Utilities\DisplayScale::divisor() === $scale)>{{ trans('display_scale.units.' . $scale) }}</option>
            @endforeach
        </select>
        <button type="submit" class="as-act as-primary">{{ trans('display_scale.save') }}</button>
    </form>
</details>
@endcan
@else
<div class="flex flex-wrap items-center gap-3 py-3" data-testid="display-scale">
    @can('update-common-dashboards')
        <form method="POST" action="{{ route('dashboards.display-scale') }}" class="flex flex-wrap items-center gap-3">
            @csrf
            <label for="display-scale">{{ trans('display_scale.title') }}</label>
            <select id="display-scale" name="scale" class="border rounded-lg px-3 py-2">
                @foreach (\App\Utilities\DisplayScale::VALUES as $scale)
                    <option value="{{ $scale }}" @selected(\App\Utilities\DisplayScale::divisor() === $scale)>{{ trans('display_scale.units.' . $scale) }}</option>
                @endforeach
            </select>
            <button type="submit" class="border rounded-lg px-3 py-2 text-purple">{{ trans('display_scale.save') }}</button>
        </form>
    @endcan
    <p class="text-sm text-gray-600">{{ trans('display_scale.notice', ['scale' => \App\Utilities\DisplayScale::label()]) }}</p>
</div>
@endif
