<?php

namespace App\Support;

use App\Models\Exam;
use App\Models\Setting;

/**
 * Ringkasan kebijakan anti-cheat untuk ditampilkan di form/halaman ujian.
 *
 * ATURAN KERAS: angka pada thresholds() HARUS identik dengan
 * ExamAttempt::effectiveThreshold() — satu sumber kebenaran yang sama
 * (setelan ujian → setelan global → default, lalu di-floor).
 */
final class AntiCheatPolicy
{
    /**
     * Ambang efektif per jenis pelanggaran untuk ujian tertentu.
     *
     * @return array<string, int>
     */
    public static function thresholds(?Exam $exam): array
    {
        return [
            'tab_switch' => max(3, (int) ($exam?->max_tab_switches
                ?? Setting::get('anti_cheat_tab_switch_threshold', 3))),
            'window_blur' => max(3, (int) ($exam?->max_window_blurs
                ?? Setting::get('anti_cheat_window_blur_threshold', 3))),
            'multiple_screen' => max(2, (int) ($exam?->max_multiple_screens
                ?? Setting::get('max_multiple_screens', 2))),
            'inactivity' => max(2, (int) Setting::get('max_inactivity_triggers', 3)),
            'fullscreen_exit' => max(2, (int) Setting::get('anti_cheat_fullscreen_threshold', 3)),
            'key_block' => max(3, (int) Setting::get('anti_cheat_key_block_threshold', 5)),
        ];
    }

    /**
     * Data lengkap kebijakan anti-cheat untuk satu ujian (atau default bila null).
     *
     * @return array{
     *     rules: array<int, array<string, mixed>>,
     *     auto_block: bool,
     *     thresholds: array<string, int>,
     *     defaults: array<string, int>
     * }
     */
    public static function forExam(?Exam $exam): array
    {
        $t = self::thresholds($exam);

        $rules = [
            [
                'key' => 'tab_switch',
                'label' => 'Pindah tab / aplikasi lain',
                'enabled' => (bool) $exam?->detect_tab_switch,
                'threshold' => $t['tab_switch'],
                'action' => 'pause_block',
                'action_label' => 'Ujian dijeda + akun diblokir sementara',
            ],
            [
                'key' => 'window_blur',
                'label' => 'Jendela ujian kehilangan fokus',
                'enabled' => (bool) $exam?->detect_window_blur,
                'threshold' => $t['window_blur'],
                'action' => 'pause_block',
                'action_label' => 'Ujian dijeda + akun diblokir sementara',
            ],
            [
                'key' => 'multiple_screen',
                'label' => 'Monitor / layar tambahan',
                'enabled' => (bool) $exam?->detect_multiple_screens,
                'threshold' => $t['multiple_screen'],
                'action' => 'pause_block',
                'action_label' => 'Ujian dijeda + akun diblokir sementara',
            ],
            [
                'key' => 'inactivity',
                'label' => 'Tidak ada aktivitas',
                'enabled' => (bool) $exam?->detect_inactivity,
                'threshold' => $t['inactivity'],
                'action' => 'pause_block',
                'action_label' => 'Ujian dijeda + akun diblokir sementara',
                'minutes' => (int) ($exam?->max_inactivity_minutes ?? 3),
            ],
            [
                'key' => 'fullscreen_exit',
                'label' => 'Keluar mode fullscreen',
                'enabled' => (bool) $exam?->require_fullscreen,
                'threshold' => $t['fullscreen_exit'],
                'action' => 'warning',
                'action_label' => 'Peringatan saja — ujian tidak dihentikan',
            ],
            [
                'key' => 'key_block',
                'label' => 'Shortcut terlarang / klik kanan / copy-paste',
                'enabled' => (bool) $exam?->block_keys_and_copy,
                'threshold' => $t['key_block'],
                'action' => 'warning',
                'action_label' => 'Peringatan saja — ujian tidak dihentikan',
            ],
        ];

        return [
            'rules' => $rules,
            'auto_block' => (bool) filter_var(
                Setting::get('anti_cheat_auto_block', true),
                FILTER_VALIDATE_BOOLEAN
            ),
            'thresholds' => $t,
            'defaults' => self::thresholds(null),
        ];
    }
}
