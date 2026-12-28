<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAppsMarketplaceEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('marketplace.enabled', false)) {
            return response('', Response::HTTP_NOT_FOUND);
        }

        return $next($request);
    }
}
