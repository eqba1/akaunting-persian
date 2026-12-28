<div id="widget-{{ $class->model->id }}" class="{{ $class->model->settings->width }} my-8">
    @include($class->views['header'], ['header_class' => ''])

    <ul class="text-sm space-y-3 my-3">
        @forelse ($cheques as $cheque)
            <li class="flex justify-between">
                <a href="{{ route('cheques.cheques.show', $cheque->id) }}">
                    {{ trans('cheques::general.directions.' . $cheque->direction) }} {{ $cheque->number }} — {{ $cheque->contact->name }}
                </a>
                <span class="font-medium" @if ($cheque->is_overdue) style="color:#b91c1c" @endif>
                    {{ company_date($cheque->due_at) }} · {{ money($cheque->amount, $cheque->currency_code)->format() }}
                </span>
            </li>
        @empty
            <li>{{ trans('cheques::general.labels.no_records') }}</li>
        @endforelse
    </ul>
</div>
