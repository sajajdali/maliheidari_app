<?php

use App\Http\Middleware\EnsureActiveSubscription;
use App\Http\Middleware\EnsureStaffPermission;
use App\Http\Middleware\UpdateLastSeen;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            Route::middleware('api')
                ->prefix('client/v1')
                ->group(base_path('routes/api_client.php'));

            Route::middleware('api')
                ->prefix('panel/v1')
                ->group(base_path('routes/api_panel.php'));
        },
    )
    ->withBroadcasting(
        __DIR__.'/../routes/channels.php',
        ['middleware' => ['api', 'auth:client,staff']],
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'client.active_sub' => EnsureActiveSubscription::class,
            'client.last_seen' => UpdateLastSeen::class,
            'staff.perm' => EnsureStaffPermission::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(function (Request $request) {
            return $request->is('client/*') || $request->is('panel/*') || $request->expectsJson();
        });
    })->create();
