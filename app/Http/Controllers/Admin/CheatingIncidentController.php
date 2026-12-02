<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CheatingIncident;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CheatingIncidentController extends Controller
{
    /**
     * Display a listing of cheating incidents.
     */
    public function index(Request $request)
    {
        $query = CheatingIncident::with(['user', 'exam', 'examAttempt'])->latest();

        if ($request->filled('status') && $request->status === 'paused') {
            // OPSI C: filter attempt ujian yang sedang dijeda (pause + block).
            $query->whereHas('examAttempt', function ($attemptQuery) {
                $attemptQuery->where('status', 'paused');
            });
        } elseif ($request->filled('status') && in_array($request->status, [
            CheatingIncident::STATUS_BLOCKED,
            CheatingIncident::STATUS_RESOLVED,
            CheatingIncident::STATUS_REVIEWING,
        ], true)) {
            $query->where('status', $request->status);
        }

        if ($request->filled('search')) {
            // Bug #32: Escape LIKE wildcard characters to prevent injection
            $search = str_replace(['%', '_'], ['\\%', '\\_'], $request->search);
            $query->where(function ($q) use ($search) {
                $q->whereHas('user', function ($userQuery) use ($search) {
                    $userQuery->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                })->orWhereHas('exam', function ($examQuery) use ($search) {
                    $examQuery->where('title', 'like', "%{$search}%");
                });
            });
        }

        $incidents = $query->paginate(20)->withQueryString();

        $stats = [
            'total' => CheatingIncident::count(),
            'blocked' => CheatingIncident::where('status', CheatingIncident::STATUS_BLOCKED)->count(),
            'resolved' => CheatingIncident::where('status', CheatingIncident::STATUS_RESOLVED)->count(),
            'blocked_users' => User::whereNotNull('login_blocked_at')->count(),
        ];

        $blockedUsers = User::whereNotNull('login_blocked_at')
            ->withCount('activeCheatingIncidents')
            ->orderBy('login_blocked_at', 'desc')
            ->limit(10)
            ->get();

        return view('admin.cheating-incidents.index', compact('incidents', 'stats', 'blockedUsers'));
    }

    /**
     * Display a specific incident.
     */
    public function show(CheatingIncident $cheatingIncident)
    {
        $cheatingIncident->load(['user', 'exam', 'examAttempt.exam', 'resolver']);

        return view('admin.cheating-incidents.show', [
            'incident' => $cheatingIncident,
        ]);
    }

    /**
     * Resolve an incident and reset user login.
     *
     * Unblocking is now the DEFAULT: the user's login access is restored as
     * soon as the incident is resolved. Admins can explicitly opt out with
     * keep_login_blocked=1. The legacy reset_login flag is still accepted for
     * compatibility with old bookmarked forms.
     */
    public function resolve(Request $request, CheatingIncident $cheatingIncident)
    {
        $request->validate([
            'resolution_notes' => ['nullable', 'string', 'max:1000'],
            // Reset login is the default; keep_login_blocked opts out.
            'keep_login_blocked' => ['nullable', 'in:0,1,on'],
            // Accept the legacy HTML checkbox value "on" (no value attribute)
            // in addition to 0/1, so old bookmarked forms never fail with 422.
            'reset_login' => ['nullable', 'in:0,1,on'],
        ]);

        if ($cheatingIncident->status === CheatingIncident::STATUS_RESOLVED) {
            return back()->with('info', 'Insiden ini sudah ditandai selesai.');
        }

        $cheatingIncident->markResolved($request->user(), $request->resolution_notes);

        $shouldReset = ! $request->boolean('keep_login_blocked');

        // Legacy compatibility: an explicit reset_login=0/false must be
        // honoured as "do not reset", even though reset is now the default.
        if ($request->filled('reset_login') && ! $request->boolean('reset_login')) {
            $shouldReset = false;
        }

        $unblockSkipped = false;

        if ($shouldReset && $cheatingIncident->user) {
            // P1: scope the unblock to THIS incident only, preserving the rest
            // of the audit trail. Returns false when the user was not blocked.
            $unblockSkipped = ! $cheatingIncident->user->resetLoginBlock(
                $request->user(),
                $request->resolution_notes,
                $cheatingIncident->id
            );
        }

        // OPSI C: lanjutkan attempt yang dijeda karena insiden ini.
        $attempt = $cheatingIncident->examAttempt;
        $resumed = false;

        if ($attempt && in_array($attempt->status, ['paused', 'in_progress'], true)) {
            $resumed = $attempt->resumeFromPause($request->user(), $request->resolution_notes);
        }

        [$flashKey, $flashMessage] = $this->resolveFlashMessage($shouldReset, $unblockSkipped, $resumed);

        return redirect()
            ->route('admin.cheating-incidents.show', $cheatingIncident)
            ->with($flashKey, $flashMessage);
    }

    /**
     * Lanjutkan attempt yang dijeda tanpa menutup insidennya.
     */
    public function resumeAttempt(Request $request, CheatingIncident $cheatingIncident)
    {
        $request->validate([
            'resolution_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $attempt = $cheatingIncident->examAttempt;

        if (! $attempt) {
            return back()->with('warning', 'Insiden ini tidak memiliki attempt ujian.');
        }

        if (! $attempt->isPaused()) {
            return back()->with('info', 'Attempt ujian tidak sedang dijeda.');
        }

        $resumed = $attempt->resumeFromPause($request->user(), $request->resolution_notes);

        return back()->with(
            $resumed ? 'success' : 'warning',
            $resumed
                ? 'Ujian dilanjutkan dengan sisa waktu terkunci.'
                : 'Ujian gagal dilanjutkan (status attempt sudah berubah).'
        );
    }

    /**
     * Build the flash key/message for resolve() so the status stays accurate:
     * kept-blocked, skipped (already unblocked) or unblocked.
     *
     * @return array{0: string, 1: string}
     */
    private function resolveFlashMessage(bool $shouldReset, bool $unblockSkipped, bool $resumed = false): array
    {
        $suffix = $resumed
            ? ' Ujian dilanjutkan dengan sisa waktu terkunci.'
            : ' Ujian sudah tidak aktif (tidak ada yang dilanjutkan).';

        if (! $shouldReset) {
            return ['success', 'Insiden berhasil ditandai sebagai selesai. Akses login pengguna tetap diblokir.' . $suffix];
        }

        if ($unblockSkipped) {
            return ['warning', 'Insiden ditandai selesai, tetapi akun pengguna tidak sedang diblokir — status login tidak berubah.' . $suffix];
        }

        return ['success', 'Insiden berhasil ditandai sebagai selesai dan akses login pengguna telah diaktifkan kembali.' . $suffix];
    }

    /**
     * Bulk resolve multiple incidents at once.
     */
    public function bulkResolve(Request $request)
    {
        $request->validate([
            'incident_ids' => ['required', 'array', 'min:1', 'max:100'],
            'incident_ids.*' => ['required', 'integer', 'exists:cheating_incidents,id'],
            'resolution_notes' => ['nullable', 'string', 'max:1000'],
            // Reset login is the default; keep_login_blocked opts out.
            'keep_login_blocked' => ['nullable', 'in:0,1,on'],
            // See resolve(): legacy checkbox submits "on".
            'reset_login' => ['nullable', 'in:0,1,on'],
        ]);

        $incidents = CheatingIncident::with('user')
            ->whereIn('id', $request->incident_ids)
            ->where('status', '!=', CheatingIncident::STATUS_RESOLVED)
            ->get();

        if ($incidents->isEmpty()) {
            return back()->with('info', 'Tidak ada insiden yang perlu diselesaikan.');
        }

        $resumedCount = 0;

        DB::transaction(function () use ($incidents, $request, &$resumedCount) {
            $resolver = $request->user();
            $notes = $request->resolution_notes;

            // Unblocking is the default behaviour now.
            $shouldReset = ! $request->boolean('keep_login_blocked');

            // Legacy compatibility: an explicit reset_login=0/false opts out.
            if ($request->filled('reset_login') && ! $request->boolean('reset_login')) {
                $shouldReset = false;
            }

            // Bulk update incidents
            CheatingIncident::whereIn('id', $incidents->pluck('id'))
                ->update([
                    'status' => CheatingIncident::STATUS_RESOLVED,
                    'resolved_by' => $resolver->id,
                    'resolved_at' => now(),
                    'resolution_notes' => $notes,
                ]);

            if ($shouldReset) {
                // Group by user so each blocked account is unblocked once.
                // Non-blocked accounts simply return false inside resetLoginBlock().
                $byUser = $incidents
                    ->filter(fn ($i) => $i->user !== null)
                    ->groupBy('user_id');

                foreach ($byUser as $userId => $userIncidents) {
                    $user = User::find($userId);

                    // P1: pass the opened incident so resetLoginBlock() does not
                    // silently resolve unrelated active incidents.
                    $user?->resetLoginBlock($resolver, $notes, $userIncidents->first()->id);
                }
            }

            // OPSI C: lanjutkan attempt yang dijeda akibat insiden ini.
            foreach ($incidents as $incident) {
                $attempt = $incident->examAttempt;

                if ($attempt?->isPaused()) {
                    if ($attempt->resumeFromPause($resolver, $notes)) {
                        $resumedCount++;
                    }
                }
            }
        });

        $count = $incidents->count();
        $resumeNote = $resumedCount > 0
            ? " {$resumedCount} ujian dilanjutkan dengan sisa waktu terkunci."
            : '';

        return back()->with('success', "{$count} insiden berhasil diselesaikan.{$resumeNote}");
    }

    /**
     * Export incidents to CSV.
     */
    public function export(Request $request)
    {
        $query = CheatingIncident::with(['user', 'exam'])->latest();

        if ($request->filled('status') && in_array($request->status, [
            CheatingIncident::STATUS_BLOCKED,
            CheatingIncident::STATUS_RESOLVED,
            CheatingIncident::STATUS_REVIEWING,
        ], true)) {
            $query->where('status', $request->status);
        }

        if ($request->filled('search')) {
            // Bug #32: Escape LIKE wildcard characters to prevent injection
            $search = str_replace(['%', '_'], ['\\%', '\\_'], $request->search);
            $query->where(function ($q) use ($search) {
                $q->whereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))
                    ->orWhereHas('exam', fn ($e) => $e->where('title', 'like', "%{$search}%"));
            });
        }

        $incidents = $query->limit(5000)->get();

        $filename = 'cheating_incidents_' . now()->format('Y-m-d_His') . '.csv';

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $callback = function () use ($incidents) {
            $file = fopen('php://output', 'w');

            // UTF-8 BOM for Excel compatibility
            fputs($file, "\xEF\xBB\xBF");

            fputcsv($file, [
                'ID',
                'Nama Pengguna',
                'Email Pengguna',
                'Nama Ujian',
                'Tipe',
                'Alasan',
                'Tab Switches',
                'Fullscreen Exits',
                'Jumlah Peringatan',
                'Status',
                'Terdeteksi Pada',
                'Auto Unblock Pada',
                'Diselesaikan Pada',
                'Catatan Resolusi',
            ]);

            foreach ($incidents as $incident) {
                fputcsv($file, [
                    $incident->id,
                    $incident->user?->name ?? 'Guest',
                    $incident->user?->email ?? '—',
                    $incident->exam?->title ?? '—',
                    $incident->type,
                    $incident->reason,
                    $incident->details['tab_switches'] ?? 0,
                    $incident->details['fullscreen_exits'] ?? 0,
                    $incident->warning_count,
                    $incident->status,
                    $incident->blocked_at?->format('d/m/Y H:i') ?? $incident->created_at->format('d/m/Y H:i'),
                    $incident->auto_unblock_at?->format('d/m/Y H:i') ?? '—',
                    $incident->resolved_at?->format('d/m/Y H:i') ?? '—',
                    $incident->resolution_notes ?? '—',
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }
}
