<x-app-layout>
    <x-slot name="header">
        <div class="flex justify-between items-center">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                    {{ __('Cheating Incident Detail') }}
                </h2>
                <p class="text-sm text-gray-500">Incident #{{ $incident->id }}</p>
            </div>
            <a href="{{ route('admin.cheating-incidents.index') }}"
                class="bg-gray-100 hover:bg-gray-200 text-gray-700 px-4 py-2 rounded font-semibold">{{ __('Back') }}</a>
        </div>
    </x-slot>

    @php
        $attempt = $incident->examAttempt;
        $pausedSeconds = (int) ($attempt?->paused_seconds ?? 0);
        $pausedLabel = sprintf('%d menit %d detik', intdiv($pausedSeconds, 60), $pausedSeconds % 60);

        $attemptStatusBadge = 'bg-gray-100 text-gray-700';
        $attemptStatusLabel = 'Tidak ada attempt';

        if ($attempt) {
            [$attemptStatusLabel, $attemptStatusBadge] = match ($attempt->status) {
                'paused' => ['Dijeda', 'bg-amber-100 text-amber-800'],
                'in_progress' => ['Sedang Mengerjakan', 'bg-blue-100 text-blue-800'],
                'submitted', 'graded' => ['Selesai', 'bg-green-100 text-green-800'],
                default => [ucfirst((string) $attempt->status), 'bg-gray-100 text-gray-700'],
            };
        }

        $resumedBy = $incident->resumed_by ? \App\Models\User::find($incident->resumed_by) : null;

        $currentCounters = [
            ['label' => 'Pindah Tab', 'value' => $attempt?->tab_switches ?? 0],
            ['label' => 'Keluar App', 'value' => $attempt?->window_blurs ?? 0],
            ['label' => 'Layar Ganda', 'value' => $attempt?->multiple_screen_detections ?? 0],
            ['label' => 'Inaktivitas', 'value' => $attempt?->inactivity_triggers ?? 0],
            ['label' => 'Fullscreen', 'value' => $attempt?->fullscreen_exits ?? 0],
            ['label' => 'Key/Copy', 'value' => $attempt?->key_blocks ?? 0],
        ];
    @endphp

    <div class="py-12">
        <div class="max-w-6xl mx-auto sm:px-6 lg:px-8 space-y-8">
            <div class="bg-white shadow-sm rounded-lg">
                <div class="p-6">
                    <div class="flex flex-wrap justify-between gap-4">
                        <div>
                            <p class="text-sm uppercase text-gray-500">Status</p>
                            <div class="mt-1">{!! $incident->status_badge !!}</div>
                        </div>
                        <div>
                            <p class="text-sm uppercase text-gray-500">Terdeteksi</p>
                            <p class="text-lg font-semibold text-gray-900">
                                {{ optional($incident->blocked_at)->format('d M Y H:i') ?? $incident->created_at->format('d M Y H:i') }}
                            </p>
                        </div>
                        <div>
                            <p class="text-sm uppercase text-gray-500">Alasan</p>
                            <p class="text-lg font-semibold text-gray-900">{{ $incident->reason ?? __('None') }}</p>
                        </div>
                    </div>

                    <div class="mt-8 grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div>
                            <h3 class="text-lg font-semibold text-gray-900 mb-3">Informasi Pengguna</h3>
                            <div class="bg-gray-50 rounded-lg p-4 space-y-2">
                                <p class="font-semibold text-gray-900">{{ $incident->user->name ?? 'Guest' }}</p>
                                <p class="text-sm text-gray-500">{{ $incident->user->email ?? '—' }}</p>
                                @if ($incident->user)
                                    <p class="text-sm text-gray-500">Status Login:
                                        @if ($incident->user->is_login_blocked)
                                            <span class="text-red-600 font-semibold">Blocked</span>
                                        @else
                                            <span class="text-green-600 font-semibold">Allowed</span>
                                        @endif
                                    </p>
                                @endif
                            </div>
                        </div>
                        <div>
                            <h3 class="text-lg font-semibold text-gray-900 mb-3">{{ __('Exam Information') }}</h3>
                            <div class="bg-gray-50 rounded-lg p-4 space-y-2">
                                <p class="font-semibold text-gray-900">{{ $incident->exam->title ?? '—' }}</p>
                                <p class="text-sm text-gray-500">Attempt ID: {{ $incident->examAttempt?->id ?? '—' }}
                                </p>
                                <p class="text-sm text-gray-500">Kursus: {{ $incident->exam?->course?->title ?? '—' }}
                                </p>
                            </div>
                        </div>
                    </div>

                    <div class="mt-8">
                        <h3 class="text-lg font-semibold text-gray-900 mb-3">Detail Pelanggaran Komprehensif</h3>
                        <div class="bg-gray-50 rounded-lg p-6 grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-4">
                            <div class="text-center p-3 bg-white rounded-lg shadow-sm">
                                <p class="text-xs text-gray-500 uppercase font-semibold">Pindah Tab</p>
                                <p class="text-2xl font-bold text-red-600 mt-1">
                                    {{ $incident->details['tab_switches'] ?? '0' }}x</p>
                            </div>
                            <div class="text-center p-3 bg-white rounded-lg shadow-sm">
                                <p class="text-xs text-gray-500 uppercase font-semibold">Keluar App</p>
                                <p class="text-2xl font-bold text-red-600 mt-1">
                                    {{ $incident->details['window_blurs'] ?? '0' }}x</p>
                            </div>
                            <div class="text-center p-3 bg-white rounded-lg shadow-sm">
                                <p class="text-xs text-gray-500 uppercase font-semibold">Keluar Fullscreen</p>
                                <p class="text-2xl font-bold text-red-600 mt-1">
                                    {{ $incident->details['fullscreen_exits'] ?? '0' }}x</p>
                            </div>
                            <div class="text-center p-3 bg-white rounded-lg shadow-sm">
                                <p class="text-xs text-gray-500 uppercase font-semibold">Layar Ganda</p>
                                <p class="text-2xl font-bold text-red-600 mt-1">
                                    {{ ($incident->details['multiple_screens'] ?? 0) > 0 ? 'Ya' : 'Tidak' }}</p>
                            </div>
                            <div class="text-center p-3 bg-white rounded-lg shadow-sm">
                                <p class="text-xs text-gray-500 uppercase font-semibold">Inaktivitas</p>
                                <p class="text-2xl font-bold text-red-600 mt-1">
                                    {{ $incident->details['inactivity_triggers'] ?? '0' }}x</p>
                            </div>
                            <div class="text-center p-3 bg-white rounded-lg shadow-sm">
                                <p class="text-xs text-gray-500 uppercase font-semibold">Copy/Inspect</p>
                                <p class="text-2xl font-bold text-red-600 mt-1">
                                    {{ $incident->details['key_blocks'] ?? '0' }}x</p>
                            </div>
                        </div>
                        <div class="mt-4 text-xs text-gray-500">
                            <strong>Tipe Deteksi Pemicu:</strong> {{ $incident->details['type'] ?? $incident->type }}
                        </div>
                    </div>

                    {{-- OPSI C: Status Ujian (pause/resume) --}}
                    <div class="mt-8 border-t border-gray-200 pt-6">
                        <h3 class="text-lg font-semibold text-gray-900 mb-3">Status Ujian</h3>

                        @if (!$attempt)
                            <p class="text-sm text-gray-500">Insiden ini tidak terhubung ke attempt ujian.</p>
                        @else
                            <div class="flex flex-wrap items-center gap-4">
                                <span
                                    class="inline-flex items-center rounded-full px-3 py-1 text-xs font-semibold {{ $attemptStatusBadge }}">
                                    <i class="fas fa-circle mr-1 text-[6px]"></i>{{ $attemptStatusLabel }}
                                </span>
                                <span class="text-sm text-gray-500">Attempt #{{ $attempt->id }}</span>
                                <span class="text-sm text-gray-500">Resume count:
                                    {{ (int) $attempt->resume_count }}</span>
                            </div>

                            <div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                                <div class="rounded-lg border border-gray-200 bg-gray-50 p-4">
                                    <p class="text-xs font-semibold uppercase text-gray-500">Paused At</p>
                                    <p class="mt-1 text-sm font-semibold text-gray-900">
                                        {{ optional($incident->paused_at ?? $attempt->paused_at)->format('d M Y H:i') ?? '—' }}
                                    </p>
                                </div>
                                <div class="rounded-lg border border-gray-200 bg-gray-50 p-4">
                                    <p class="text-xs font-semibold uppercase text-gray-500">Resumed At</p>
                                    <p class="mt-1 text-sm font-semibold text-gray-900">
                                        {{ optional($incident->resumed_at)->format('d M Y H:i') ?? '—' }}
                                    </p>
                                </div>
                                <div class="rounded-lg border border-gray-200 bg-gray-50 p-4">
                                    <p class="text-xs font-semibold uppercase text-gray-500">Resumed By</p>
                                    <p class="mt-1 text-sm font-semibold text-gray-900">{{ $resumedBy?->name ?? '—' }}
                                    </p>
                                </div>
                                <div class="rounded-lg border border-gray-200 bg-gray-50 p-4">
                                    <p class="text-xs font-semibold uppercase text-gray-500">Paused Total</p>
                                    <p class="mt-1 text-sm font-semibold text-gray-900">{{ $pausedLabel }}</p>
                                </div>
                            </div>

                            <p class="mt-4 text-xs font-semibold uppercase text-gray-500">Counter Saat Ini</p>
                            <div class="mt-2 grid grid-cols-3 gap-2 sm:grid-cols-6">
                                @foreach ($currentCounters as $counter)
                                    <div class="rounded-lg border border-gray-200 bg-white p-2 text-center">
                                        <p class="text-[10px] font-semibold uppercase text-gray-500">
                                            {{ $counter['label'] }}</p>
                                        <p class="text-lg font-bold text-gray-900">{{ (int) $counter['value'] }}</p>
                                    </div>
                                @endforeach
                            </div>

                            @if ($attempt->isPaused())
                                <form method="POST"
                                    action="{{ route('admin.cheating-incidents.resume-attempt', $incident) }}"
                                    class="mt-4 flex flex-wrap items-end gap-3">
                                    @csrf
                                    <div class="grow">
                                        <label class="block text-sm font-medium text-gray-700 mb-1">Catatan Resume
                                            (opsional)</label>
                                        <input type="text" name="resolution_notes" maxlength="1000"
                                            class="w-full border-gray-300 rounded-md shadow-sm focus:ring-blue-500 focus:border-blue-500"
                                            placeholder="Alasan melanjutkan ujian">
                                    </div>
                                    <button type="submit"
                                        class="bg-blue-600 hover:bg-blue-700 text-white font-semibold px-4 py-2 rounded">
                                        <i class="fas fa-play mr-1"></i>Lanjutkan Ujian Saja
                                    </button>
                                </form>
                                <p class="mt-2 text-xs text-gray-500">
                                    Tombol di atas melanjutkan ujian tanpa menutup insiden. Untuk menutup insiden
                                    sekaligus membuka blokir, gunakan form Tindak Lanjut di bawah.
                                </p>
                            @endif
                        @endif
                    </div>

                    @if ($incident->status !== 'resolved')
                        <div class="mt-10 border-t border-gray-200 pt-6">
                            <h3 class="text-lg font-semibold text-gray-900 mb-4">Tindak Lanjut</h3>
                            <form method="POST" action="{{ route('admin.cheating-incidents.resolve', $incident) }}"
                                class="space-y-4" x-data="{ keepBlocked: false }">
                                @csrf
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-1">Catatan Resolusi</label>
                                    <textarea name="resolution_notes" rows="3"
                                        class="w-full border-gray-300 rounded-md shadow-sm focus:ring-blue-500 focus:border-blue-500"
                                        placeholder="Catat apa tindakan yang dilakukan" x-bind:required="keepBlocked"></textarea>
                                    <p class="mt-1 text-xs text-gray-500" x-show="keepBlocked" x-cloak>
                                        Catatan resolusi wajib diisi karena akun tetap diblokir (audit).
                                    </p>
                                </div>

                                @if ($incident->user)
                                    <div class="rounded-lg bg-green-50 border border-green-200 p-3">
                                        <p class="text-sm font-semibold text-green-800">
                                            @if ($incident->user->is_login_blocked)
                                                Akses login pengguna akan diaktifkan kembali secara otomatis saat
                                                insiden
                                                diselesaikan.
                                            @else
                                                Akun pengguna tidak sedang diblokir; menyelesaikan insiden tidak
                                                mengubah
                                                status login.
                                            @endif
                                        </p>
                                        @if ($incident->user->is_login_blocked)
                                            <label class="mt-2 flex items-start gap-2 text-sm text-gray-700">
                                                <input type="checkbox" name="keep_login_blocked" value="1"
                                                    x-model="keepBlocked"
                                                    class="mt-0.5 rounded border-gray-300 text-blue-600 shadow-sm focus:ring-blue-500">
                                                <span>
                                                    Tetap blokir akun (ujian tidak dilanjutkan)
                                                    <span class="block text-xs text-gray-500">
                                                        Centang untuk tetap memblokir akun — ujian tidak dilanjutkan.
                                                        Biarkan kosong agar blokir dibuka dan ujian dilanjutkan dari
                                                        sisa
                                                        waktu.
                                                    </span>
                                                </span>
                                            </label>
                                        @endif
                                    </div>
                                @endif

                                <button type="submit"
                                    class="bg-green-600 hover:bg-green-700 text-white font-semibold px-6 py-2 rounded">
                                    <i class="fas fa-unlock mr-1"></i>Unblock & Resume Ujian
                                </button>
                            </form>
                        </div>
                    @else
                        <div class="mt-10 border-t border-gray-200 pt-6">
                            <h3 class="text-lg font-semibold text-gray-900 mb-2">Resolusi</h3>
                            <p class="text-sm text-gray-600">
                                Diselesaikan oleh {{ $incident->resolver?->name ?? 'System' }} pada
                                {{ optional($incident->resolved_at)->format('d M Y H:i') }}
                            </p>
                            @if ($incident->resolution_notes)
                                <p class="mt-2 text-gray-800">{{ $incident->resolution_notes }}</p>
                            @endif
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
