<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsurePasswordIsChanged
{
    /**
     * Paksa user yang wajib mengganti password untuk menuju halaman
     * wajib-ganti-password sebelum bisa mengakses halaman lain.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::check()) {
            return $next($request);
        }

        /** @var \App\Models\User $user */
        $user = Auth::user();

        if (! $user->must_change_password) {
            return $next($request);
        }

        // Route yang tetap boleh diakses saat user wajib mengganti password.
        if ($request->routeIs(
            'password.force',
            'password.force.update',
            'logout',
            'password.update',
            'password.request',
            'password.email',
            'password.reset',
            'password.store',
            'password.confirm',
            'password.confirmation',
            'verification.*',
            'login',
            'register',
        )) {
            return $next($request);
        }

        // Endpoint JSON (anti-cheat / tracking) tidak boleh menerima redirect HTML
        // agar tidak kehilangan sesi/CSRF. Kembalikan 423 Locked dengan penanda.
        if ($request->expectsJson()) {
            return response()->json([
                'success' => false,
                'message' => 'Anda wajib mengganti password terlebih dahulu.',
                'must_change_password' => true,
            ], 423);
        }

        return redirect()->route('password.force');
    }
}
