<?php

namespace App\Console\Commands;

use App\Models\CheatingIncident;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class AutoUnblockUsers extends Command
{
    protected $signature = 'cheating:auto-unblock
                            {--days=7 : Unblock users blocked more than this many days ago (fallback if auto_unblock_at not set)}
                            {--dry-run : Preview which users would be unblocked without making changes}';

    protected $description = 'Automatically unblock users whose block period has expired';

    public function handle(): int
    {
        $isDryRun = $this->option('dry-run');
        $fallbackDays = (int) $this->option('days');

        // Find incidents that should be auto-unblocked:
        // 1. Insiden `blocked`: auto_unblock_at terlewat, atau fallback blocked_at lama
        // 2. Insiden `reviewing`: hanya bila auto_unblock_at diset & terlewat
        //    (OPSI C: attempt yang masih dijeda juga wajib di-resume)
        $expiredIncidents = CheatingIncident::with(['user', 'examAttempt'])
            ->whereIn('status', [
                CheatingIncident::STATUS_BLOCKED,
                CheatingIncident::STATUS_REVIEWING,
            ])
            ->where(function ($q) use ($fallbackDays) {
                $q->where(function ($sub) {
                    // Explicit expiry set and has passed
                    $sub->whereNotNull('auto_unblock_at')
                        ->where('auto_unblock_at', '<=', now());
                })->orWhere(function ($sub) use ($fallbackDays) {
                    // No explicit expiry — use fallback days (khusus status blocked)
                    $sub->where('status', CheatingIncident::STATUS_BLOCKED)
                        ->whereNull('auto_unblock_at')
                        ->where('blocked_at', '<=', now()->subDays($fallbackDays));
                });
            })
            ->get();

        if ($expiredIncidents->isEmpty()) {
            $this->info('Tidak ada pengguna yang perlu di-unblock.');
            return self::SUCCESS;
        }

        $this->info("Ditemukan {$expiredIncidents->count()} insiden yang kedaluwarsa.");

        if ($isDryRun) {
            $this->table(
                ['Incident ID', 'User', 'Attempt ID', 'Paused At', 'Blocked At', 'Auto Unblock At'],
                $expiredIncidents->map(fn ($i) => [
                    $i->id,
                    $i->user?->name ?? 'Guest / Unknown',
                    $i->exam_attempt_id ?? '—',
                    $i->paused_at?->format('d/m/Y H:i') ?? '—',
                    $i->blocked_at?->format('d/m/Y H:i') ?? '—',
                    $i->auto_unblock_at?->format('d/m/Y H:i') ?? "Fallback ({$fallbackDays} hari)",
                ])
            );
            $this->warn('Dry-run mode: tidak ada perubahan yang disimpan.');
            return self::SUCCESS;
        }

        $unblocked = 0;
        $resumed = 0;

        DB::transaction(function () use ($expiredIncidents, $fallbackDays, &$unblocked, &$resumed) {
            // Resolve all expired incidents
            CheatingIncident::whereIn('id', $expiredIncidents->pluck('id'))
                ->update([
                    'status' => CheatingIncident::STATUS_RESOLVED,
                    'resolved_at' => now(),
                    'resolution_notes' => "Auto-unblock setelah masa blokir berakhir (fallback: {$fallbackDays} hari).",
                ]);

            // OPSI C: attempt yang masih dijeda WAJIB dilanjutkan, jika tidak
            // siswa akan tertahan di halaman blocked selamanya.
            foreach ($expiredIncidents as $incident) {
                $attempt = $incident->examAttempt;

                if ($attempt?->isPaused()) {
                    $attempt->resumeFromPause(null, "Auto-resume terjadwal (insiden #{$incident->id})");
                    $resumed++;
                    $this->line("  ✓ Resume attempt #{$attempt->id} (insiden #{$incident->id})");
                }
            }

            // Unblock unique users
            $userIds = $expiredIncidents
                ->filter(fn ($i) => $i->user && $i->user->is_login_blocked)
                ->pluck('user_id')
                ->unique();

            foreach ($userIds as $userId) {
                $user = User::find($userId);
                if ($user?->resetLoginBlock(null, 'Auto-unblock terjadwal')) {
                    $unblocked++;
                    $this->line("  ✓ Unblocked: {$user->name} ({$user->email})");
                }
            }
        });

        $this->info("Selesai. {$unblocked} pengguna berhasil di-unblock, {$resumed} ujian dilanjutkan.");

        return self::SUCCESS;
    }
}
