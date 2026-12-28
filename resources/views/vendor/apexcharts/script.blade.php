<script type="text/javascript"><!--
    var options = {!! $chart->getOptions() !!};

@if (\App\Utilities\Ashkra::active())
    // Built-in series colours in the Ashkra palette; colours chosen by the user are left alone.
    if (Array.isArray(options.colors)) {
        options.colors = options.colors.map(function (color) {
            return { '#8bb475': '#05885b', '#6da252': '#05885b', '#fb7185': '#e38d66' }[String(color).toLowerCase()] || color;
        });
    }
@endif

@if (language()->direction() === 'rtl')
    /*
     | ApexCharts 3.x has no RTL mode -- there is no xaxis.reversed option, and
     | the bundle contains no direction handling at all. The only thing that
     | works is reversing the categories and every series together, so a Persian
     | reader sees the year start on the right. Reversing labels alone would
     | leave each value plotted against the wrong month.
     |
     | Circular charts have no axis to reverse, so they are left alone.
     */
    (function (options) {
        var circular = ['donut', 'pie', 'radialBar', 'polarArea'];
        var type = (options.chart && options.chart.type) || '';

        // A chart may ask to keep time running left to right (the cash flow bars of the Ashkra design).
        if (circular.indexOf(type) !== -1 || options.chart.keepDirection) {
            return;
        }

        if (Array.isArray(options.labels)) {
            options.labels.reverse();
        }

        if (options.xaxis && Array.isArray(options.xaxis.categories)) {
            options.xaxis.categories.reverse();
        }

        if (Array.isArray(options.series)) {
            options.series.forEach(function (series) {
                if (series && Array.isArray(series.data)) {
                    series.data.reverse();
                }
            });
        }

        // The value axis belongs on the right for an RTL reader.
        options.yaxis = options.yaxis || {};

        if (Array.isArray(options.yaxis)) {
            options.yaxis.forEach(function (axis) { axis.opposite = true; axis.labels = axis.labels || {}; axis.labels.offsetX = 30; axis.labels.align = 'left'; });
        } else {
            options.yaxis.opposite = true;
            options.yaxis.labels = options.yaxis.labels || {};
            options.yaxis.labels.offsetX = 30;
            options.yaxis.labels.align = 'left';
        }

        options.grid = options.grid || {};
        options.grid.padding = Object.assign({}, options.grid.padding || {}, { right: 36 });

        options.legend = options.legend || {};
        options.legend.horizontalAlign = 'right';
    })(options);
@endif

    var chart_{{ $chart->getId() }} = new ApexCharts(document.querySelector("#{!! $chart->getId() !!}"), options);

    chart_{{ $chart->getId() }}.render();
//--></script>
