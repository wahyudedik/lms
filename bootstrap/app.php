<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Trust proxy headers ONLY for explicitly configured proxies.
        //
        // NOTE: this closure runs BEFORE the config repository is bound to the
        // container (ApplicationBuilder::withMiddleware() invokes it from an
        // afterResolving(HttpKernel::class) callback), so config() is NOT
        // available here. Calling config() throws
        // "Uncaught ReflectionException: Class 'config' does not exist" and
        // takes the whole site down with HTTP 500. We therefore read the raw
        // env value directly; config/trustedproxy.php mirrors the exact same
        // parsing, so the resulting trustProxies() call is identical.
        //
        // Keep TRUSTED_PROXIES as a real server environment variable in
        // production (not only inside .env): after `php artisan config:cache`
        // the .env file is no longer loaded, so env() would read null.
        //
        // When the list is empty/null we fall back to `at: null`, meaning
        // "trust no proxy" instead of "trust all". Never default to '*': a
        // wildcard would let clients spoof X-Forwarded-For, share/fake IPs and
        // bypass the login rate limiter. Without this, $request->ip() returns
        // the reverse proxy IP, so all 60 lab computers would share a single
        // 10-requests/minute bucket and get HTTP 429 ("Aktivitas Terlalu Cepat").
        $trustedProxies = env('TRUSTED_PROXIES');

        if (is_string($trustedProxies)) {
            // Same normalisation as config/trustedproxy.php:
            // "1.2.3.4, 5.6.7.8" becomes "1.2.3.4,5.6.7.8" so stray spaces
            // around the separators never end up as part of an IP address.
            $trustedProxies = implode(',', array_filter(array_map('trim', explode(',', $trustedProxies))));
        }

        $middleware->trustProxies(
            at: filled($trustedProxies) ? $trustedProxies : null,
            // Headers are a constant bitmask in config/trustedproxy.php (they
            // are not env-driven), so we pass the very same flags here.
            headers: Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_HOST
                | Request::HEADER_X_FORWARDED_PORT
                | Request::HEADER_X_FORWARDED_PROTO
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
