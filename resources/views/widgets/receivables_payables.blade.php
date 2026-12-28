<div id="widget-{{ $class->model->id }}" class="as-due {{ $class->model->settings->width }} my-8">
    @include($class->views['header'], ['header_class' => 'border-b-0'])

    @if (\App\Utilities\Ashkra::active())
        <a class="as-due-total" href="{{ route(class_basename($class) === 'Receivables' ? 'invoices.index' : 'bills.index') }}" title="{{ $grand_total_text }}">
            <strong>{{ \App\Utilities\Ashkra::money(\App\Utilities\DisplayScale::format($totals['grand'])) }}</strong>
            <small>{{ \App\Utilities\Jalali::toPersianDigits((string) $count) }} سند {{ \App\Utilities\Ashkra::icon('chevron-left', 16) }}</small>
        </a>
    @endif

    <div class="as-hide my-3 text-black-400 text-sm">
        {{ $grand_total_text }}: <span class="font-bold">{{ \App\Utilities\DisplayScale::format($totals['grand']) }}</span>
    </div>

    <div class="as-hide my-3" aria-hidden="true">
        <div @class(['h-3', 'rounded-md', 'bg-red-300' => $has_progress, 'bg-gray-300' => ! $has_progress])>
            <div @class(['h-3', 'rounded-md', 'bg-orange-300' => $has_progress, 'bg-gray-300' => ! $has_progress]) style="width: {{ $progress }}%;"></div>
        </div>
    </div>

    <div class="as-due-parts flex">
        <div class="ltr:mr-4 rtl:ml-4">
            <span @class(['flex', 'text-sm', 'text-orange' => $has_progress, 'text-black' => ! $has_progress])>
                {{ trans('general.open') }}
            </span>

            <div class="flex items-center text-black-400 font-medium">
                {{ \App\Utilities\DisplayScale::format($totals['open']) }}
            </div>
        </div>

        <div class="ltr:ml-4 rtl:mr-4">
            <span @class(['flex', 'text-sm', 'text-red' => $has_progress, 'text-black' => ! $has_progress])>
                {{ trans('general.overdue') }}
            </span>

            <button id="dashboard-widget-{{ strtolower(class_basename($class)) }}-overdue" type="button" class="flex items-center text-black-400 font-medium group" data-dropdown-toggle="widgets-list-{{ $class->model->id }}">
                <x-button.hover color="to-black-400" group-hover>
                    {{ \App\Utilities\DisplayScale::format($totals['overdue']) }}
                </x-button.hover>

                <div class="relative flex">
                    <span class="material-icons-round cursor-pointer">arrow_drop_down</span>

                    <div id="widgets-list-{{ $class->model->id }}" class="absolute ltr:right-0 rtl:left-0 mt-3 py-2 bg-white rounded-md border border-gray-200 shadow-xl z-20 hidden" style="min-width: 10rem;">
                        @foreach ($periods as $name => $amount)
                            <div id="dashboard-widget-{{ strtolower(class_basename($class)) }}-{{ str_replace('_', '-', $name) }}" class="w-full flex items-center text-purple px-2 h-9 leading-9 whitespace-nowrap cursor-auto">
                                <div class="w-full h-full flex items-center justify-between rounded-md px-2 text-sm hover:bg-lilac-100">
                                    <div class="font-normal text-sm">
                                        {{ trans('widgets.periods.' . $name) }}
                                    </div>

                                    <div class="ltr:pl-10 rtl:pr-10 text-sm">
                                        {{ \App\Utilities\DisplayScale::format($amount) }}
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </button>
        </div>
    </div>
</div>
