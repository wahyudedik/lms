<?php

/*
|--------------------------------------------------------------------------
| Trusted Proxies
|--------------------------------------------------------------------------
|
| This configuration is read by the TrustProxies middleware. Keeping the
| value in a config file (instead of calling env() directly in
| bootstrap/app.php) means it still works when the config is cached with
| `php artisan config:cache` in production.
|
| Leave TRUSTED_PROXIES empty when the app is not behind a reverse proxy.
| NEVER set it to "*": trusting every proxy allows clients to spoof
| X-Forwarded-For and bypass the login rate limiter.
|
| Examples:
|   - local Nginx on the same host : 127.0.0.1
|   - Cloudflare                   : <official Cloudflare IP ranges>
|
*/

$proxies = env('TRUSTED_PROXIES');

if (is_string($proxies)) {
    // Normalise "1.2.3.4, 5.6.7.8" into "1.2.3.4,5.6.7.8" so stray spaces
    // around the separators never end up as part of an IP address.
    $proxies = implode(',', array_filter(array_map('trim', explode(',', $proxies))));
}

return [

    // null (or an empty value) means "trust no proxy".
    'proxies' => filled($proxies) ? $proxies : null,

    'headers' => \Illuminate\Http\Request::HEADER_X_FORWARDED_FOR
        | \Illuminate\Http\Request::HEADER_X_FORWARDED_HOST
        | \Illuminate\Http\Request::HEADER_X_FORWARDED_PORT
        | \Illuminate\Http\Request::HEADER_X_FORWARDED_PROTO,

];
