<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class RateLimitMiddleware
{
    public function handle(Request $request, Closure $next, $maxAttempts = 60, $decayMinutes = 1)
    {
        try {
            $redis = app('redis')->connection();
            $redis->ping();
        } catch (\Throwable $e) {
            // Redis not available, skip rate limiting
            return $next($request);
        }

        try {
            $routeName = $request->route()?->getName() ?? $request->path();
            $key = 'rate_limit:' . $request->ip() . ':' . $routeName;

            if ($redis->exists($key)) {
                $attempts = $redis->get($key);
                if ($attempts >= $maxAttempts) {
                    return response()->json([
                        'message' => 'Too many attempts. Please try again later.',
                        'retry_after' => $redis->ttl($key)
                    ], 429);
                }
            }

            $redis->incr($key);
            $redis->expire($key, $decayMinutes * 60);
        } catch (\Throwable $e) {
            // Redis failed mid-check, let request through
        }

        return $next($request);
    }
}
