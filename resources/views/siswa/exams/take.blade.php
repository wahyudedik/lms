<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ $exam->title }} - {{ __('Exam') }}</title>

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <!-- Scripts -->
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

@php
    // ✅ FIX: satu sumber kebenaran untuk status "terjawab".
    // Placeholder Answer (answer = null) dibuat untuk SEMUA soal saat attempt
    // dimulai, sehingga keberadaan baris Answer BUKAN indikator terjawab.
    $isAnswerFilled = function ($value) use (&$isAnswerFilled) {
        if (is_null($value)) {
            return false;
        }
        if (is_string($value)) {
            return trim($value) !== '';
        }
        if (is_array($value)) {
            return collect($value)
                ->filter(function ($item) use (&$isAnswerFilled) {
                    return $isAnswerFilled($item);
                })
                ->isNotEmpty();
        }
        return true;
    };

    $initialAnsweredCount = $attempt->answers->filter(fn($answer) => $isAnswerFilled($answer->answer))->count();

    // Elapsed sejak attempt dimulai (dihitung di server saat render) → dipakai
    // sebagai fallback bila sinkronisasi waktu ke server gagal total.
    $initialElapsedSeconds = $attempt->started_at ? max(0, (int) round($attempt->started_at->diffInSeconds(now()))) : 0;

    // Durasi ujian (menit) dari input admin/guru → detik + label.
    $examDurationMinutes = max(0, (int) $exam->duration_minutes);
    $examDurationSeconds = $examDurationMinutes * 60;
    $examDurationHours = intdiv($examDurationSeconds, 3600);
    $examDurationDisplay =
        $examDurationHours > 0
            ? sprintf(
                '%d:%02d:%02d',
                $examDurationHours,
                intdiv($examDurationSeconds % 3600, 60),
                $examDurationSeconds % 60,
            )
            : sprintf('%d:%02d', intdiv($examDurationSeconds, 60), $examDurationSeconds % 60);
@endphp

<body class="font-sans antialiased bg-gray-100">
    <div id="exam-container" class="min-h-screen">
        <!-- Header -->
        <div class="bg-gradient-to-r from-blue-600 to-indigo-600 text-white py-4 px-6 shadow-lg">
            <div class="max-w-7xl mx-auto flex justify-between items-center">
                <div>
                    <h1 class="text-xl font-bold flex items-center gap-2">
                        <i class="fas fa-file-alt"></i>{{ $exam->title }}
                    </h1>
                    <p class="text-sm text-blue-100 mt-1">
                        <i class="fas fa-book mr-1"></i>{{ $exam->course->title }}
                    </p>
                </div>
                <div class="text-right">
                    <div class="text-2xl font-bold flex items-center justify-end gap-2" id="timer">
                        <i class="fas fa-clock"></i>
                        <span id="timer-display">{{ $examDurationDisplay }}</span>
                    </div>
                    <p class="text-xs text-blue-100 mt-1">Waktu tersisa</p>
                    <p class="text-xs text-blue-200 mt-0.5" id="exam-duration-label">
                        <i class="fas fa-hourglass-half mr-1"></i>Durasi: {{ $examDurationMinutes }} menit
                    </p>
                </div>
            </div>
        </div>

        <!-- Banner Pelanggaran Anti-Cheat (OPSI C) -->
        <div id="violation-banner" class="hidden border-b border-amber-200 py-2 px-6 text-center transition-colors">
            <div
                class="max-w-7xl mx-auto flex flex-wrap items-center justify-center gap-x-3 gap-y-1 text-sm font-semibold">
                <span class="inline-flex items-center gap-1">
                    <i class="fas fa-triangle-exclamation"></i>
                    <span id="violation-label">Pelanggaran</span>
                </span>
                <span id="violation-count" class="rounded-full bg-white/70 px-2 py-0.5">0/0</span>
                <span id="violation-hint" class="font-normal">Jaga fokus pada halaman ujian.</span>
            </div>
        </div>

        <!-- Warning Bar (transien, if anti-cheat active) -->
        @if (
            $exam->detect_tab_switch ||
                $exam->require_fullscreen ||
                $exam->detect_window_blur ||
                $exam->detect_multiple_screens ||
                $exam->detect_inactivity ||
                $exam->block_keys_and_copy)
            <div id="warning-bar" class="hidden bg-yellow-500 text-white py-2 px-6 text-center">
                <i class="fas fa-exclamation-triangle mr-2"></i>
                <span id="warning-message"></span>
            </div>
        @endif

        <!-- Connection Banner: ditampilkan saat sinkronisasi waktu dengan server gagal -->
        <div id="connection-banner" class="hidden bg-red-600 text-white py-2 px-6 text-center">
            <i class="fas fa-wifi mr-2"></i>
            <span id="connection-message">{{ __('Connection problem, retrying...') }}</span>
        </div>

        <!-- Overlay DIJEDA (OPSI C): ujian dijeda karena pelanggaran berat -->
        <div id="paused-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-gray-900/75 px-4">
            <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl">
                <div class="flex items-center gap-3">
                    <span class="flex h-11 w-11 items-center justify-center rounded-full bg-red-100 text-red-600">
                        <i class="fas fa-pause text-lg"></i>
                    </span>
                    <div>
                        <h2 class="text-lg font-bold text-gray-900">Ujian Dijeda</h2>
                        <p class="text-xs text-gray-500">Sisa waktu Anda berhenti sementara.</p>
                    </div>
                </div>
                <div class="mt-4 rounded-lg bg-red-50 p-3 text-sm text-red-800">
                    <p><span class="font-semibold">Pelanggaran:</span> <span id="paused-reason">-</span></p>
                    <p class="mt-1"><span class="font-semibold">Jumlah:</span> <span id="paused-count">0/0</span></p>
                </div>
                <p class="mt-4 text-sm text-gray-700">
                    Hubungi guru atau admin untuk membuka blokir. Sisa waktu Anda
                    <span id="paused-remaining" class="font-semibold">--:--</span> dan akan dilanjutkan dari titik ini.
                </p>
                <button type="button" id="paused-reload"
                    class="mt-4 inline-flex w-full items-center justify-center gap-2 rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700">
                    <i class="fas fa-rotate-right"></i> Muat Ulang
                </button>
            </div>
        </div>

        <!-- Main Content -->
        <div class="max-w-7xl mx-auto py-6 px-4 sm:px-6 lg:px-8">
            <div class="grid grid-cols-1 lg:grid-cols-4 gap-6">
                <!-- Questions Panel -->
                <div class="lg:col-span-3">
                    <div class="bg-white rounded-lg shadow-lg p-6">
                        @foreach ($questions as $index => $question)
                            <div class="question-container {{ $index === 0 ? '' : 'hidden' }}"
                                data-question-id="{{ $question->id }}" data-question-index="{{ $index }}">

                                <!-- Question Header -->
                                <div class="flex justify-between items-start mb-4">
                                    <div>
                                        <span
                                            class="text-sm text-gray-500">{{ __('Question :num of', ['num' => $index + 1]) }}
                                            {{ $questions->count() }}</span>
                                        <h3 class="text-lg font-semibold text-gray-900 mt-1 rich-content">
                                            {!! $question->question_text !!}
                                        </h3>
                                    </div>
                                    <span class="bg-blue-100 text-blue-800 text-sm font-medium px-3 py-1 rounded-full">
                                        {{ $question->points }} poin
                                    </span>
                                </div>

                                <!-- Question Image -->
                                @if ($question->question_image)
                                    <div class="mb-4">
                                        <img src="{{ Storage::url($question->question_image) }}" alt="Question Image"
                                            class="max-w-full h-auto rounded-lg">
                                    </div>
                                @endif

                                <!-- Answer Section -->
                                <div class="mt-6">
                                    @php
                                        $savedAnswer = $attempt->answers->firstWhere('question_id', $question->id);
                                    @endphp

                                    @if ($question->type === 'mcq_single')
                                        <!-- MCQ Single Answer -->
                                        <div class="space-y-3">
                                            @php
                                                $options = $question->options ?? [];
                                                if ($exam->shuffle_options) {
                                                    shuffle($options);
                                                }
                                            @endphp
                                            @foreach ($options as $optIndex => $option)
                                                @php
                                                    // Handle both string and array format
                                                    if (is_array($option)) {
                                                        $optionValue =
                                                            $option['text'] ?? ($option['id'] ?? json_encode($option));
                                                        $optionId = $option['id'] ?? $optionValue;
                                                    } else {
                                                        $optionValue = $option;
                                                        $optionId = $option;
                                                    }
                                                    // Label huruf mengikuti id opsi asli agar konsisten
                                                    // dengan value (yang dikirim ke server), termasuk saat
                                                    // shuffle_options aktif. Fallback ke chr() untuk data lama.
                                                    $optionLabel =
                                                        is_array($option) && isset($option['id'])
                                                            ? (string) $option['id']
                                                            : chr(65 + (int) $optIndex);
                                                @endphp
                                                <label
                                                    class="flex items-start p-4 border-2 rounded-lg cursor-pointer hover:bg-blue-50 transition {{ $savedAnswer && $savedAnswer->answer == $optionId ? 'border-blue-500 bg-blue-50' : 'border-gray-200' }}">
                                                    <input type="radio" name="question_{{ $question->id }}"
                                                        value="{{ $optionId }}"
                                                        {{ $savedAnswer && $savedAnswer->answer == $optionId ? 'checked' : '' }}
                                                        class="mt-1 mr-3" onchange="saveAnswer({{ $question->id }})">
                                                    <span class="text-gray-900">{{ $optionLabel }}.
                                                        {{ $optionValue }}</span>
                                                </label>
                                            @endforeach
                                        </div>
                                    @elseif ($question->type === 'mcq_multiple')
                                        <!-- MCQ Multiple Answers -->
                                        <div class="space-y-3">
                                            @php
                                                $savedAnswers = $savedAnswer
                                                    ? (is_array($savedAnswer->answer)
                                                        ? $savedAnswer->answer
                                                        : json_decode($savedAnswer->answer, true))
                                                    : [];
                                                $savedAnswers = $savedAnswers ?? [];
                                                $options = $question->options ?? [];
                                                if ($exam->shuffle_options) {
                                                    shuffle($options);
                                                }
                                            @endphp
                                            @foreach ($options as $optIndex => $option)
                                                @php
                                                    // Handle both string and array format
                                                    if (is_array($option)) {
                                                        $optionValue =
                                                            $option['text'] ?? ($option['id'] ?? json_encode($option));
                                                        $optionId = $option['id'] ?? $optionValue;
                                                    } else {
                                                        $optionValue = $option;
                                                        $optionId = $option;
                                                    }
                                                    // Label huruf mengikuti id opsi asli (konsisten dengan value).
                                                    $optionLabel =
                                                        is_array($option) && isset($option['id'])
                                                            ? (string) $option['id']
                                                            : chr(65 + (int) $optIndex);
                                                @endphp
                                                <label
                                                    class="flex items-start p-4 border-2 rounded-lg cursor-pointer hover:bg-blue-50 transition {{ in_array($optionId, $savedAnswers ?? []) ? 'border-blue-500 bg-blue-50' : 'border-gray-200' }}">
                                                    <input type="checkbox" name="question_{{ $question->id }}[]"
                                                        value="{{ $optionId }}"
                                                        {{ in_array($optionId, $savedAnswers ?? []) ? 'checked' : '' }}
                                                        class="mt-1 mr-3" onchange="saveAnswer({{ $question->id }})">
                                                    <span class="text-gray-900">{{ $optionLabel }}.
                                                        {{ $optionValue }}</span>
                                                </label>
                                            @endforeach
                                        </div>
                                    @elseif ($question->type === 'matching')
                                        <!-- Matching Question -->
                                        <div class="space-y-3">
                                            @php
                                                $savedMatches = $savedAnswer
                                                    ? (is_array($savedAnswer->answer)
                                                        ? $savedAnswer->answer
                                                        : json_decode($savedAnswer->answer, true))
                                                    : [];
                                                $savedMatches = $savedMatches ?? [];
                                                $pairs = $question->pairs ?? [];
                                                $rightOptions = collect($pairs)->pluck('right')->shuffle()->values();
                                            @endphp
                                            @foreach ($pairs as $pairIndex => $pair)
                                                <div class="flex items-center gap-4 p-3 bg-gray-50 rounded-lg">
                                                    <div class="flex-1">
                                                        <span
                                                            class="font-medium text-gray-900">{{ $pair['left'] }}</span>
                                                    </div>
                                                    <i class="fas fa-arrow-right text-gray-400"></i>
                                                    <div class="flex-1">
                                                        <select
                                                            name="question_{{ $question->id }}[{{ $pairIndex }}]"
                                                            class="w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500"
                                                            onchange="saveAnswer({{ $question->id }})">
                                                            <option value="">Pilih jawaban...</option>
                                                            @foreach ($rightOptions as $rightOpt)
                                                                <option value="{{ $rightOpt }}"
                                                                    {{ isset($savedMatches[$pairIndex]) && $savedMatches[$pairIndex] == $rightOpt ? 'selected' : '' }}>
                                                                    {{ $rightOpt }}
                                                                </option>
                                                            @endforeach
                                                        </select>
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>
                                    @elseif ($question->type === 'essay')
                                        <!-- Essay Question -->
                                        <div>
                                            <textarea name="question_{{ $question->id }}" rows="8"
                                                class="w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500"
                                                placeholder="Tuliskan jawaban Anda di sini..." onchange="saveAnswer({{ $question->id }})">{{ $savedAnswer ? $savedAnswer->answer : '' }}</textarea>
                                        </div>
                                    @endif
                                </div>

                                <!-- Navigation Buttons -->
                                <div class="flex justify-between mt-8 pt-6 border-t">
                                    <button type="button" onclick="previousQuestion()"
                                        class="inline-flex items-center gap-2 px-6 py-2.5 bg-gray-600 hover:bg-gray-700 text-white rounded-lg font-semibold shadow-sm transition {{ $index === 0 ? 'invisible' : '' }}">
                                        <i class="fas fa-arrow-left"></i>Sebelumnya
                                    </button>

                                    @if ($index < $questions->count() - 1)
                                        <button type="button" onclick="nextQuestion()"
                                            class="inline-flex items-center gap-2 px-6 py-2.5 bg-blue-600 hover:bg-blue-700 text-white rounded-lg font-semibold shadow-sm transition">
                                            Selanjutnya<i class="fas fa-arrow-right"></i>
                                        </button>
                                    @else
                                        <button type="button" onclick="confirmSubmit()"
                                            class="inline-flex items-center gap-2 px-6 py-2.5 bg-green-600 hover:bg-green-700 text-white rounded-lg font-semibold shadow-sm transition">
                                            <i class="fas fa-check"></i>Selesai & Kumpulkan
                                        </button>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>

                <!-- Question Navigation Sidebar -->
                <div class="lg:col-span-1">
                    <div class="bg-white rounded-lg shadow-md border border-gray-200 p-4 sticky top-4">
                        <h3 class="font-bold text-gray-900 mb-4 flex items-center gap-2">
                            <i class="fas fa-th text-indigo-600"></i>{{ __('Question Navigation') }}
                        </h3>
                        <div class="grid grid-cols-5 gap-2">
                            @foreach ($questions as $index => $question)
                                @php
                                    // ✅ FIX: baris Answer selalu ada (placeholder), jadi
                                    // status terjawab ditentukan oleh isi jawaban.
                                    $answerRow = $attempt->answers->firstWhere('question_id', $question->id);
                                    $isAnswered = $answerRow ? $isAnswerFilled($answerRow->answer) : false;
                                @endphp
                                <button type="button" onclick="goToQuestion({{ $index }})"
                                    class="nav-btn aspect-square rounded-lg font-semibold transition focus:outline-none focus:ring-2 focus:ring-slate-400 {{ $isAnswered ? 'bg-slate-700 text-white hover:bg-slate-800' : 'bg-gray-200 text-gray-700 hover:bg-gray-300' }} {{ $index === 0 ? 'ring-2 ring-blue-500' : '' }}"
                                    data-question-index="{{ $index }}"
                                    data-answered="{{ $isAnswered ? '1' : '0' }}">
                                    {{ $index + 1 }}
                                </button>
                            @endforeach
                        </div>

                        <div class="mt-6 pt-4 border-t space-y-2 text-sm">
                            <div class="flex items-center justify-between">
                                <span class="text-gray-600">
                                    <i class="fas fa-check-circle text-slate-700 mr-1"></i>Terjawab:
                                </span>
                                <span class="font-semibold text-slate-700" id="answered-count">
                                    {{ $initialAnsweredCount }}/{{ $questions->count() }}
                                </span>
                            </div>
                        </div>

                        <button type="button" onclick="confirmSubmit()"
                            class="w-full mt-6 inline-flex items-center justify-center gap-2 px-4 py-3 bg-green-600 hover:bg-green-700 text-white rounded-lg font-semibold shadow-sm transition">
                            <i class="fas fa-check"></i>{{ __('Submit Exam') }}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Hidden Form for Submission -->
    <form id="submit-form" action="{{ route(auth()->user()->getRolePrefix() . '.exams.submit', $attempt) }}"
        method="POST" class="hidden">
        @csrf
    </form>

    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        // Configuration
        const rolePrefix = '{{ auth()->user()->getRolePrefix() }}';
        const attemptId = {{ $attempt->id }};
        const examDuration = {{ $exam->duration_minutes }};
        const requireFullscreen = {{ $exam->require_fullscreen ? 'true' : 'false' }};
        const detectTabSwitch = {{ $exam->detect_tab_switch ? 'true' : 'false' }};
        const maxTabSwitches = {{ $exam->max_tab_switches ?? 999 }};
        const detectWindowBlur = {{ $exam->detect_window_blur ? 'true' : 'false' }};
        const maxWindowBlurs = {{ $exam->max_window_blurs ?? 999 }};
        const detectMultipleScreens = {{ $exam->detect_multiple_screens ? 'true' : 'false' }};
        const detectInactivity = {{ $exam->detect_inactivity ? 'true' : 'false' }};
        const maxInactivityMinutes = {{ $exam->max_inactivity_minutes ?? 999 }};
        const blockKeysAndCopy = {{ $exam->block_keys_and_copy ? 'true' : 'false' }};
        const totalQuestions = {{ $questions->count() }};
        let answeredCount = {{ $initialAnsweredCount }};
        const answeredCountEl = document.getElementById('answered-count');
        let tabSwitchCount = {{ $attempt->tab_switches }};
        let windowBlurCount = {{ $attempt->window_blurs }};
        let multipleScreenCount = {{ $attempt->multiple_screen_detections }};
        let inactivityCount = {{ $attempt->inactivity_triggers }};
        let currentQuestionIndex = 0;
        // timeRemaining hanya untuk diagnosis/fallback; sumber utama = deadline.
        let timeRemaining = 0;
        let timerInterval = null;
        let timerSyncRetryDelay = 3000;
        let timerSyncRetryTimer = null;

        // ✅ Auto-finish berbasis DEADLINE (timestamp target) agar akurat walau
        // tab background / setTimeout di-throttle oleh browser.
        let examDeadlineAt = null;
        let resyncInterval = null;
        let isSubmitting = false;
        let autoSubmitTriggered = false;

        // ===== OPSI C: state anti-cheat (banner + pause) =====
        // Payload awal dari server: {type: {label, count, threshold, action}}
        const antiCheatCounters = @json($antiCheatCounters);
        window.__attemptPaused = false;
        let pausedRedirectTimer = null;
        let lastViolationCheckAt = 0;

        /**
         * Tampilkan banner pelanggaran berdasarkan respons endpoint tracking.
         * Respons seragam: {type,count,threshold,remaining,action,paused}.
         */
        function updateViolationBanner(data) {
            if (!data || !data.type) {
                return;
            }

            const meta = antiCheatCounters[data.type] || {};
            const label = data.label || meta.label || 'Pelanggaran';
            const count = Number(data.count ?? 0);
            // Bila server tidak mengirim threshold/remaining, pakai nilai awal.
            let threshold = data.threshold !== undefined && data.threshold !== null ?
                Number(data.threshold) :
                Number(meta.threshold ?? 0);
            let remaining = data.remaining !== undefined && data.remaining !== null ?
                Number(data.remaining) :
                Math.max(0, threshold - count);

            // Selalu segarkan payload agar panggilan berikutnya akurat.
            antiCheatCounters[data.type] = Object.assign({}, meta, {
                label: label,
                count: count,
                threshold: threshold,
                action: data.action || meta.action || 'warning'
            });

            if (count <= 0 || threshold <= 0) {
                return;
            }

            const banner = document.getElementById('violation-banner');
            if (!banner) {
                return;
            }

            const countEl = document.getElementById('violation-count');
            const labelEl = document.getElementById('violation-label');
            const hintEl = document.getElementById('violation-hint');
            const isPauseAction = (data.action || meta.action) === 'pause_block';

            if (labelEl) {
                labelEl.textContent = label;
            }
            if (countEl) {
                countEl.textContent = count + '/' + threshold;
            }
            if (hintEl) {
                if (remaining <= 0) {
                    hintEl.textContent = isPauseAction ? 'Ujian dijeda karena pelanggaran.' :
                        'Batas pelanggaran tercapai — tercatat sebagai peringatan.';
                } else {
                    hintEl.textContent = 'Peringatan ' + count + '/' + threshold + ' — ' + remaining +
                        '× lagi ujian ' + (isPauseAction ? 'dijeda.' : 'tercatat sebagai peringatan.');
                }
            }

            banner.classList.remove('hidden', 'bg-gray-50', 'text-gray-600', 'border-gray-200',
                'bg-amber-100', 'text-amber-800', 'border-amber-200',
                'bg-red-100', 'text-red-800', 'border-red-200');

            if (remaining <= 0) {
                banner.classList.add('bg-red-100', 'text-red-800', 'border-red-200');
            } else if (remaining <= 1) {
                banner.classList.add('bg-amber-100', 'text-amber-800', 'border-amber-200');
            } else {
                banner.classList.add('bg-amber-50', 'text-amber-700', 'border-amber-200');
            }
            banner.classList.remove('hidden');

            // ✅ Sinkronkan counter lokal untuk label traceback lama.
            if (data.type === 'tab_switch') {
                tabSwitchCount = count;
            } else if (data.type === 'window_blur') {
                windowBlurCount = count;
            } else if (data.type === 'multiple_screen') {
                multipleScreenCount = count;
            } else if (data.type === 'inactivity') {
                inactivityCount = count;
            }
        }

        /** Tampilkan banner dari payload awal server (saat halaman dimuat). */
        function renderInitialViolationBanner() {
            Object.keys(antiCheatCounters).forEach(function(key) {
                const meta = antiCheatCounters[key] || {};
                if (Number(meta.count || 0) > 0) {
                    updateViolationBanner(Object.assign({
                        type: key
                    }, meta));
                }
            });
        }

        /**
         * OPSI C: attempt dijeda → hentikan timer, tampilkan overlay DIJEDA,
         * lalu arahkan ke halaman blocked. TIDAK pernah auto-submit.
         */
        function handleAttemptPaused(data) {
            window.__attemptPaused = true;
            clearInterval(timerInterval);
            timerInterval = null;
            if (resyncInterval) {
                clearInterval(resyncInterval);
                resyncInterval = null;
            }

            const type = data && data.type ? data.type : null;
            const meta = (type && antiCheatCounters[type]) || {};
            const label = (data && data.label) || meta.label || 'Pelanggaran anti-cheat';
            const count = Number((data && data.count) ?? meta.count ?? 0);
            const threshold = Number((data && data.threshold) ?? meta.threshold ?? 0);
            const remaining = Number((data && data.seconds_remaining) ?? (data && data
                .timeRemaining) ?? computeRemainingSeconds());

            const displayEl = document.getElementById('timer-display');
            if (displayEl) {
                displayEl.textContent = 'DIJEDA';
            }
            const timerLabel = document.querySelector('#timer + p, #timer ~ p');
            if (timerLabel) {
                timerLabel.textContent = 'Ujian dijeda';
            }

            const reasonEl = document.getElementById('paused-reason');
            if (reasonEl) {
                reasonEl.textContent = label;
            }
            const countEl = document.getElementById('paused-count');
            if (countEl) {
                countEl.textContent = threshold > 0 ? count + '/' + threshold : String(count);
            }
            const remainingEl = document.getElementById('paused-remaining');
            if (remainingEl) {
                remainingEl.textContent = formatDuration(Math.max(0, remaining));
            }

            const modal = document.getElementById('paused-modal');
            if (modal) {
                modal.classList.remove('hidden');
                modal.classList.add('flex');
            }

            const blockedUrl = data && data.blocked_url ? data.blocked_url : null;
            if (blockedUrl) {
                if (pausedRedirectTimer) {
                    clearTimeout(pausedRedirectTimer);
                }
                pausedRedirectTimer = setTimeout(function() {
                    window.location.href = blockedUrl;
                }, 1500);
            }
        }
        const RESYNC_INTERVAL_MS = 45000; // resync waktu ke server tiap 45 detik
        const examDurationSeconds = examDuration * 60;
        const initialElapsedSeconds = {{ $initialElapsedSeconds }};
        const pageLoadedAt = Date.now();

        // ✅ FIX: bila CDN SweetAlert2 gagal dimuat, jangan biarkan script
        // berhenti (ReferenceError) — timer & auto-finish harus tetap jalan.
        if (!window.Swal) {
            let lastFallbackAlertAt = 0;
            window.Swal = {
                fire: function(options) {
                    const opts = typeof options === 'string' ? {
                        title: options
                    } : (options || {});
                    const message = [opts.title, opts.text].filter(Boolean).join('\n\n');

                    if (opts.showCancelButton) {
                        const confirmed = window.confirm(message);
                        return Promise.resolve({
                            isConfirmed: confirmed,
                            isDismissed: !confirmed
                        });
                    }

                    // Dialog ber-timer (mis. auto-submit) → jangan menahan.
                    if (opts.timer) {
                        return Promise.resolve({
                            isConfirmed: true,
                            isDismissed: false
                        });
                    }

                    // Feedback non-blocking berulang dibatasi 3 detik sekali.
                    const now = Date.now();
                    if (message && now - lastFallbackAlertAt > 3000) {
                        lastFallbackAlertAt = now;
                        window.alert(message);
                    }
                    return Promise.resolve({
                        isConfirmed: true,
                        isDismissed: false
                    });
                }
            };
        }

        // Status HTTP yang berarti request TIDAK tercatat di server (limiter / sesi).
        // Pada kondisi ini counter lokal tidak boleh dinaikkan dan auto-submit
        // tidak boleh dipicu dari sisi klien.
        function isUntrackedStatus(status) {
            return status === 429 || status === 419;
        }

        // Banner koneksi (jangan auto-submit hanya karena gagal sinkronisasi)
        function showConnectionBanner(message) {
            const banner = document.getElementById('connection-banner');
            const text = document.getElementById('connection-message');
            if (banner && text) {
                if (message) {
                    text.textContent = message;
                }
                banner.classList.remove('hidden');
            }
        }

        function hideConnectionBanner() {
            const banner = document.getElementById('connection-banner');
            if (banner) {
                banner.classList.add('hidden');
            }
            timerSyncRetryDelay = 3000;
        }

        function scheduleTimerSyncRetry() {
            if (timerSyncRetryTimer) {
                clearTimeout(timerSyncRetryTimer);
            }
            timerSyncRetryTimer = setTimeout(initTimer, timerSyncRetryDelay);
            timerSyncRetryDelay = Math.min(timerSyncRetryDelay * 2, 30000);
        }

        // Sisa detik dihitung dari deadline → tahan terhadap throttling tab.
        function computeRemainingSeconds() {
            if (examDeadlineAt !== null) {
                return Math.max(0, Math.ceil((examDeadlineAt - Date.now()) / 1000));
            }
            return Math.max(0, Math.floor(timeRemaining));
        }

        // Formatter: mm:ss atau hh:mm:ss bila > 60 menit.
        function formatDuration(totalSeconds) {
            const safe = Math.max(0, Math.floor(Number(totalSeconds) || 0));
            const hours = Math.floor(safe / 3600);
            const minutes = Math.floor((safe % 3600) / 60);
            const seconds = safe % 60;
            if (hours > 0) {
                return `${hours}:${minutes.toString().padStart(2, '0')}:${seconds.toString().padStart(2, '0')}`;
            }
            return `${minutes}:${seconds.toString().padStart(2, '0')}`;
        }

        // Sinkronkan deadline lokal dari nilai detik milik server.
        function applyServerRemaining(serverValue) {
            const seconds = Math.max(0, Math.floor(Number(serverValue) || 0));
            timeRemaining = seconds;
            examDeadlineAt = Date.now() + seconds * 1000;
            updateTimerDisplay();
        }

        // Ekstrak sisa detik dari respons server; null bila bentuk tak dikenali.
        function extractRemainingSeconds(data) {
            if (!data || typeof data !== 'object') {
                return null;
            }
            const raw = data.seconds_remaining ?? data.timeRemaining;
            if (raw === undefined || raw === null || raw === '') {
                return null;
            }
            const parsed = Number(raw);
            return Number.isFinite(parsed) ? Math.max(0, Math.floor(parsed)) : null;
        }

        function updateTimerDisplay() {
            const remaining = computeRemainingSeconds();
            const displayEl = document.getElementById('timer-display');
            if (displayEl) {
                displayEl.textContent = formatDuration(remaining);
            }

            // ✅ FIX: reset class warna lama sebelum menambah yang baru,
            // agar status "hampir habis" tidak tertinggal setelah resync.
            const timerEl = document.getElementById('timer');
            if (timerEl) {
                timerEl.classList.remove('text-red-400', 'text-yellow-300');
                if (remaining <= 60) {
                    timerEl.classList.add('text-red-400');
                } else if (remaining <= 300) {
                    timerEl.classList.add('text-yellow-300');
                }
            }
        }

        function fetchTimeRemaining() {
            return fetch(`/${rolePrefix}/attempts/${attemptId}/time-remaining`, {
                    headers: {
                        'Accept': 'application/json'
                    },
                    cache: 'no-store'
                })
                .then(res => {
                    if (!res.ok) {
                        throw new Error('Failed to fetch remaining time (HTTP ' + res.status + ')');
                    }
                    return res.json();
                });
        }

        // Initialize timer
        // ✅ FIX: Bila fetch gagal (network/500), tampilkan banner lalu retry.
        // Bila deadline lokal sudah diketahui, ticker tetap berjalan sehingga
        // saat waktu habis tetap terjadi submit (server memvalidasi ulang).
        function initTimer() {
            fetchTimeRemaining()
                .then(data => {
                    if (isSubmitting) {
                        return;
                    }
                    if (!data) {
                        throw new Error('Empty time response');
                    }

                    // OPSI C: attempt dijeda → tampilkan overlay & redirect.
                    if (data.paused === true) {
                        handleAttemptPaused(data);
                        return;
                    }

                    // Attempt tidak valid / sudah selesai di tab lain → ikuti server
                    if (data.success === false) {
                        if (data.redirect_url) {
                            window.location.href = data.redirect_url;
                            return;
                        }
                        throw new Error('Invalid time response');
                    }

                    if (data.seconds_remaining === undefined && data.timeRemaining === undefined) {
                        throw new Error('Invalid time data');
                    }

                    const serverValue = Number(data.seconds_remaining ?? data.timeRemaining ?? 0);

                    // Auto-submit HANYA saat server mengonfirmasi waktu habis
                    if (data.isTimeUp || serverValue <= 0) {
                        clearInterval(timerInterval);
                        timerInterval = null;
                        autoSubmit('Waktu habis!');
                        return;
                    }

                    hideConnectionBanner();
                    applyServerRemaining(serverValue);
                    startTimer();
                })
                .catch(error => {
                    console.error('Timer fetch error:', error);
                    showConnectionBanner('Koneksi bermasalah, mencoba ulang...');

                    // Bila deadline lokal sudah lewat dan server tak bisa dihubungi,
                    // jangan diam: submit (server tetap memvalidasi hasTimeExpired).
                    if (examDeadlineAt !== null && computeRemainingSeconds() <= 0) {
                        autoSubmit('Waktu habis!');
                        return;
                    }

                    // Fallback: hitung sisa dari started_at (server-side, saat render)
                    // + waktu berjalan di klien. Tidak menambah waktu ekstra dan
                    // bebas dari selisih jam perangkat.
                    if (examDeadlineAt === null) {
                        const elapsed = initialElapsedSeconds + (Date.now() - pageLoadedAt) / 1000;
                        const fallbackRemaining = Math.max(0, examDurationSeconds - elapsed);
                        applyServerRemaining(fallbackRemaining);
                        startTimer();

                        if (fallbackRemaining <= 0) {
                            verifyTimeUpAndSubmit('Waktu habis!');
                            return;
                        }
                    }

                    scheduleTimerSyncRetry();
                });
        }

        // Resync berkala: menyesuaikan deadline dengan server (tab background,
        // clock drift, dsb). Gagal resync tidak menghentikan hitung mundur.
        function resyncTimer() {
            if (isSubmitting) {
                return;
            }

            fetchTimeRemaining()
                .then(data => {
                    if (isSubmitting || !data) {
                        return;
                    }
                    // OPSI C: jangan hitung ulang waktu saat dijeda.
                    if (data.paused === true) {
                        handleAttemptPaused(data);
                        return;
                    }
                    if (data.success === false) {
                        if (data.redirect_url) {
                            window.location.href = data.redirect_url;
                            return;
                        }
                        throw new Error('Invalid resync response');
                    }

                    const serverValue = Number(data.seconds_remaining ?? data.timeRemaining ?? 0);
                    if (data.isTimeUp || serverValue <= 0) {
                        clearInterval(timerInterval);
                        timerInterval = null;
                        verifyTimeUpAndSubmit('Waktu habis!');
                        return;
                    }

                    hideConnectionBanner();
                    applyServerRemaining(serverValue);
                    startTimer();
                })
                .catch(error => {
                    console.error('Timer resync error:', error);
                    if (computeRemainingSeconds() <= 0) {
                        // Deadline lokal lewat → submit, jangan menunggu koneksi.
                        autoSubmit('Waktu habis!');
                    }
                });
        }

        // Verifikasi ke server sebelum auto-submit saat deadline lokal habis
        function verifyTimeUpAndSubmit(message) {
            fetchTimeRemaining()
                .then(data => {
                    if (data && data.success === false) {
                        if (data.redirect_url) {
                            window.location.href = data.redirect_url;
                            return;
                        }
                        throw new Error('Invalid verification response');
                    }

                    const serverValue = extractRemainingSeconds(data);
                    if (serverValue === null) {
                        throw new Error('Invalid verification data');
                    }

                    if (data.isTimeUp === true || serverValue <= 0) {
                        autoSubmit(message || 'Waktu habis!');
                        return;
                    }

                    // Server masih punya waktu → sinkronkan & lanjutkan
                    hideConnectionBanner();
                    applyServerRemaining(serverValue);
                    startTimer();
                })
                .catch(error => {
                    console.error('Time verification error:', error);
                    showConnectionBanner('Koneksi bermasalah, mencoba ulang...');

                    // ✅ FIX: Jangan hanya banner+retry. Bila deadline lokal sudah
                    // lewat, submit langsung; jika belum, jadwalkan retry singkat.
                    if (computeRemainingSeconds() <= 0) {
                        autoSubmit(message || 'Waktu habis!');
                        return;
                    }

                    scheduleTimerSyncRetry();
                    startTimer();
                });
        }

        function startTimer() {
            if (timerInterval || isSubmitting || window.__attemptPaused) {
                return;
            }

            // Resync berkala agar deadline tidak melenceng dari server.
            if (!resyncInterval) {
                resyncInterval = setInterval(resyncTimer, RESYNC_INTERVAL_MS);
            }

            timerInterval = setInterval(() => {
                const remaining = computeRemainingSeconds();
                timeRemaining = remaining;
                updateTimerDisplay();

                if (remaining <= 0) {
                    clearInterval(timerInterval);
                    timerInterval = null;
                    // ✅ FIX: Jangan langsung submit; wajib konfirmasi server.
                    verifyTimeUpAndSubmit('Waktu habis!');
                }
            }, 1000);
        }

        // Question navigation
        function goToQuestion(index) {
            document.querySelectorAll('.question-container').forEach(q => q.classList.add('hidden'));
            document.querySelectorAll('.nav-btn').forEach(btn => btn.classList.remove('ring-2', 'ring-blue-500'));

            document.querySelector(`[data-question-index="${index}"]`).classList.remove('hidden');
            document.querySelector(`.nav-btn[data-question-index="${index}"]`).classList.add('ring-2',
                'ring-blue-500');
            currentQuestionIndex = index;

            window.scrollTo({
                top: 0,
                behavior: 'smooth'
            });
        }

        function nextQuestion() {
            if (currentQuestionIndex < {{ $questions->count() - 1 }}) {
                goToQuestion(currentQuestionIndex + 1);
            }
        }

        function previousQuestion() {
            if (currentQuestionIndex > 0) {
                goToQuestion(currentQuestionIndex - 1);
            }
        }

        // ✅ FIX: status "terjawab" di klien mengikuti logika server/Blade
        // (nilai benar-benar terisi), bukan sekadar keberadaan baris Answer.
        const NAV_ANSWERED_CLASSES = ['bg-slate-700', 'text-white', 'hover:bg-slate-800'];
        const NAV_UNANSWERED_CLASSES = ['bg-gray-200', 'text-gray-700', 'hover:bg-gray-300'];

        function isFilledAnswer(value) {
            if (value === undefined || value === null) {
                return false;
            }
            if (typeof value === 'string') {
                return value.trim() !== '';
            }
            if (Array.isArray(value)) {
                return value.some(item => isFilledAnswer(item));
            }
            if (typeof value === 'object') {
                return Object.values(value).some(item => isFilledAnswer(item));
            }
            return true;
        }

        // Save answer
        function saveAnswer(questionId) {
            const container = document.querySelector(`[data-question-id="${questionId}"]`);
            let answerData;

            // Get answer based on question type
            const radioInput = container.querySelector(`input[name="question_${questionId}"]:checked`);
            const checkboxes = container.querySelectorAll(`input[name="question_${questionId}[]"]:checked`);
            const selects = container.querySelectorAll(`select[name^="question_${questionId}"]`);
            const textarea = container.querySelector(`textarea[name="question_${questionId}"]`);

            if (radioInput) {
                answerData = radioInput.value;
            } else if (checkboxes.length > 0) {
                answerData = Array.from(checkboxes).map(cb => cb.value);
            } else if (selects.length > 0) {
                answerData = {};
                selects.forEach((select, index) => {
                    if (select.value) answerData[index] = select.value;
                });
            } else if (textarea) {
                answerData = textarea.value;
            }

            if (answerData === undefined) {
                answerData = null;
            }

            const questionIndex = parseInt(container.dataset.questionIndex, 10);

            fetch(`/${rolePrefix}/attempts/${attemptId}/save-answer`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                    },
                    body: JSON.stringify({
                        question_id: questionId,
                        answer: answerData
                    })
                })
                .then(res => {
                    if (!res.ok) {
                        return res.text().then(text => {
                            throw new Error(text || 'Failed to save answer');
                        });
                    }
                    return res.json();
                })
                .then(data => {
                    if (!data.success) {
                        if (data.timeUp) {
                            autoSubmit(data.message || 'Waktu habis!');
                        } else if (data.message) {
                            showWarning(data.message);
                        }
                        return;
                    }

                    const navBtn = document.querySelector(`.nav-btn[data-question-index="${questionIndex}"]`);
                    const wasAnswered = navBtn ? navBtn.dataset.answered === '1' : false;
                    const nowAnswered = isFilledAnswer(answerData);

                    if (navBtn) {
                        // Hapus SEMUA class state agar tidak ada class ganda/tersisa,
                        // lalu pasang hanya state yang berlaku (gelap = terjawab).
                        navBtn.classList.remove(...NAV_ANSWERED_CLASSES, ...NAV_UNANSWERED_CLASSES);
                        navBtn.classList.add(...(nowAnswered ? NAV_ANSWERED_CLASSES : NAV_UNANSWERED_CLASSES));
                        navBtn.dataset.answered = nowAnswered ? '1' : '0';
                    }

                    if (typeof data.answered_count !== 'undefined') {
                        answeredCount = data.answered_count;
                    } else if (wasAnswered !== nowAnswered) {
                        // Fallback bila server tidak mengirim answered_count.
                        answeredCount = Math.max(0, Math.min(totalQuestions,
                            answeredCount + (nowAnswered ? 1 : -1)));
                    }

                    if (answeredCountEl) {
                        answeredCountEl.textContent = `${answeredCount}/${totalQuestions}`;
                    }
                })
                .catch(error => {
                    console.error('Failed to save answer', error);
                    showWarning('Gagal menyimpan jawaban. Pastikan koneksi stabil lalu coba lagi.');
                });
        }

        // Submit exam
        function confirmSubmit() {
            if (isSubmitting) {
                return;
            }

            const unanswered = totalQuestions - answeredCount;

            let message = '{{ __('Are you sure you want to submit the exam?') }}';
            if (unanswered > 0) {
                message += ` Masih ada ${unanswered} soal yang belum dijawab.`;
            }

            // Swal bisa gagal dimuat (CDN offline) → fallback ke confirm().
            if (!window.Swal) {
                if (window.confirm(message)) {
                    submitExam();
                }
                return;
            }

            Swal.fire({
                title: '{{ __('Submit Exam?') }}',
                text: message,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#10b981',
                cancelButtonColor: '#6b7280',
                confirmButtonText: 'Ya, Kumpulkan',
                cancelButtonText: 'Batal'
            }).then((result) => {
                if (result.isConfirmed) {
                    submitExam();
                }
            });
        }

        function stopTimers() {
            if (timerInterval) {
                clearInterval(timerInterval);
                timerInterval = null;
            }
            if (resyncInterval) {
                clearInterval(resyncInterval);
                resyncInterval = null;
            }
            if (timerSyncRetryTimer) {
                clearTimeout(timerSyncRetryTimer);
                timerSyncRetryTimer = null;
            }
        }

        // ✅ FIX: guard double-submit — submit hanya sekali.
        function submitExam() {
            if (isSubmitting) {
                return;
            }
            isSubmitting = true;
            stopTimers();

            const form = document.getElementById('submit-form');
            if (form) {
                form.submit();
            } else {
                // Last resort: jangan diam bila form tidak ditemukan.
                window.location.reload();
            }
        }

        // ✅ FIX: auto-submit TIDAK boleh bergantung pada SweetAlert.
        // Swal dipakai bila tersedia; selalu ada fallback submit via setTimeout.
        function autoSubmit(reason) {
            // OPSI C: attempt yang dijeda TIDAK boleh di-submit.
            if (window.__attemptPaused) {
                return;
            }
            if (isSubmitting || autoSubmitTriggered) {
                return;
            }
            autoSubmitTriggered = true;
            stopTimers();

            // Pengaman: submit apa pun yang terjadi setelah 3 detik.
            setTimeout(submitExam, 3000);

            if (window.Swal) {
                try {
                    Swal.fire({
                        title: reason,
                        text: '{{ __('The exam will be submitted automatically.') }}',
                        icon: 'info',
                        timer: 3000,
                        showConfirmButton: false,
                        allowOutsideClick: false
                    }).then(() => {
                        submitExam();
                    }).catch(() => {
                        submitExam();
                    });
                } catch (e) {
                    console.error('Swal failed, submitting directly:', e);
                    submitExam();
                }
            } else {
                submitExam();
            }
        }

        // Anti-cheat: Fullscreen
        const isFullscreenSupported = !!(
            document.documentElement.requestFullscreen ||
            document.documentElement.webkitRequestFullscreen ||
            document.documentElement.msRequestFullscreen
        );

        if (requireFullscreen && isFullscreenSupported) {
            function requestFullscreen() {
                const elem = document.documentElement;
                if (elem.requestFullscreen) {
                    return elem.requestFullscreen();
                } else if (elem.webkitRequestFullscreen) {
                    return elem.webkitRequestFullscreen();
                } else if (elem.msRequestFullscreen) {
                    return elem.msRequestFullscreen();
                }
                return Promise.reject(new Error('Fullscreen API is not supported'));
            }

            function promptFullscreen(message = 'Klik tombol untuk mengaktifkan mode layar penuh.') {
                Swal.fire({
                    title: 'Mode Layar Penuh Diperlukan',
                    text: message,
                    icon: 'info',
                    confirmButtonText: 'Aktifkan',
                    allowOutsideClick: false
                }).then(() => {
                    requestFullscreen().catch(() => {
                        showWarning(
                            'Browser menolak mode layar penuh. Klik tombol di atas untuk mencoba lagi.');
                        setTimeout(() => promptFullscreen('Klik tombol untuk mencoba lagi.'), 500);
                    });
                });
            }

            const handleFullscreenExit = () => {
                if (document.fullscreenElement || document.webkitFullscreenElement || document.msFullscreenElement) {
                    return;
                }

                showWarning('Mode layar penuh dimatikan! Harap aktifkan kembali.');
                fetch(`/${rolePrefix}/attempts/${attemptId}/track-fullscreen-exit`, {
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                        }
                    })
                    .then(res => res.ok ? res.json() : null)
                    .then(data => {
                        if (data) {
                            updateViolationBanner(data);
                        }
                    })
                    .catch(err => console.error('Error tracking fullscreen exit:', err));
                promptFullscreen('Aktifkan kembali mode layar penuh untuk melanjutkan ujian.');
            };

            promptFullscreen();
            document.addEventListener('fullscreenchange', handleFullscreenExit);
            document.addEventListener('webkitfullscreenchange', handleFullscreenExit);
            document.addEventListener('msfullscreenchange', handleFullscreenExit);
        } else if (requireFullscreen && !isFullscreenSupported) {
            showWarning(
                'Mode layar penuh diwajibkan, namun tidak didukung oleh perangkat/browser Anda. Harap kerjakan dengan jujur.'
            );
        }

        // Anti-cheat: Tab switching
        // ✅ FIX: counter lokal HANYA naik saat server mengonfirmasi pencatatan.
        // Pada 429/419/5xx/network error: TIDAK menaikkan counter dan TIDAK
        // memanggil autoSubmit() — auto-submit hanya lewat data.autoSubmitted.
        if (detectTabSwitch) {
            document.addEventListener('visibilitychange', () => {
                if (!document.hidden) {
                    return;
                }

                fetch(`/${rolePrefix}/attempts/${attemptId}/track-tab-switch`, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                        }
                    })
                    .then(res => {
                        if (isUntrackedStatus(res.status)) {
                            console.warn('Tab switch tidak tercatat (HTTP ' + res.status + ')');
                            return null;
                        }
                        if (!res.ok) {
                            throw new Error('Failed to track tab switch');
                        }
                        return res.json();
                    })
                    .then(data => {
                        if (!data) {
                            return;
                        }
                        // OPSI C: server menentukan action (warning|paused|submitted).
                        if (data.paused) {
                            updateViolationBanner(data);
                            handleAttemptPaused(data);
                            return;
                        }
                        if (typeof data.count !== 'undefined') {
                            tabSwitchCount = Number(data.count);
                        }
                        updateViolationBanner(data);
                        showWarning(
                            `Peringatan! Jangan keluar dari halaman ujian. (${tabSwitchCount}/${maxTabSwitches})`
                        );
                    })
                    .catch(err => {
                        console.error('Error tracking tab switch:', err);
                        // Jangan naikkan counter & jangan auto-submit saat gagal.
                    });
            });
        }

        // Anti-cheat: Window focus loss (Window Blur)
        // ✅ FIX: filter blur internal + debounce agar blur+tab-switch tidak
        // dihitung ganda di sisi klien. Counter lokal hanya naik saat server
        // mengonfirmasi; auto-submit hanya lewat data.autoSubmitted.
        if (detectWindowBlur) {
            const WINDOW_BLUR_DEBOUNCE_MS = 1500;
            let lastWindowBlurReportAt = 0;

            window.addEventListener('blur', event => {
                // Abaikan blur internal bila target masih berada di dokumen.
                if (event && event.relatedTarget && document.contains(event.relatedTarget)) {
                    return;
                }

                // Beri jeda singkat lalu pastikan dokumen benar-benar kehilangan fokus.
                setTimeout(() => {
                    if (document.hasFocus()) {
                        return;
                    }

                    const now = Date.now();
                    if (now - lastWindowBlurReportAt < WINDOW_BLUR_DEBOUNCE_MS) {
                        return;
                    }
                    lastWindowBlurReportAt = now;

                    fetch(`/${rolePrefix}/attempts/${attemptId}/track-window-blur`, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')
                                    .content
                            }
                        })
                        .then(res => {
                            if (isUntrackedStatus(res.status)) {
                                console.warn('Window blur tidak tercatat (HTTP ' + res.status + ')');
                                return null;
                            }
                            if (!res.ok) {
                                throw new Error('Failed to track window blur');
                            }
                            return res.json();
                        })
                        .then(data => {
                            if (!data) {
                                return;
                            }
                            if (data.paused) {
                                updateViolationBanner(data);
                                handleAttemptPaused(data);
                                return;
                            }
                            if (typeof data.count !== 'undefined') {
                                windowBlurCount = Number(data.count);
                            }
                            updateViolationBanner(data);
                            showWarning(
                                `Peringatan! Jangan keluar dari jendela aplikasi ujian. (${windowBlurCount}/${maxWindowBlurs})`
                            );
                        })
                        .catch(err => {
                            console.error('Error tracking window blur:', err);
                            // Jangan naikkan counter & jangan auto-submit saat gagal.
                        });
                }, 150);
            });
        }

        // Anti-cheat: Multiple Screens / Dual Monitors
        if (detectMultipleScreens) {
            const checkMultipleScreens = () => {
                if (window.screen && window.screen.isExtended) {
                    reportMultipleScreens();
                }
            };

            // Check using modern window.screen.isExtended (if supported)
            if (window.screen && typeof window.screen.isExtended !== 'undefined') {
                checkMultipleScreens();
                window.screen.addEventListener('change', checkMultipleScreens);
            }
        }

        function reportMultipleScreens() {
            fetch(`/${rolePrefix}/attempts/${attemptId}/track-multiple-screen`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                    }
                })
                .then(res => {
                    if (!res.ok) {
                        throw new Error('Failed to track multiple screens');
                    }
                    return res.json();
                })
                .then(data => {
                    if (!data) {
                        return;
                    }
                    if (data.paused) {
                        updateViolationBanner(data);
                        handleAttemptPaused(data);
                        return;
                    }
                    if (typeof data.count !== 'undefined') {
                        multipleScreenCount = Number(data.count);
                    }
                    updateViolationBanner(data);
                    showWarning('Peringatan! Penggunaan layar ganda / monitor tambahan terdeteksi.');
                })
                .catch(err => {
                    console.error('Error tracking multiple screens:', err);
                    showWarning('Peringatan! Penggunaan layar ganda / monitor tambahan terdeteksi.');
                });
        }

        // Anti-cheat: User Inactivity
        if (detectInactivity) {
            let inactivityTimeout;
            const inactivityMs = maxInactivityMinutes * 60 * 1000;

            const resetInactivityTimer = () => {
                clearTimeout(inactivityTimeout);
                inactivityTimeout = setTimeout(triggerInactivityViolation, inactivityMs);
            };

            // Support touch start and touch move for mobile compatibility
            const activityEvents = ['mousemove', 'mousedown', 'keypress', 'scroll', 'touchstart', 'touchmove', 'click'];
            activityEvents.forEach(evt => {
                document.addEventListener(evt, resetInactivityTimer, {
                    passive: true
                });
            });

            resetInactivityTimer();
        }

        function triggerInactivityViolation() {
            fetch(`/${rolePrefix}/attempts/${attemptId}/track-inactivity`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                    }
                })
                .then(res => {
                    if (!res.ok) {
                        throw new Error('Failed to track inactivity');
                    }
                    return res.json();
                })
                .then(data => {
                    if (!data) {
                        return;
                    }
                    if (data.paused) {
                        updateViolationBanner(data);
                        handleAttemptPaused(data);
                        return;
                    }
                    if (typeof data.count !== 'undefined') {
                        inactivityCount = Number(data.count);
                    }
                    updateViolationBanner(data);
                    showWarning('Peringatan! Tidak ada aktivitas terdeteksi dalam beberapa menit terakhir.');
                })
                .catch(err => {
                    console.error('Error tracking inactivity:', err);
                    showWarning('Peringatan! Tidak ada aktivitas terdeteksi dalam beberapa menit terakhir.');
                });
        }

        // Anti-cheat: Inspect element, copy-paste, and click blocks
        if (blockKeysAndCopy) {
            const style = document.createElement('style');
            style.innerHTML = `
                body {
                    -webkit-user-select: none;
                    -moz-user-select: none;
                    -ms-user-select: none;
                    user-select: none;
                }
            `;
            document.head.appendChild(style);

            document.addEventListener('contextmenu', e => {
                e.preventDefault();
                reportKeyBlock('Klik kanan diblokir');
            });

            document.addEventListener('copy', e => {
                e.preventDefault();
                reportKeyBlock('Menyalin teks diblokir');
            });

            document.addEventListener('cut', e => {
                e.preventDefault();
                reportKeyBlock('Memotong teks diblokir');
            });

            document.addEventListener('paste', e => {
                e.preventDefault();
                reportKeyBlock('Menempel teks diblokir');
            });

            document.addEventListener('selectstart', e => {
                e.preventDefault();
            });

            document.addEventListener('keydown', e => {
                const isMac = navigator.platform.toUpperCase().indexOf('MAC') >= 0;
                const cmdOrCtrl = isMac ? e.metaKey : e.ctrlKey;
                const shift = e.shiftKey;

                if (e.keyCode === 123 || e.key === 'F12') {
                    e.preventDefault();
                    reportKeyBlock('Inspect Element (F12) diblokir');
                } else if (cmdOrCtrl && shift && (e.key === 'i' || e.key === 'I' || e.keyCode === 73)) {
                    e.preventDefault();
                    reportKeyBlock('Inspect Element (Ctrl+Shift+I) diblokir');
                } else if (cmdOrCtrl && shift && (e.key === 'j' || e.key === 'J' || e.keyCode === 74)) {
                    e.preventDefault();
                    reportKeyBlock('Console (Ctrl+Shift+J) diblokir');
                } else if (cmdOrCtrl && shift && (e.key === 'c' || e.key === 'C' || e.keyCode === 67)) {
                    e.preventDefault();
                    reportKeyBlock('Inspect Element selector (Ctrl+Shift+C) diblokir');
                } else if (cmdOrCtrl && (e.key === 'u' || e.key === 'U' || e.keyCode === 85)) {
                    e.preventDefault();
                    reportKeyBlock('View Source (Ctrl+U) diblokir');
                } else if (cmdOrCtrl && (e.key === 's' || e.key === 'S' || e.keyCode === 83)) {
                    e.preventDefault();
                    reportKeyBlock('Menyimpan halaman (Ctrl+S) diblokir');
                } else if (cmdOrCtrl && (e.key === 'p' || e.key === 'P' || e.keyCode === 80)) {
                    e.preventDefault();
                    reportKeyBlock('Mencetak halaman (Ctrl+P) diblokir');
                }
            });
        }

        // ✅ FIX: debounce per alasan (minimal 1000ms) agar penekanan berulang
        // tidak membanjiri endpoint. Request tidak pernah memicu autoSubmit().
        const KEY_BLOCK_DEBOUNCE_MS = 1000;
        const lastKeyBlockReportAt = {};

        function reportKeyBlock(reason) {
            const now = Date.now();
            if (now - (lastKeyBlockReportAt[reason] || 0) < KEY_BLOCK_DEBOUNCE_MS) {
                return;
            }
            lastKeyBlockReportAt[reason] = now;

            fetch(`/${rolePrefix}/attempts/${attemptId}/track-key-block`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                    },
                    body: JSON.stringify({
                        reason: reason
                    })
                })
                .then(res => {
                    if (isUntrackedStatus(res.status)) {
                        // Server sibuk / sesi kedaluwarsa: jangan tampilkan
                        // peringatan pelanggaran seolah-olah tercatat.
                        showWarning('Sistem sedang sibuk, aktivitas tidak tercatat.');
                        return null;
                    }
                    if (!res.ok) {
                        throw new Error('Failed to report key block (HTTP ' + res.status + ')');
                    }
                    return res.json().catch(() => ({}));
                })
                .then(data => {
                    if (!data) {
                        return;
                    }
                    updateViolationBanner(data);
                    showWarning(`Tindakan dilarang: ${reason}`);
                })
                .catch(err => {
                    console.error('Error reporting key block:', err);
                    // Network error: tidak menaikkan counter, tidak auto-submit.
                });
            // ⚠️ reportKeyBlock() tidak pernah memanggil autoSubmit().
        }

        function showWarning(message) {
            const warningBar = document.getElementById('warning-bar');
            const warningMessage = document.getElementById('warning-message');
            if (warningBar && warningMessage) {
                warningMessage.textContent = message;
                warningBar.classList.remove('hidden');
                setTimeout(() => {
                    warningBar.classList.add('hidden');
                }, 5000);
            }
        }

        // Saat tab kembali aktif, hitung ulang dari deadline & resync ke server.
        // setTimeout/setInterval di-throttle saat background, deadline tetap akurat.
        document.addEventListener('visibilitychange', () => {
            if (document.hidden || isSubmitting || window.__attemptPaused) {
                return;
            }

            // OPSI C: cek status pause ke server minimal 2 detik sekali.
            const now = Date.now();
            if (now - lastViolationCheckAt < 2000) {
                return;
            }
            lastViolationCheckAt = now;

            fetchTimeRemaining()
                .then(data => {
                    if (!data) {
                        return;
                    }
                    if (data.paused === true) {
                        handleAttemptPaused(data);
                        return;
                    }
                    if (data.success === false && data.redirect_url) {
                        window.location.href = data.redirect_url;
                        return;
                    }

                    timeRemaining = computeRemainingSeconds();
                    updateTimerDisplay();

                    if (timeRemaining <= 0) {
                        verifyTimeUpAndSubmit('Waktu habis!');
                        return;
                    }

                    // Selaraskan dengan server tanpa memblokir tampilan.
                    resyncTimer();
                })
                .catch(() => {
                    // Offline: jangan menghitung ulang; deadline lokal tetap jalan.
                    timeRemaining = computeRemainingSeconds();
                    updateTimerDisplay();
                    if (timeRemaining <= 0) {
                        verifyTimeUpAndSubmit('Waktu habis!');
                    }
                });
        });

        // Tombol Muat Ulang pada overlay DIJEDA.
        const pausedReloadBtn = document.getElementById('paused-reload');
        if (pausedReloadBtn) {
            pausedReloadBtn.addEventListener('click', function() {
                window.location.reload();
            });
        }

        // Initialize
        renderInitialViolationBanner();
        initTimer();
    </script>
</body>

</html>
