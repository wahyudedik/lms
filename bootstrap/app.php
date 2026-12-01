<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Trust proxy headers ONLY for explicitly configured proxies.
        //
        // The list comes from config/trustedproxy.php (fed by TRUSTED_PROXIES)
        // instead of env() directly: `php artisan config:cache` (run by
        // deploy.sh) leaves env() returning null at runtime, which would
        // silently drop the proxy configuration in production.
        //
        // When the list is empty/null we fall back to `at: null`, meaning
        // "trust no proxy" instead of "trust all". Never default to '*': a
        // wildcard would let clients spoof X-Forwarded-For, share/fake IPs and
        // bypass the login rate limiter. Without this, $request->ip() returns
        // the reverse proxy IP, so all 60 lab computers would share a single
        // 10-requests/minute bucket and get HTTP 429 ("Aktivitas Terlalu Cepat").
        $middleware->trustProxies(
            at: config('trustedproxy.proxies'),
            headers: config('trustedproxy.headers')
        );

        $middleware->alias([
            'role' => \App\Http\Middleware\CheckRole::class,
            'roles' => \App\Http\Middleware\CheckMultipleRoles::class,
            'log.admin' => \App\Http\Middleware\LogAdminAction::class,
        ]);

        // Track user activity
        $middleware->append(\App\Http\Middleware\TrackUserActivity::class);

        // Load school theme
        $middleware->append(\App\Http\Middleware\LoadSchoolTheme::class);

        // Force logout if login is blocked
        $middleware->append(\App\Http\Middleware\EnsureUserNotBlocked::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
