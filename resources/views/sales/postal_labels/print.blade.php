@php
    $rtl = language()->direction() === 'rtl';
    $start = $rtl ? 'right' : 'left';
    $end = $rtl ? 'left' : 'right';
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>{{ trans_choice('postal_labels.postal_labels', 2) }} - {{ setting('company.name') }}</title>

    <style type="text/css">
        @if (! $pdf)
        @font-face {
            font-family: 'Vazirmatn';
            font-weight: normal;
            src: url('{{ asset('public/vendor/vazirmatn/fonts/Vazirmatn-Regular.woff2') }}') format('woff2');
        }

        @font-face {
            font-family: 'Vazirmatn';
            font-weight: bold;
            src: url('{{ asset('public/vendor/vazirmatn/fonts/Vazirmatn-Bold.woff2') }}') format('woff2');
        }

        @page { size: {{ $paper }} portrait; margin: 10mm; }

        html { background: #e5e7eb; }

        body { margin: 0; padding: 10mm 0; }

        .sheet { background: #ffffff; margin: 0 auto 10mm auto; padding: 10mm; box-sizing: border-box; width: {{ $paper === 'A5' ? '148mm' : '210mm' }}; min-height: {{ $paper === 'A5' ? '210mm' : '297mm' }}; box-shadow: 0 1px 4px rgba(0, 0, 0, .15); }

        @media print {
            html, body { background: none; padding: 0; }
            .sheet { margin: 0; padding: 0; width: auto; min-height: 0; box-shadow: none; }
        }
        @endif

        body, table, td, div, span, p { font-family: 'Vazirmatn', sans-serif; }

        body { color: #111111; font-size: 12px; line-height: 1.7; }

        table { border-collapse: collapse; }

        td { vertical-align: top; text-align: {{ $start }}; }

        img { vertical-align: middle; }

        .sheet-break { page-break-after: always; }

        .b { font-weight: bold; }

        .center { text-align: center; }

        .muted { color: #555555; }

        .line { margin: 0; padding: 0; }

        @include('sales.postal_labels.templates.' . $template . '-css')
    </style>
</head>

<body>
    @foreach ($pages as $page)
        <div class="sheet template-{{ $template }} {{ $loop->last ? '' : 'sheet-break' }}">
            @include('sales.postal_labels.templates.' . $template, ['labels' => $page])
        </div>
    @endforeach

    @if (! $pdf)
        <script type="text/javascript">
            window.addEventListener('load', function () {
                if (document.fonts && document.fonts.ready) {
                    document.fonts.ready.then(function () { window.print(); });
                } else {
                    window.print();
                }
            });
        </script>
    @endif
</body>
</html>
