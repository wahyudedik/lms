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
    $initialAnsweredCount = $attempt->answers
        ->filter(function ($answer) {
            $value = $answer->answer;
            if (is_null($value)) {
                return false;
            }
            if (is_string($value)) {
                return trim($value) !== '';
            }
            if (is_array($value)) {
                return collect($value)
                    ->filter(function ($item) {
                        if (is_array($item)) {
                            return collect($item)->filter(fn($v) => $v !== null && $v !== '')->isNotEmpty();
                        }
                        return $item !== null && $item !== '';
                    })
                    ->isNotEmpty();
            }
            return true;
        })
        ->count();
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
                        <span id="timer-display">{{ $exam->duration_minutes }}:00</span>
                    </div>
                    <p class="text-xs text-blue-100 mt-1">Waktu tersisa</p>
                </div>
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

        <!-- Connection Banner: ditampilkan saat sinkronisasi waktu dengan server gagal -->
        <div id="connection-banner" class="hidden bg-red-600 text-white py-2 px-6 text-center">
            <i class="fas fa-wifi mr-2"></i>
            <span id="connection-message">{{ __('Connection problem, retrying...') }}</span>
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
                                                @endphp
                                                <label
                                                    class="flex items-start p-4 border-2 rounded-lg cursor-pointer hover:bg-blue-50 transition {{ $savedAnswer && $savedAnswer->answer == $optionId ? 'border-blue-500 bg-blue-50' : 'border-gray-200' }}">
                                                    <input type="radio" name="question_{{ $question->id }}"
                                                        value="{{ $optionId }}"
                                                        {{ $savedAnswer && $savedAnswer->answer == $optionId ? 'checked' : '' }}
                                                        class="mt-1 mr-3" onchange="saveAnswer({{ $question->id }})">
                                                    <span class="text-gray-900">{{ chr(65 + $optIndex) }}.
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
                                                @endphp
                                                <label
                                                    class="flex items-start p-4 border-2 rounded-lg cursor-pointer hover:bg-blue-50 transition {{ in_array($optionId, $savedAnswers ?? []) ? 'border-blue-500 bg-blue-50' : 'border-gray-200' }}">
                                                    <input type="checkbox" name="question_{{ $question->id }}[]"
                                                        value="{{ $optionId }}"
                                                        {{ in_array($optionId, $savedAnswers ?? []) ? 'checked' : '' }}
                                                        class="mt-1 mr-3" onchange="saveAnswer({{ $question->id }})">
                                                    <span class="text-gray-900">{{ chr(65 + $optIndex) }}.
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
                                <span class="text-gray-600">
                                    <i class="fas fa-check-circle text-green-500 mr-1"></i>Terjawab:
                                </span>
                                <span class="font-semibold text-green-600" id="answered-count">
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
        let timeRemaining = 0;
        let timerInterval = null;
        let timerSyncRetryDelay = 3000;
        let timerSyncRetryTimer = null;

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

        // Initialize timer
        // ✅ FIX: Bila fetch gagal (network/500), JANGAN reset timer ke durasi
        // penuh dan JANGAN auto-submit. Tampilkan banner lalu retry berkala.
        function initTimer() {
            fetch(`/${rolePrefix}/attempts/${attemptId}/time-remaining`, {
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
                })
                .then(data => {
                    if (!data) {
                        throw new Error('Empty time response');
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
                    timeRemaining = serverValue;
                    updateTimerDisplay();
                    startTimer();
                })
                .catch(error => {
                    console.error('Timer fetch error:', error);
                    showConnectionBanner('Koneksi bermasalah, mencoba ulang...');
                    scheduleTimerSyncRetry();
                });
        }

        // Verifikasi ke server sebelum auto-submit saat timer lokal habis
        function verifyTimeUpAndSubmit(message) {
            fetch(`/${rolePrefix}/attempts/${attemptId}/time-remaining`, {
                    headers: {
                        'Accept': 'application/json'
                    },
                    cache: 'no-store'
                })
                .then(res => {
                    if (!res.ok) {
                        throw new Error('Failed to verify time (HTTP ' + res.status + ')');
                    }
                    return res.json();
                })
                .then(data => {
                    if (data && data.success === false) {
                        if (data.redirect_url) {
                            window.location.href = data.redirect_url;
                            return;
                        }
                        throw new Error('Invalid verification response');
                    }

                    const serverValue = Number(data.seconds_remaining ?? data.timeRemaining ?? 0);

                    if (data.isTimeUp || serverValue <= 0) {
                        autoSubmit(message || 'Waktu habis!');
                        return;
                    }

                    // Server masih punya waktu → sinkronkan & lanjutkan
                    hideConnectionBanner();
                    timeRemaining = serverValue;
                    updateTimerDisplay();
                    startTimer();
                })
                .catch(error => {
                    console.error('Time verification error:', error);
                    showConnectionBanner('Koneksi bermasalah, mencoba ulang...');
                    scheduleTimerSyncRetry();
                });
        }

        function startTimer() {
            if (timerInterval) {
                return;
            }

            timerInterval = setInterval(() => {
                if (timeRemaining <= 0) {
                    clearInterval(timerInterval);
                    timerInterval = null;
                    // ✅ FIX: Jangan langsung submit; wajib konfirmasi server.
                    verifyTimeUpAndSubmit('Waktu habis!');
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
                    if (navBtn) {
                        navBtn.classList.remove('bg-gray-200', 'text-gray-700');
                        navBtn.classList.add('bg-green-500', 'text-white');
                    }

                    if (typeof data.answered_count !== 'undefined') {
                        answeredCount = data.answered_count;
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
            const unanswered = totalQuestions - answeredCount;

            let message = '{{ __('Are you sure you want to submit the exam?') }}';
            if (unanswered > 0) {
                message += ` Masih ada ${unanswered} soal yang belum dijawab.`;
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

        function submitExam() {
            clearInterval(timerInterval);
            timerInterval = null;
            if (timerSyncRetryTimer) {
                clearTimeout(timerSyncRetryTimer);
                timerSyncRetryTimer = null;
            }
            document.getElementById('submit-form').submit();
        }

        function autoSubmit(reason) {
            Swal.fire({
                title: reason,
                text: '{{ __('The exam will be submitted automatically.') }}',
                icon: 'info',
                timer: 3000,
                showConfirmButton: false
            }).then(() => {
                submitExam();
            });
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
                }).catch(err => console.error('Error tracking fullscreen exit:', err));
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
                        if (data.autoSubmitted) {
                            autoSubmit('Batas perpindahan tab tercapai!');
                            return;
                        }

                        if (typeof data.tabSwitches !== 'undefined') {
                            tabSwitchCount = data.tabSwitches;
                        } else {
                            tabSwitchCount++;
                        }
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
                            if (data.autoSubmitted) {
                                autoSubmit('Batas keluar aplikasi tercapai!');
                                return;
                            }

                            if (typeof data.windowBlurs !== 'undefined') {
                                windowBlurCount = data.windowBlurs;
                            } else {
                                windowBlurCount++;
                            }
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
            multipleScreenCount++;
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
                    if (data.autoSubmitted) {
                        autoSubmit('Layar ganda terdeteksi!');
                    } else {
                        if (typeof data.multipleScreenDetections !== 'undefined') {
                            multipleScreenCount = data.multipleScreenDetections;
                        }
                        showWarning('Peringatan! Penggunaan layar ganda / monitor tambahan terdeteksi.');
                    }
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
            inactivityCount++;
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
                    if (data.autoSubmitted) {
                        autoSubmit('Anda tidak merespon ujian!');
                    } else {
                        if (typeof data.inactivityTriggers !== 'undefined') {
                            inactivityCount = data.inactivityTriggers;
                        }
                        showWarning('Peringatan! Tidak ada aktivitas terdeteksi dalam beberapa menit terakhir.');
                    }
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

        // Initialize
        initTimer();
    </script>
</body>

</html>
