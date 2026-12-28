{{-- Persian interface: ashkra.css has the shell, dashboard and phone view, ashkra-components.css everything else. --}}
@foreach (['ashkra', 'ashkra-components'] as $file)
    <link rel="stylesheet" href="{{ asset('public/css/' . $file . '.css?v=' . version('short') . '-' . filemtime(public_path('css/' . $file . '.css'))) }}" type="text/css">
@endforeach
