<?php

namespace App\Http\Middleware;

use App\Support\RequestContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class RequestIdMiddleware
{
    public function handle(Request $request, Closure $next)
    {
        $rid = $request->header('X-Request-Id');
        if (!$rid || !preg_match('/^[a-zA-Z0-9\-]{8,64}$/', $rid)) {
            $rid = (string) Str::uuid();
        }
        $request->attributes->set('request_id', $rid);
        RequestContext::setRequestId($rid);

        $response = $next($request);
        $response->headers->set('X-Request-Id', $rid);
        return $response;
    }
}
