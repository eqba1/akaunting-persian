@once
@push('stylesheet')
<style>
    .cashflow-chart { width:100%; min-width:0; }
    .cashflow-summary { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:12px; margin-top:12px; }
    .cashflow-card { display:flex; align-items:center; justify-content:space-between; gap:12px; min-width:0; padding:16px 18px; border:1px solid #e0e4ec; border-radius:12px; background:#fff; }
    .cashflow-card-label { display:flex; align-items:center; gap:8px; font-size:13px; white-space:nowrap; }
    .cashflow-card-dot { width:8px; height:8px; border-radius:50%; flex-shrink:0; background:var(--cashflow-accent); }
    .cashflow-card-amount { font-size:18px; font-weight:600; line-height:1.6; text-align:end; overflow-wrap:anywhere; font-variant-numeric:tabular-nums; }
    .cashflow-card--incoming { --cashflow-accent:#6a994e; background:#f7faf5; border-color:#dce8d5; }
    .cashflow-card--outgoing { --cashflow-accent:#d44e6c; background:#fff7f8; border-color:#f1dce2; }
    .cashflow-card--profit { --cashflow-accent:#67639b; background:#f7f6fc; border-color:#e1deef; }
    @media (max-width:767px) {
        .cashflow-summary { grid-template-columns:1fr; gap:8px; }
        .cashflow-card { padding:10px 14px; }
        .cashflow-card-amount { font-size:16px; }
    }
</style>
@endpush
@endonce
<div id="widget-{{ $class->model->id }}" class="as-flow w-full my-8 px-6">
    @include($class->views['header'], ['header_class' => ''])

    <div class="as-flow-body mt-3">
        <p class="text-xs text-gray-600 mb-3" data-testid="cashflow-scale">{{ trans('display_scale.notice', ['scale' => \App\Utilities\DisplayScale::label()]) }} — {{ \App\Utilities\DisplayScale::inToman(currency()) ? 'تومان' : currency()->getSymbol() }}</p>
        <div class="cashflow-chart apex-chart-cash-flow" data-cashflow="{{ $chart->getId() }}">
            {!! $chart->container() !!}
        </div>

        <dl class="cashflow-summary" data-testid="cashflow-summary">
            @foreach (['incoming' => trans('general.incoming'), 'outgoing' => trans('general.outgoing'), 'profit' => trans_choice('general.profits', 1)] as $key => $label)
                <div class="cashflow-card cashflow-card--{{ $key }}" data-testid="cashflow-{{ $key }}" @if (\App\Utilities\Ashkra::active()) data-series="{{ $loop->index }}" role="button" tabindex="0" aria-pressed="{{ $loop->first ? 'true' : 'false' }}" @endif>
                    <dt class="cashflow-card-label">
                        <span class="cashflow-card-dot" aria-hidden="true"></span>
                        {{ $label }}
                    </dt>
                    <dd class="cashflow-card-amount" title="{{ $totals[$key . '_exact'] }}">
                        <x-tooltip id="tooltip-cashflow-{{ $key }}" placement="top" message="{{ $totals[$key . '_exact'] }}">
                            {{ $totals[$key . '_for_humans'] }}
                        </x-tooltip>
                    </dd>
                </div>
            @endforeach
        </dl>
    </div>
</div>

@push('body_scripts')
    {!! $chart->script() !!}
    @if (\App\Utilities\Ashkra::active())
        <script>
        (() => {
            // The three totals choose which series the bars show.
            const chart = window['chart_{{ $chart->getId() }}'] || chart_{{ $chart->getId() }};
            const all = @json($series);
            const colors = @json($class->getColors());
            const pick = (card) => {
                const index = Number(card.dataset.series);
                card.parentElement.querySelectorAll('[data-series]').forEach((el) => el.setAttribute('aria-pressed', String(el === card)));
                chart.updateOptions({ series: [all[index]], colors: [colors[index]] });
            };
            const at = (event) => event.target.closest('#widget-{{ $class->model->id }} [data-series]');
            document.addEventListener('click', (event) => { const card = at(event); if (card) pick(card); });
            document.addEventListener('keydown', (event) => {
                const card = at(event);
                if (card && (event.key === 'Enter' || event.key === ' ')) { event.preventDefault(); pick(card); }
            });
        })();
        </script>
    @endif
@endpush
