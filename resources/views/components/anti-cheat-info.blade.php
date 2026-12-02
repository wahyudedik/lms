@props([
    'policy' => ['rules' => [], 'auto_block' => true, 'thresholds' => [], 'defaults' => []],
    'live' => true,
])

@php
    $rules = $policy['rules'] ?? [];
    $autoBlock = (bool) ($policy['auto_block'] ?? true);
    $defaults = $policy['defaults'] ?? [];
    // Ambang MINIMUM sistem (bukan default setting) — sesuai spesifikasi §8.1.
    // Email: tab/window 3×, monitor 2×, inaktivitas 2×, fullscreen 2×, shortcut 3×.
    $floors = [
        'tab_switch' => 3,
        'window_blur' => 3,
        'multiple_screen' => 2,
        'inactivity' => 2,
        'fullscreen_exit' => 2,
        'key_block' => 3,
    ];

    $consequence = function (array $rule): string {
        if (!($rule['enabled'] ?? false)) {
            return 'Aturan ini tidak diaktifkan untuk ujian ini.';
        }

        $threshold = (int) ($rule['threshold'] ?? 0);
        $label = strtolower((string) ($rule['label'] ?? ''));
        $unit = ($rule['key'] ?? '') === 'inactivity' ? 'menit tanpa aktivitas' : 'kali';

        if (($rule['action'] ?? 'warning') === 'pause_block') {
            return "{$threshold}× {$label} ({$unit}) → ujian DIJEDA & akun diblokir sementara. Sisa waktu berhenti dan dapat dilanjutkan setelah guru/admin membuka blokir.";
        }

        return "{$threshold}× {$label} → peringatan & tercatat, ujian tidak dihentikan.";
    };
@endphp

<div @if ($live) x-data="antiCheatInfo(@js($policy), true)"
        x-init="init()" @endif
    {{ $attributes->merge(['class' => 'bg-white border border-gray-200 rounded-xl shadow-sm p-5']) }}>
    <div class="flex flex-wrap items-start justify-between gap-3 border-b border-gray-200 pb-3">
        <h4 class="flex items-center gap-2 text-sm font-bold text-gray-900">
            <i class="fas fa-shield-halved text-red-600"></i>
            Aturan Anti-Cheat yang Akan Berlaku
        </h4>
        @if ($autoBlock)
            <span class="inline-flex items-center rounded-full bg-red-100 px-3 py-1 text-xs font-semibold text-red-700">
                <i class="fas fa-lock mr-1"></i>Auto-block: AKTIF (berat & ringan)
            </span>
        @else
            <span
                class="inline-flex items-center rounded-full bg-yellow-100 px-3 py-1 text-xs font-semibold text-yellow-800">
                <i class="fas fa-triangle-exclamation mr-1"></i>Auto-block: PARSIAL — pelanggaran berat tetap dijeda
                & diblokir, pelanggaran ringan hanya peringatan
            </span>
        @endif
    </div>

    <div class="divide-y divide-gray-100">
        @foreach ($rules as $i => $rule)
            <div class="flex flex-wrap items-center gap-3 py-3">
                <span
                    class="px-2 py-0.5 text-xs font-semibold rounded {{ $rule['enabled'] ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500' }}"
                    @if ($live) :class="rules[{{ $i }}].enabled ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500'"
                        x-text="rules[{{ $i }}].enabled ? 'Aktif' : 'Nonaktif'" @endif>
                    {{ $rule['enabled'] ? 'Aktif' : 'Nonaktif' }}
                </span>

                <div class="min-w-[12rem] flex-1">
                    <p class="text-sm font-semibold text-gray-900"
                        @if ($live) x-text="rules[{{ $i }}].label" @endif>
                        {{ $rule['label'] }}
                    </p>
                    <p class="mt-1 text-xs text-gray-600"
                        @if ($live) x-text="consequence(rules[{{ $i }}])" @endif>
                        {{ $consequence($rule) }}
                    </p>
                </div>

                <div class="text-right">
                    <span class="text-lg font-bold text-gray-900"
                        @if ($live) x-text="rules[{{ $i }}].threshold + '×'" @endif>
                        {{ $rule['threshold'] }}×
                    </span>
                    <span class="ml-1 text-xs text-gray-500">
                        {{ ($rule['key'] ?? '') === 'inactivity' ? 'menit' : 'kali' }}
                    </span>
                </div>

                <span
                    class="px-2 py-0.5 text-xs font-semibold rounded {{ ($rule['action'] ?? 'warning') === 'pause_block' ? 'bg-red-100 text-red-700' : 'bg-yellow-100 text-yellow-800' }}"
                    @if ($live) :class="rules[{{ $i }}].action === 'pause_block' ? 'bg-red-100 text-red-700' : 'bg-yellow-100 text-yellow-800'"
                        x-text="rules[{{ $i }}].action === 'pause_block' ? 'Dijeda + Blokir' : 'Peringatan'" @endif>
                    {{ ($rule['action'] ?? 'warning') === 'pause_block' ? 'Dijeda + Blokir' : 'Peringatan' }}
                </span>
            </div>
        @endforeach
    </div>

    <div class="mt-3 space-y-1 border-t border-gray-200 pt-3 text-[11px] leading-relaxed text-gray-500">
        <p>
            <i class="fas fa-circle-info mr-1"></i>
            Ambang minimum sistem (tidak bisa lebih rendah): tab/window {{ $floors['tab_switch'] }}×,
            monitor {{ $floors['multiple_screen'] }}×, inaktivitas {{ $floors['inactivity'] }}×,
            fullscreen {{ $floors['fullscreen_exit'] }}×, shortcut {{ $floors['key_block'] }}×.
        </p>
        <p>
            <i class="fas fa-shield mr-1"></i>
            4 pelanggaran berat (tab, window, monitor, inaktivitas) → ujian DIJEDA & akun diblokir sementara.
            2 pelanggaran ringan (fullscreen, shortcut) → peringatan saja.
        </p>
    </div>
</div>

@if ($live)
    <script>
        // MIRROR dari App\Support\AntiCheatPolicy::thresholds() — jaga agar tetap sinkron.
        if (typeof window.antiCheatInfo === 'undefined') {
            window.antiCheatInfo = function(initialPolicy, live) {
                return {
                    live: !!live,
                    rules: (initialPolicy && initialPolicy.rules) ? initialPolicy.rules : [],
                    autoBlock: (initialPolicy && initialPolicy.auto_block !== undefined) ? initialPolicy.auto_block :
                        true,
                    defaults: (initialPolicy && initialPolicy.defaults) ? initialPolicy.defaults : {},
                    floors: {
                        tab_switch: {{ $floors['tab_switch'] }},
                        window_blur: {{ $floors['window_blur'] }},
                        multiple_screen: {{ $floors['multiple_screen'] }},
                        inactivity: {{ $floors['inactivity'] }},
                        fullscreen_exit: {{ $floors['fullscreen_exit'] }},
                        key_block: {{ $floors['key_block'] }},
                    },

                    init() {
                        if (!this.live) {
                            return;
                        }
                        document.querySelectorAll('[data-anti-cheat-input]').forEach(el => {
                            el.addEventListener('change', () => this.sync());
                            el.addEventListener('input', () => this.sync());
                        });
                        this.sync();
                    },

                    sync() {
                        const elFor = (name) => document.querySelector(`[data-anti-cheat-input="${name}"]`);
                        const val = (name, fallback) => {
                            const el = elFor(name);
                            return el ? Number(el.value || fallback) : fallback;
                        };
                        const on = (name) => {
                            const el = elFor(name);
                            return el ? el.checked : false;
                        };
                        const floors = this.floors;

                        this.rules = this.rules.map(r => {
                            const enabled = {
                                tab_switch: on('detect_tab_switch'),
                                window_blur: on('detect_window_blur'),
                                multiple_screen: on('detect_multiple_screens'),
                                inactivity: on('detect_inactivity'),
                                fullscreen_exit: on('require_fullscreen'),
                                key_block: on('block_keys_and_copy'),
                            } [r.key] ?? r.enabled;

                            const threshold = {
                                tab_switch: Math.max(floors.tab_switch, val('max_tab_switches', r
                                    .threshold)),
                                window_blur: Math.max(floors.window_blur, val('max_window_blurs', r
                                    .threshold)),
                                multiple_screen: Math.max(floors.multiple_screen, val(
                                    'max_multiple_screens',
                                    r.threshold)),
                                inactivity: Math.max(floors.inactivity, this.defaults.inactivity ?? r
                                    .threshold),
                                fullscreen_exit: Math.max(floors.fullscreen_exit, this.defaults
                                    .fullscreen_exit ?? r
                                    .threshold),
                                key_block: Math.max(floors.key_block, this.defaults.key_block ?? r
                                    .threshold),
                            } [r.key] ?? r.threshold;

                            return {
                                ...r,
                                enabled,
                                threshold
                            };
                        });
                    },

                    consequence(rule) {
                        if (!rule.enabled) {
                            return 'Aturan ini tidak diaktifkan untuk ujian ini.';
                        }
                        const unit = rule.key === 'inactivity' ? 'menit tanpa aktivitas' : 'kali';
                        return rule.action === 'pause_block' ?
                            `${rule.threshold}× ${rule.label.toLowerCase()} (${unit}) → ujian DIJEDA & akun diblokir sementara. Sisa waktu berhenti dan dapat dilanjutkan setelah guru/admin membuka blokir.` :
                            `${rule.threshold}× ${rule.label.toLowerCase()} → peringatan & tercatat, ujian tidak dihentikan.`;
                    },
                };
            };
        }
    </script>
@endif
