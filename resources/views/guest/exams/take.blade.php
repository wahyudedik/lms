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

<body class="font-sans antialiased bg-gray-100">
    <div id="exam-container" class="min-h-screen">
        <!-- Header -->
        <div class="bg-blue-600 text-white py-4 px-6 shadow-lg">
            <div class="max-w-7xl mx-auto flex justify-between items-center">
                <div>
                    <h1 class="text-xl font-bold">{{ $exam->title }}</h1>
                    <p class="text-sm text-blue-100">{{ $exam->course->title }}</p>
                </div>
                <div class="text-right">
                    <div class="text-2xl font-bold" id="timer">
                        <i class="fas fa-clock mr-2"></i>
                        <span id="timer-display">{{ $exam->duration_minutes }}:00</span>
                    </div>
                    <p class="text-xs text-blue-100">{{ __('Time remaining') }}</p>
                </div>
            </div>
        </div>

        <!-- Banner Pelanggaran Anti-Cheat (OPSI C) -->
        <div id="violation-banner" class="hidden border-b border-amber-200 py-2 px-6 text-center">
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

        <!-- Warning Bar (if anti-cheat active) -->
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

        <!-- Overlay DIJEDA (OPSI C): guest menunggu pengawas / ujian dihentikan -->
        <div id="paused-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-gray-900/75 px-4">
            <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl">
                <div class="flex items-center gap-3">
                    <span class="flex h-11 w-11 items-center justify-center rounded-full bg-red-100 text-red-600">
                        <i class="fas fa-pause text-lg"></i>
                    </span>
                    <div>
                        <h2 id="paused-title" class="text-lg font-bold text-gray-900">Ujian Dijeda</h2>
                        <p class="text-xs text-gray-500">Ujian Anda dihentikan sementara.</p>
                    </div>
                </div>
                <div class="mt-4 rounded-lg bg-red-50 p-3 text-sm text-red-800">
                    <p><span class="font-semibold">Pelanggaran:</span> <span id="paused-reason">-</span></p>
                    <p class="mt-1"><span class="font-semibold">Jumlah:</span> <span id="paused-count">0/0</span></p>
                </div>
                <p id="paused-instruction" class="mt-4 text-sm text-gray-700">
                    Ujian dihentikan karena pelanggaran berulang. Hubungi pengawas.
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
                                        <span class="text-sm text-gray-500">
                                            {{ __('Question :current of :total', ['current' => $index + 1, 'total' => $questions->count()]) }}
                                        </span>
                                        <h3 class="text-lg font-semibold text-gray-900 mt-1 rich-content">
                                            {!! $question->question_text !!}
                                        </h3>
                                    </div>
                                    <span class="bg-blue-100 text-blue-800 text-sm font-medium px-3 py-1 rounded-full">
                                        {{ trans_choice(__(':count point|:count points'), $question->points, ['count' => $question->points]) }}
                                    </span>
                                </div>

                                <!-- Question Image -->
                                @if ($question->question_image)
                                    <div class="mb-4">
                                        <img src="{{ Storage::url($question->question_image) }}"
                                            alt="{{ __('Question Image') }}" class="max-w-full h-auto rounded-lg">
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
                                                        $optionValue = $option['text'] ?? $option['id'] ?? json_encode($option);
                                                        $optionId = $option['id'] ?? $optionValue;
                                                    } else {
                                                        $optionValue = $option;
                                                        $optionId = $option;
                                                    }
                                                    // Label huruf mengikuti id opsi asli (konsisten dengan value).
                                                    $optionLabel = is_array($option) && isset($option['id'])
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
                                                $savedAnswers = $savedAnswer ? (is_array($savedAnswer->answer) ? $savedAnswer->answer : json_decode($savedAnswer->answer, true)) : [];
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
                                                        $optionValue = $option['text'] ?? $option['id'] ?? json_encode($option);
                                                        $optionId = $option['id'] ?? $optionValue;
                                                    } else {
                                                        $optionValue = $option;
                                                        $optionId = $option;
                                                    }
                                                    // Label huruf mengikuti id opsi asli (konsisten dengan value).
                                                    $optionLabel = is_array($option) && isset($option['id'])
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
                                                $savedMatches = $savedAnswer ? (is_array($savedAnswer->answer) ? $savedAnswer->answer : json_decode($savedAnswer->answer, true)) : [];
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
                                                        <select name="question_{{ $question->id }}[{{ $pairIndex }}]"
                                                            class="w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500"
                                                            onchange="saveAnswer({{ $question->id }})">
                                                            <option value="">{{ __('Select an answer...') }}</option>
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
                                                placeholder="{{ __('Write your answer here...') }}" onchange="saveAnswer({{ $question->id }})">{{ $savedAnswer ? $savedAnswer->answer : '' }}</textarea>
                                        </div>
                                    @endif
                                </div>

                                <!-- Navigation Buttons -->
                                <div class="flex justify-between mt-8 pt-6 border-t">
                                    <button type="button" onclick="previousQuestion()"
                                        class="px-6 py-2 bg-gray-500 text-white rounded-lg hover:bg-gray-600 {{ $index === 0 ? 'invisible' : '' }}">
                                        <i class="fas fa-arrow-left mr-2"></i>{{ __('Previous') }}
                                    </button>

                                    @if ($index < $questions->count() - 1)
                                        <button type="button" onclick="nextQuestion()"
                                            class="px-6 py-2 bg-blue-500 text-white rounded-lg hover:bg-blue-600">
                                            {{ __('Next') }}<i class="fas fa-arrow-right ml-2"></i>
                                        </button>
                                    @else
                                        <button type="button" onclick="confirmSubmit()"
                                            class="px-6 py-2 bg-green-500 text-white rounded-lg hover:bg-green-600">
                                            <i class="fas fa-check mr-2"></i>{{ __('Finish & Submit') }}
                                        </button>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>

                <!-- Question Navigation Sidebar -->
                <div class="lg:col-span-1">
                    <div class="bg-white rounded-lg shadow-lg p-4 sticky top-4">
                        <h3 class="font-semibold text-gray-900 mb-4">{{ __('Question Navigation') }}</h3>
                        <div class="grid grid-cols-5 gap-2">
                            @foreach ($questions as $index => $question)
                                @php
                                    $isAnswered = $attempt->answers->where('question_id', $question->id)->first();
                                @endphp
                                <button type="button" onclick="goToQuestion({{ $index }})"
                                    class="nav-btn aspect-square rounded-lg font-semibold transition {{ $isAnswered ? 'bg-green-500 text-white hover:bg-green-600' : 'bg-gray-200 text-gray-700 hover:bg-gray-300' }} {{ $index === 0 ? 'ring-2 ring-blue-500' : '' }}"
                                    data-question-index="{{ $index }}">
                                    {{ $index + 1 }}
                                </button>
                            @endforeach
                        </div>

                        <div class="mt-6 pt-4 border-t space-y-2 text-sm">
                            <div class="flex items-center justify-between">
                                <span class="text-gray-600">{{ __('Answered:') }}</span>
                                <span class="font-semibold text-green-600" id="answered-count">
                                    {{ $attempt->answers->count() }}/{{ $questions->count() }}
                                </span>
                            </div>
                        </div>

                        <button type="button" onclick="confirmSubmit()"
                            class="w-full mt-6 px-4 py-3 bg-green-500 text-white rounded-lg hover:bg-green-600 font-semibold">
                            <i class="fas fa-check mr-2"></i>{{ __('Submit Exam') }}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Hidden Form for Submission -->
    <form id="submit-form" action="{{ route('guest.exams.submit', $attempt) }}" method="POST" class="hidden">
        @csrf
    </form>

    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        // Configuration
        const attemptId = {{ $attempt->id }};
        const examDuration = {{ $exam->duration_minutes }};
        const requireFullscreen = {{ $exam->require_fullscreen ? 'true' : 'false' }};
        const detectTabSwitch = {{ $exam->detect_tab_switch ? 'true' : 'false' }};
        const maxTabSwitches = {{ $exam->max_tab_switches ?? 999 }};
        const detectWindowBlur = {{ $exam->detect_window_blur ? 'true' : 'false' }};
        const detectMultipleScreens = {{ $exam->detect_multiple_screens ? 'true' : 'false' }};
        const detectInactivity = {{ $exam->detect_inactivity ? 'true' : 'false' }};
        const maxInactivityMinutes = {{ $exam->max_inactivity_minutes ?? 999 }};
        const blockKeysAndCopy = {{ $exam->block_keys_and_copy ? 'true' : 'false' }};
        let tabSwitchCount = {{ $attempt->tab_switches }};
        let currentQuestionIndex = 0;
        let timeRemaining = 0;
        let timerInterval;

        // ===== OPSI C: state anti-cheat (banner + pause) =====
        const antiCheatCounters = {
            tab_switch: {
                label: 'Perpindahan tab',
                count: {{ (int) $attempt->tab_switches }},
                threshold: {{ $attempt->effectiveThreshold('tab_switch') }},
                action: 'pause_block'
            },
            window_blur: {
                label: 'Keluar jendela ujian',
                count: {{ (int) $attempt->window_blurs }},
                threshold: {{ $attempt->effectiveThreshold('window_blur') }},
                action: 'pause_block'
            },
            multiple_screen: {
                label: 'Layar ganda terdeteksi',
                count: {{ (int) $attempt->multiple_screen_detections }},
                threshold: {{ $attempt->effectiveThreshold('multiple_screen') }},
                action: 'pause_block'
            },
            inactivity: {
                label: 'Tidak ada aktivitas',
                count: {{ (int) $attempt->inactivity_triggers }},
                threshold: {{ $attempt->effectiveThreshold('inactivity') }},
                action: 'pause_block'
            },
            fullscreen_exit: {
                label: 'Keluar mode layar penuh',
                count: {{ (int) $attempt->fullscreen_exits }},
                threshold: {{ $attempt->effectiveThreshold('fullscreen_exit') }},
                action: 'warning'
            },
            key_block: {
                label: 'Shortcut/copy diblokir',
                count: {{ (int) $attempt->key_blocks }},
                threshold: {{ $attempt->effectiveThreshold('key_block') }},
                action: 'warning'
            }
        };
        window.__attemptPaused = false;

        function formatDuration(totalSeconds) {
            const safe = Math.max(0, Math.floor(Number(totalSeconds) || 0));
            const minutes = Math.floor(safe / 60);
            const seconds = safe % 60;
            return `${minutes}:${seconds.toString().padStart(2, '0')}`;
        }

        function updateViolationBanner(data) {
            if (!data || !data.type) {
                return;
            }

            const meta = antiCheatCounters[data.type] || {};
            const label = data.label || meta.label || 'Pelanggaran';
            const count = Number(data.count ?? 0);
            const threshold = Number(data.threshold ?? meta.threshold ?? 0);
            const remaining = Number(data.remaining ?? Math.max(0, threshold - count));
            const isPauseAction = (data.action || meta.action) === 'pause_block';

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
            const countEl = document.getElementById('violation-count');
            const labelEl = document.getElementById('violation-label');
            const hintEl = document.getElementById('violation-hint');
            if (!banner) {
                return;
            }

            if (labelEl) {
                labelEl.textContent = label;
            }
            if (countEl) {
                countEl.textContent = count + '/' + threshold;
            }
            if (hintEl) {
                hintEl.textContent = remaining <= 0 ?
                    (isPauseAction ? 'Ujian dijeda karena pelanggaran.' : 'Batas tercapai — dicatat sebagai peringatan.') :
                    'Peringatan ' + count + '/' + threshold + ' — ' + remaining + '× lagi ujian ' + (
                        isPauseAction ? 'dijeda.' : 'tercatat sebagai peringatan.');
            }

            banner.classList.remove('hidden', 'bg-amber-50', 'bg-amber-100', 'bg-red-100', 'text-amber-700',
                'text-amber-800', 'text-red-800', 'border-amber-200', 'border-red-200');
            if (remaining <= 0) {
                banner.classList.add('bg-red-100', 'text-red-800', 'border-red-200');
            } else if (remaining <= 1) {
                banner.classList.add('bg-amber-100', 'text-amber-800', 'border-amber-200');
            } else {
                banner.classList.add('bg-amber-50', 'text-amber-700', 'border-amber-200');
            }
            banner.classList.remove('hidden');

            if (data.type === 'tab_switch') {
                tabSwitchCount = count;
            }
        }

        /**
         * OPSI C: attempt guest dijeda / dihentikan.
         * - paused=true  → tampilkan instruksi menunggu pengawas (tanpa redirect).
         * - submitted    → tampilkan "Ujian dihentikan" lalu kembali ke review.
         */
        function handleAttemptPaused(data) {
            window.__attemptPaused = true;
            clearInterval(timerInterval);
            timerInterval = null;

            const type = data && data.type ? data.type : null;
            const meta = (type && antiCheatCounters[type]) || {};
            const label = (data && data.label) || meta.label || 'Pelanggaran anti-cheat';
            const count = Number((data && data.count) ?? meta.count ?? 0);
            const threshold = Number((data && data.threshold) ?? meta.threshold ?? 0);
            const submitted = data && (data.action === 'submitted' || data.auto_submitted === true ||
                data.status === 'submitted');

            const displayEl = document.getElementById('timer-display');
            if (displayEl) {
                displayEl.textContent = submitted ? 'DIHENTIKAN' : 'DIJEDA';
            }

            const titleEl = document.getElementById('paused-title');
            if (titleEl) {
                titleEl.textContent = submitted ? 'Ujian Dihentikan' : 'Ujian Dijeda';
            }
            const reasonEl = document.getElementById('paused-reason');
            if (reasonEl) {
                reasonEl.textContent = label;
            }
            const countEl = document.getElementById('paused-count');
            if (countEl) {
                countEl.textContent = threshold > 0 ? count + '/' + threshold : String(count);
            }
            const instructionEl = document.getElementById('paused-instruction');
            if (instructionEl) {
                instructionEl.textContent = submitted ?
                    'Ujian dihentikan karena pelanggaran berulang. Hubungi pengawas.' :
                    'Ujian dijeda. Hubungi pengawas untuk melanjutkan. Sisa waktu Anda tersimpan.';
            }

            const modal = document.getElementById('paused-modal');
            if (modal) {
                modal.classList.remove('hidden');
                modal.classList.add('flex');
            }

            if (submitted) {
                setTimeout(function() {
                    window.location.href = '{{ route('guest.exams.review', $attempt->id) }}';
                }, 2500);
            }
        }

        /**
         * Kirim pelanggaran ke endpoint guest yang BENAR + perbarui banner.
         * Respons: {type,count,threshold,remaining,action,paused,auto_submitted}
         */
        function reportViolation(type, opts) {
            const options = opts || {};
            return fetch(`/exam/attempt/${attemptId}/violation`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                    },
                    body: JSON.stringify({
                        type: type
                    })
                })
                .then(res => {
                    if (!res.ok) {
                        throw new Error('Violation request failed (HTTP ' + res.status + ')');
                    }
                    return res.json();
                })
                .then(data => {
                    if (!data) {
                        return null;
                    }
                    updateViolationBanner(data);
                    if (data.paused || data.auto_submitted || data.action === 'paused' || data.action ===
                        'submitted') {
                        handleAttemptPaused(data);
                    } else if (options.warning && data.message) {
                        showWarning(data.message);
                    }
                    return data;
                })
                .catch(err => {
                    console.error('Error reporting violation:', err);
                    return null;
                });
        }

        const i18n = {
            confirmSubmitTitle: @json(__('Submit Exam?')),
            confirmSubmitMessage: @json(__('Are you sure you want to submit the exam?')),
            confirmSubmitUnanswered: @json(__('There are :count unanswered questions.')),
            confirmYes: @json(__('Yes, Submit')),
            confirmCancel: @json(__('Cancel')),
            autoSubmitText: @json(__('Exam will be submitted automatically.')),
            timeUpTitle: @json(__('Time is up!')),
            tabLimitTitle: @json(__('Tab switch limit reached!')),
            warningTemplate: @json(__('Warning! Do not leave the exam page. (:current/:max)')),
            fullscreenWarning: @json(__('Fullscreen mode disabled! Please enable it again.'))
        };

        // Initialize timer
        // ✅ OPSI C: endpoint guest yang benar (bukan endpoint siswa).
        function initTimer() {
            fetch(`/exam/attempt/${attemptId}/time-remaining`, {
                    headers: {
                        'Accept': 'application/json'
                    },
                    cache: 'no-store'
                })
                .then(res => res.json())
                .then(data => {
                    if (data && data.paused === true) {
                        handleAttemptPaused(data);
                        return;
                    }
                    if (data && data.success === false && data.redirect_url) {
                        window.location.href = data.redirect_url;
                        return;
                    }
                    if (data && data.seconds_remaining !== undefined) {
                        timeRemaining = data.seconds_remaining;
                        startTimer();
                    } else {
                        console.error('Invalid time data:', data);
                        // Fallback: calculate from exam duration
                        timeRemaining = examDuration * 60;
                        startTimer();
                    }
                })
                .catch(error => {
                    console.error('Timer fetch error:', error);
                    // Fallback: use exam duration
                    timeRemaining = examDuration * 60;
                    startTimer();
                });
        }

        function startTimer() {
            if (window.__attemptPaused || timerInterval) {
                return;
            }
            timerInterval = setInterval(() => {
                if (timeRemaining <= 0) {
                    clearInterval(timerInterval);
                    autoSubmit(i18n.timeUpTitle);
                    return;
                }

                timeRemaining--;
                updateTimerDisplay();
            }, 1000);
        }

        function updateTimerDisplay() {
            const minutes = Math.floor(timeRemaining / 60);
            const seconds = timeRemaining % 60;
            document.getElementById('timer-display').textContent =
                `${minutes}:${seconds.toString().padStart(2, '0')}`;

            // Warning when time is running out
            if (timeRemaining <= 60) {
                document.getElementById('timer').classList.add('text-red-400');
            } else if (timeRemaining <= 300) {
                document.getElementById('timer').classList.add('text-yellow-300');
            }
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

            // Send to server
                fetch(`/exam/attempt/${attemptId}/answer`, {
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
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                        // Update navigation button
                        const navBtn = document.querySelector(
                            `.nav-btn[data-question-index="${currentQuestionIndex}"]`);
                        navBtn.classList.remove('bg-gray-200', 'text-gray-700');
                        navBtn.classList.add('bg-green-500', 'text-white');

                        // Update answered count
                        document.getElementById('answered-count').textContent =
                            `${data.answered_count}/${{{ $questions->count() }}}`;
                    }
                });
        }

        // Submit exam
        function confirmSubmit() {
            const answeredCount = {{ $attempt->answers->count() }};
            const totalQuestions = {{ $questions->count() }};
            const unanswered = totalQuestions - answeredCount;

            let message = i18n.confirmSubmitMessage;
            if (unanswered > 0) {
                message += ' ' + i18n.confirmSubmitUnanswered.replace(':count', unanswered);
            }

            Swal.fire({
                title: i18n.confirmSubmitTitle,
                text: message,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#10b981',
                cancelButtonColor: '#6b7280',
                confirmButtonText: i18n.confirmYes,
                cancelButtonText: i18n.confirmCancel
            }).then((result) => {
                if (result.isConfirmed) {
                    submitExam();
                }
            });
        }

        function submitExam() {
            clearInterval(timerInterval);
            document.getElementById('submit-form').submit();
        }

        function autoSubmit(reason) {
            // OPSI C: attempt yang dijeda/dihentikan tidak boleh submit ulang.
            if (window.__attemptPaused) {
                return;
            }
            Swal.fire({
                title: reason,
                text: i18n.autoSubmitText,
                icon: 'info',
                timer: 3000,
                showConfirmButton: false
            }).then(() => {
                submitExam();
            });
        }

        // Anti-cheat: Fullscreen
        if (requireFullscreen) {
            function requestFullscreen() {
                const elem = document.documentElement;
                if (elem.requestFullscreen) {
                    elem.requestFullscreen();
                } else if (elem.webkitRequestFullscreen) {
                    elem.webkitRequestFullscreen();
                } else if (elem.msRequestFullscreen) {
                    elem.msRequestFullscreen();
                }
            }

            requestFullscreen();

            document.addEventListener('fullscreenchange', () => {
                if (!document.fullscreenElement && !window.__attemptPaused) {
                    showWarning(i18n.fullscreenWarning);
                    // ✅ OPSI C: pakai endpoint violation guest yang benar.
                    reportViolation('fullscreen_exit');
                    requestFullscreen();
                }
            });
        }

        // Anti-cheat: Tab switching (pelanggaran BERAT → pause + blokir)
        if (detectTabSwitch) {
            document.addEventListener('visibilitychange', () => {
                if (!document.hidden || window.__attemptPaused) {
                    return;
                }

                // ✅ OPSI C: counter & keputusan sepenuhnya ditentukan server.
                reportViolation('tab_switch').then(data => {
                    if (!data || window.__attemptPaused) {
                        return;
                    }
                    const current = Number(data.count ?? tabSwitchCount);
                    if (data.action === 'warning') {
                        showWarning(i18n.warningTemplate.replace(':current', current)
                            .replace(':max', Number(data.threshold ?? maxTabSwitches)));
                    }
                });
            });
        }

        // Anti-cheat: Window blur (pelanggaran BERAT)
        if (detectWindowBlur) {
            const WINDOW_BLUR_DEBOUNCE_MS = 1500;
            let lastBlurAt = 0;

            window.addEventListener('blur', event => {
                if (event && event.relatedTarget && document.contains(event.relatedTarget)) {
                    return;
                }
                setTimeout(() => {
                    if (document.hasFocus() || window.__attemptPaused) {
                        return;
                    }
                    const now = Date.now();
                    if (now - lastBlurAt < WINDOW_BLUR_DEBOUNCE_MS) {
                        return;
                    }
                    lastBlurAt = now;
                    reportViolation('window_blur');
                }, 150);
            });
        }

        // Anti-cheat: Multiple screens / dual monitor (pelanggaran BERAT)
        if (detectMultipleScreens) {
            const checkMultipleScreens = () => {
                if (window.__attemptPaused) {
                    return;
                }
                if (window.screen && window.screen.isExtended) {
                    reportViolation('multiple_screen');
                }
            };
            if (window.screen && typeof window.screen.isExtended !== 'undefined') {
                checkMultipleScreens();
                window.screen.addEventListener('change', checkMultipleScreens);
            }
        }

        // Anti-cheat: Inactivity (pelanggaran BERAT)
        if (detectInactivity) {
            let inactivityTimeout;
            const inactivityMs = maxInactivityMinutes * 60 * 1000;
            const resetInactivityTimer = () => {
                clearTimeout(inactivityTimeout);
                inactivityTimeout = setTimeout(() => {
                    if (!window.__attemptPaused) {
                        reportViolation('inactivity');
                    }
                }, inactivityMs);
            };
            ['mousemove', 'mousedown', 'keypress', 'scroll', 'touchstart', 'touchmove', 'click'].forEach(evt => {
                document.addEventListener(evt, resetInactivityTimer, {
                    passive: true
                });
            });
            resetInactivityTimer();
        }

        // Anti-cheat: Shortcut/copy (pelanggaran RINGAN → peringatan saja)
        // ✅ OPSI C: kirim semua tipe pelanggaran ke endpoint violation.
        if (blockKeysAndCopy) {
            const KEY_BLOCK_DEBOUNCE_MS = 1000;
            let lastKeyBlockAt = 0;
            const reportKeyBlock = () => {
                const now = Date.now();
                if (now - lastKeyBlockAt < KEY_BLOCK_DEBOUNCE_MS || window.__attemptPaused) {
                    return;
                }
                lastKeyBlockAt = now;
                reportViolation('key_block', {
                    warning: true
                });
            };

            document.addEventListener('keydown', e => {
                const isMac = navigator.platform.toUpperCase().indexOf('MAC') >= 0;
                const cmdOrCtrl = isMac ? e.metaKey : e.ctrlKey;
                if (e.keyCode === 123 || e.key === 'F12' || (cmdOrCtrl && e.shiftKey && ['i', 'I', 'j', 'J', 'c',
                        'C'
                    ].includes(e.key)) || (cmdOrCtrl && ['u', 'U', 's', 'S', 'p', 'P'].includes(e.key))) {
                    e.preventDefault();
                    reportKeyBlock();
                }
            });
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

        // Prevent right-click and copy
        document.addEventListener('contextmenu', e => {
            e.preventDefault();
            if (blockKeysAndCopy) {
                reportViolation('key_block', {
                    warning: true
                });
            }
        });
        document.addEventListener('copy', e => {
            e.preventDefault();
            if (blockKeysAndCopy) {
                reportViolation('key_block', {
                    warning: true
                });
            }
        });

        // Tombol Muat Ulang pada overlay DIJEDA/DIHENTIKAN.
        const pausedReloadBtn = document.getElementById('paused-reload');
        if (pausedReloadBtn) {
            pausedReloadBtn.addEventListener('click', function() {
                window.location.reload();
            });
        }

        // Banner awal (bila counter pelanggaran sudah > 0 saat halaman dimuat).
        Object.keys(antiCheatCounters).forEach(function(key) {
            const meta = antiCheatCounters[key] || {};
            if (Number(meta.count || 0) > 0) {
                updateViolationBanner(Object.assign({
                    type: key
                }, meta));
            }
        });

        // Initialize
        initTimer();
    </script>
</body>

</html>

