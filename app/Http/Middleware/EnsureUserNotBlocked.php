<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserNotBlocked
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::check() && Auth::user()->is_login_blocked) {
            $message = Auth::user()->login_blocked_reason
                ? 'Akun Anda diblokir: ' . Auth::user()->login_blocked_reason . '. Hubungi admin untuk reset.'
                : 'Akun Anda diblokir. Hubungi admin untuk reset.';

            // ✅ FIX P2: endpoint anti-cheat / tracking memakai JSON. Jangan
            // logout + invalidate session di sini karena respons redirect HTML
            // membuat request JSON berikutnya kehilangan CSRF/session (419).
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $message,
                    'blocked' => true,
                ], 403);
            }

            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('error', $message);
        }

        return $next($request);
    }
}

