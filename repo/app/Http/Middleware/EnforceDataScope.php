<?php

namespace App\Http\Middleware;

use App\Services\DataScopeResolver;
use Closure;
use Illuminate\Http\Request;

class EnforceDataScope
{
    public function __construct(protected DataScopeResolver $resolver) {}

    public function handle(Request $request, Closure $next)
    {
        $principal = $request->user();
        if ($principal) {
            $request->attributes->set('data_scope', $this->resolver->resolveFor($principal));
        }
        return $next($request);
    }
}
