<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class ServiceAccountThrottle
{
    public function handle(Request $request, Closure $next)
    {
        $principal = $request->user();
        if ($principal && method_exists($principal, 'isServiceAccount') && $principal->isServiceAccount()) {
            $limit = (int) ($principal->throttle_per_minute ?? config('meridian.service_accounts.default_throttle'));
            $key = 'svc:'.$principal->getKey().':'.now()->format('YmdHi');
            $count = (int) Cache::get($key, 0);
            if ($count >= $limit) {
                return response()->json([
                    'data' => null,
                    'meta' => ['request_id' => $request->attributes->get('request_id')],
                    'error' => [
                        'code' => 'SERVICE_ACCOUNT_THROTTLED',
                        'message' => "service account exceeded {$limit} req/min",
                        'details' => (object) [],
                    ],
                ], 429);
            }
            Cache::put($key, $count + 1, 90);
        }
        return $next($request);
    }
}
