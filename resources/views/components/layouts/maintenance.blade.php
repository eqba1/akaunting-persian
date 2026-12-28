<!DOCTYPE html>
<html dir="{{ language()->direction() }}" lang="{{ app()->getLocale() }}" @class(['ashkra-ui' => \App\Utilities\Ashkra::active(), 'as-page-maintenance'])>
    <x-layouts.maintenance.head></x-layouts.maintenance.head>

    <x-layouts.maintenance.body></x-layouts.maintenance.body>
</html>
