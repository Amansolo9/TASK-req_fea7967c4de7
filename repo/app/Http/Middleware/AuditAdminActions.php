<?php

namespace App\Http\Middleware;

use App\Services\AuditLogger;
use Closure;
use Illuminate\Http\Request;

class AuditAdminActions
{
    public function __construct(protected AuditLogger $audit) {}

    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        // Every admin/governed route hit is audited (read + write). For very
        // chatty list endpoints the entry still exists with a small status payload.
        $this->audit->record(
            actor: $request->user(),
            action: strtoupper($request->method()).' '.$request->path(),
            resourceType: $request->route()?->getName() ?? 'admin.endpoint',
            resourceId: $request->route('id') ?? '-',
            requestId: (string) $request->attributes->get('request_id'),
            before: null,
            after: ['status' => $response->getStatusCode(), 'method' => $request->method()],
        );

        return $response;
    }
}
