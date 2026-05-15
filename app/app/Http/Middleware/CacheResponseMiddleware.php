<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class CacheResponseMiddleware
{
    public function handle(Request $request, Closure $next, $minutes = 5)
    {
        if ($request->method() !== 'GET') {
            return $next($request);
        }

        $cacheKey = 'response:' . md5($request->fullUrl() . auth()->id());
        
        if (Cache::has($cacheKey)) {
            return Cache::get($cacheKey);
        }

        $response = $next($request);
        
        Cache::put($cacheKey, $response, now()->addMinutes($minutes));

        return $response;
    }
}
