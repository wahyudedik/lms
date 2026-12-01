<?php

namespace App\Support;

use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Shared knowledge about the "login" rate limiter.
 *
 * The limiter is registered in AppServiceProvider and applied to POST /login
 * through `throttle:login` (see routes/auth.php). Because ThrottleRequests
 * hashes the limiter name together with the key before storing it in the
 * cache (md5($limiterName.$limitKey), see
 * Illuminate\Routing\Middleware\ThrottleRequests::handleRequestUsingNamedLimiter),
 * we cannot clear the bucket with the raw key. This helper keeps the raw key
 * and the cache key(s) in one place so a successful login can really reset
 * the counter instead of silently clearing an unused bucket.
 */
final class LoginThrottle
{
    /**
     * Name of the named rate limiter registered for the login route.
     */
    public const LIMITER = 'login';

    /**
     * Key of the per email + IP bucket (must match the `->by()` given in the
     * limiter definition).
     */
    public static function emailKey(string $email, ?string $ip): string
    {
        return Str::lower(trim($email)) . '|' . (string) $ip;
    }

    /**
     * Cache keys under which ThrottleRequests stores the given limiter key.
     *
     * @return array<int, string>
     */
    public static function cacheKeys(string $limiterKey): array
    {
        return [
            // ThrottleRequests::$shouldHashKeys defaults to true.
            md5(self::LIMITER . $limiterKey),
            // Defensive: also clear the un-hashed variant used when hashing
            // has been disabled with ThrottleRequests::shouldHashKeys(false).
            self::LIMITER . ':' . $limiterKey,
        ];
    }

    /**
     * Reset the per email + IP bucket (called after a successful login).
     */
    public static function clearEmailBucket(string $email, ?string $ip): void
    {
        foreach (self::cacheKeys(self::emailKey($email, $ip)) as $key) {
            RateLimiter::clear($key);
        }
    }
}
