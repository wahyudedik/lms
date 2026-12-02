<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            <i class="fas fa-shield-halved text-red-600 mr-2"></i>{{ __('Ujian Dijeda') }}
        </h2>
    </x-slot>

    @php
        $remaining = $attempt->getTimeRemaining();
        $remainingLabel =
            $remaining === null
                ? '--:--'
                : sprintf('%02d:%02d', intdiv(max(0, $remaining), 60), max(0, $remaining) % 60);

        $counterColumn = \App\Models\ExamAttempt::COUNTER_BY_INCIDENT_TYPE[$incident?->type ?? ''] ?? null;
        $counterValue = $counterColumn ? (int) ($attempt->{$counterColumn} ?? 0) : null;
        $threshold = $incident ? (int) $attempt->effectiveThreshold($incident->type) : null;

        $selfResumeEnabled = filter_var(
            \App\Models\Setting::get('anti_cheat_self_resume', false),
            FILTER_VALIDATE_BOOLEAN,
        );
        $canSelfResume = $selfResumeEnabled && !auth()->user()->is_login_blocked && $attempt->isPaused();

        $rolePrefix = auth()->user()->getRolePrefix();
    @endphp

    <div class="py-12">
        <div class="max-w-2xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white overflow-hidden shadow-md rounded-xl border border-gray-200">
                <div class="p-8 text-center">
                    <div
                        class="mx-auto mb-4 flex h-16 w-16 items-center justify-center rounded-full bg-red-100 text-red-600">
                        <i class="fas fa-shield-halved text-3xl"></i>
                    </div>

                    <h3 class="text-2xl font-bold text-gray-900">{{ __('Ujian Dijeda') }}</h3>
                    <p class="mt-1 text-sm text-gray-500">{{ $attempt->exam->title }}</p>

                    <div class="mt-4">
                        <span
                            class="inline-flex items-center rounded-full bg-red-100 px-3 py-1 text-xs font-semibold text-red-700">
                            <i class="fas fa-triangle-exclamation mr-1"></i>
                            {{ $incident?->reason ?? __('Pelanggaran anti-cheat') }}
                        </span>
                    </div>

                    <div class="mt-6 grid grid-cols-1 gap-3 sm:grid-cols-3">
                        <div class="rounded-lg border border-gray-200 bg-gray-50 p-4">
                            <p class="text-xs font-semibold uppercase text-gray-500">{{ __('Waktu Tersisa') }}</p>
                            <p class="mt-1 font-mono text-xl font-bold text-gray-900">{{ $remainingLabel }}</p>
                        </div>
                        <div class="rounded-lg border border-gray-200 bg-gray-50 p-4">
                            <p class="text-xs font-semibold uppercase text-gray-500">{{ __('Jumlah Pelanggaran') }}</p>
                            <p class="mt-1 text-xl font-bold text-gray-900">
                                {{ $counterValue ?? 0 }}@if ($threshold)
                                    / {{ $threshold }}
                                @endif
                            </p>
                        </div>
                        <div class="rounded-lg border border-gray-200 bg-gray-50 p-4">
                            <p class="text-xs font-semibold uppercase text-gray-500">{{ __('Waktu Dijeda') }}</p>
                            <p class="mt-1 text-sm font-bold text-gray-900">
                                {{ optional($incident?->paused_at ?? $attempt->paused_at)->format('d M Y H:i') ?? '—' }}
                            </p>
                        </div>
                    </div>

                    <div class="mt-6 rounded-lg border border-amber-200 bg-amber-50 p-4 text-left">
                        <p class="text-sm text-amber-900">
                            <i class="fas fa-circle-info mr-1"></i>
                            <strong>{{ __('Ujian Anda TIDAK dihanguskan.') }}</strong>
                            {{ __('Sisa waktu berhenti selama dijeda. Hubungi guru/admin. Setelah blokir dibuka, Anda dapat melanjutkan dari sisa waktu tersebut.') }}
                        </p>
                    </div>

                    <div class="mt-8 flex flex-wrap items-center justify-center gap-3">
                        <button type="button" onclick="window.location.reload()"
                            class="inline-flex items-center gap-2 rounded-lg bg-blue-600 px-5 py-2.5 font-semibold text-white hover:bg-blue-700">
                            <i class="fas fa-rotate-right"></i>{{ __('Muat Ulang Halaman') }}
                        </button>

                        <a href="{{ route($rolePrefix . '.exams.index') }}"
                            class="inline-flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-5 py-2.5 font-semibold text-gray-700 hover:bg-gray-50">
                            <i class="fas fa-arrow-left"></i>{{ __('Kembali ke Daftar Ujian') }}
                        </a>

                        @if ($canSelfResume)
                            <form method="POST" action="{{ route($rolePrefix . '.exams.resume', $attempt) }}">
                                @csrf
                                <button type="submit"
                                    class="inline-flex items-center gap-2 rounded-lg bg-green-600 px-5 py-2.5 font-semibold text-white hover:bg-green-700">
                                    <i class="fas fa-play"></i>{{ __('Lanjutkan Ujian') }}
                                </button>
                            </form>
                        @endif
                    </div>

                    @if (!$canSelfResume)
                        <p class="mt-4 text-xs text-gray-500">
                            <i class="fas fa-hourglass-half mr-1"></i>
                            {{ __('Menunggu persetujuan guru/admin untuk melanjutkan ujian.') }}
                        </p>
                    @endif
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
