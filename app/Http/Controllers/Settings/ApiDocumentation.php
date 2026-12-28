<?php

namespace App\Http\Controllers\Settings;

use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Route;

class ApiDocumentation extends Controller
{
    public function show()
    {
        $endpoints = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with((string) $route->getName(), 'api.'))
            ->map(fn ($route) => [
                'methods' => implode(' / ', array_diff($route->methods(), ['HEAD'])),
                'path' => '/' . $route->uri(),
            ])->unique(fn ($row) => $row['methods'] . $row['path'])->values();

        return view('settings.api_keys.documentation', [
            'endpoints' => $endpoints,
            'pingUrl' => route('api.ping'),
            'documentsUrl' => route('api.documents.index'),
        ]);
    }
}
