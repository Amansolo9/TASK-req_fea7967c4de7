<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;

class EnforcePermission
{
    public function handle(Request $request, Closure $next, string ...$permissions)
    {
        $principal = $request->user();
        if (!$principal) {
            throw new \Illuminate\Auth\AuthenticationException('not authenticated');
        }

        if (!method_exists($principal, 'hasPermission')) {
            throw new AuthorizationException('principal lacks permission resolver');
        }

        foreach ($permissions as $perm) {
            if (!$principal->hasPermission($perm)) {
                throw new AuthorizationException("missing permission: $perm");
            }
        }
        return $next($request);
    }
}
