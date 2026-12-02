<?php

namespace App\Http\Middleware;

use App\Models\ExamAttempt;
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
        $user = Auth::user();

        if (! $user || ! $user->is_login_blocked) {
            return $next($request);
        }

        // OPSI C: blokir karena ujian → JANGAN logout. Attempt tetap hidup.
        // Hanya role peserta yang diarahkan ke halaman blocked; guru/admin yang
        // kebetulan punya attempt paused tidak boleh terkurung dari panelnya.
        if (in_array($user->role, ['siswa', 'mahasiswa'], true)) {
            $pausedAttempt = ExamAttempt::query()
                ->where('user_id', $user->id)
                ->where('status', 'paused')
                ->latest('paused_at')
                ->first();

            if ($pausedAttempt) {
                $prefix = method_exists($user, 'getRolePrefix') ? $user->getRolePrefix() : 'siswa';
                $blockedUrl = route("{$prefix}.exams.blocked", $pausedAttempt);

                if ($request->expectsJson()) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Ujian Anda sedang dijeda karena pelanggaran. Hubungi guru/admin.',
                        'blocked' => true,
                        'paused' => true,
                        'attempt_id' => $pausedAttempt->id,
                        'blocked_url' => $blockedUrl,
                    ], 423); // 423 Locked
                }

                // Halaman blocked itu sendiri harus bisa diakses.
                if ($request->routeIs("{$prefix}.exams.blocked", '*.exams.blocked')) {
                    return $next($request);
                }

                return redirect()->to($blockedUrl);
            }
        }

        // Blokir non-ujian: perilaku lama dipertahankan (logout + invalidate).
        $message = $user->login_blocked_reason
            ? 'Akun Anda diblokir: ' . $user->login_blocked_reason . '. Hubungi admin untuk reset.'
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
}
