<?php

use App\Http\Middleware\AuditAdminActions;
use App\Http\Middleware\EnforceDataScope;
use App\Http\Middleware\EnforcePermission;
use App\Http\Middleware\RequestIdMiddleware;
use App\Http\Middleware\ServiceAccountThrottle;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->api(prepend: [
            RequestIdMiddleware::class,
        ]);

        $middleware->alias([
            'permission' => EnforcePermission::class,
            'scope.data' => EnforceDataScope::class,
            'audit.admin' => AuditAdminActions::class,
            'svc.throttle' => ServiceAccountThrottle::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(function (\Throwable $e, $request) {
            if ($request->is('api/*')) {
                $status = method_exists($e, 'getStatusCode') ? $e->getStatusCode() : 500;
                $code = str_replace('\\', '_', strtoupper(class_basename($e)));
                $details = (object) [];
                if ($e instanceof \Illuminate\Validation\ValidationException) {
                    $status = 422;
                    $details = $e->errors();
                }
                if ($e instanceof \App\Exceptions\DomainValidationException) {
                    $status = 422;
                    $code = $e->errorCode;
                    $details = $e->details;
                }
                if ($e instanceof \Illuminate\Auth\AuthenticationException) {
                    $status = 401;
                }
                if ($e instanceof \Illuminate\Auth\Access\AuthorizationException) {
                    $status = 403;
                }
                if ($e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException) {
                    $status = 404;
                    $code = 'NOT_FOUND';
                }
                if ($e instanceof \DomainException) {
                    $status = 422;
                    $details = ['rule' => $e->getMessage()];
                }
                return response()->json([
                    'data' => null,
                    'meta' => ['request_id' => $request->attributes->get('request_id')],
                    'error' => [
                        'code' => $code,
                        'message' => $e->getMessage() ?: 'error',
                        'details' => $details ?: (object) [],
                    ],
                ], $status >= 400 && $status < 600 ? $status : 500);
            }
        });
    })->create();
