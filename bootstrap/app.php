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
        // IMPORTANT: this closure runs BEFORE the config repository is bound to
        // the container (ApplicationBuilder::withMiddleware() invokes it from
        // an afterResolving(HttpKernel::class) callback), so config() is NOT
        // available here — calling it throws
        // "Uncaught ReflectionException: Class 'config' does not exist" and
        // takes the whole site down with HTTP 500.
        //
        // We therefore do NOT read env('TRUSTED_PROXIES') here anymore:
        // env() returns null once `php artisan config:cache` is used (the .env
        // file is no longer loaded), which silently disabled the trust list,
        // made $request->ip() the reverse-proxy IP, collapsed all lab
        // computers into one rate-limit bucket and produced 429/419 on login.
        //
        // config/trustedproxy.php is the single source of truth. When the
        // config repository happens to be available we use it right away;
        // otherwise we pass `at: null` and let Laravel's TrustProxies
        // middleware fall back to config('trustedproxy.proxies') on every
        // request (cache-safe).
        //
        // Never default to '*': a wildcard would let clients spoof
        // X-Forwarded-For and bypass the login rate limiter.
        $trustedProxies = null;

        try {
            if (app()->bound('config')) {
                $trustedProxies = config('trustedproxy.proxies');
            }
        } catch (\Throwable $e) {
            // Config not bound yet (normal for this early callback).
            $trustedProxies = null;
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
            'password.changed' => \App\Http\Middleware\EnsurePasswordIsChanged::class,
        ]);

        // Paksa ganti password setelah login pertama. Ditempelkan ke grup `web`
        // (bukan global) agar route stateless/aset tidak terkena.
        $middleware->appendToGroup('web', \App\Http\Middleware\EnsurePasswordIsChanged::class);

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
