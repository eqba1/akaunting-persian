<p data-testid="report-display-scale" class="text-sm my-3">{{ trans('display_scale.notice', ['scale' => \App\Utilities\DisplayScale::label()]) }}</p>
@include($class->views['detail.content.header'])

@foreach($class->tables as $table_key => $table_name)
    @include($class->views['detail.table'])

@endforeach

@include($class->views['detail.content.footer'])
