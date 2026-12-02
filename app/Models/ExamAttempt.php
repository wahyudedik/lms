<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * @property int $id
 * @property int $exam_id
 * @property int|null $user_id
 * @property int $is_offline
 * @property bool $is_guest
 * @property string|null $guest_name
 * @property string|null $guest_email
 * @property string|null $guest_token
 * @property \Illuminate\Support\Carbon|null $started_at
 * @property \Illuminate\Support\Carbon|null $submitted_at
 * @property float|int|null $time_spent
 * @property numeric|null $score
 * @property int|null $correct_answers
 * @property int|null $total_questions
 * @property numeric|null $total_points_earned
 * @property numeric|null $total_points_possible
 * @property bool|null $passed
 * @property string $status
 * @property int $tab_switches
 * @property int $fullscreen_exits
 * @property array<array-key, mixed>|null $violations
 * @property array<array-key, mixed>|null $shuffled_question_ids
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Answer> $answers
 * @property-read int|null $answers_count
 * @property-read \App\Models\Exam $exam
 * @property-read string $formatted_time_spent
 * @property-read string $status_badge
 * @property-read \App\Models\User|null $user
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ExamAttempt newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ExamAttempt newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ExamAttempt query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ExamAttempt whereCorrectAnswers($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ExamAttempt whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ExamAttempt whereExamId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ExamAttempt whereFullscreenExits($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ExamAttempt whereGuestEmail($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ExamAttempt whereGuestName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ExamAttempt whereGuestToken($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ExamAttempt whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ExamAttempt whereIpAddress($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ExamAttempt whereIsGuest($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ExamAttempt whereIsOffline($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ExamAttempt wherePassed($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ExamAttempt whereScore($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ExamAttempt whereShuffledQuestionIds($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ExamAttempt whereStartedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ExamAttempt whereStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ExamAttempt whereSubmittedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ExamAttempt whereTabSwitches($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ExamAttempt whereTimeSpent($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ExamAttempt whereTotalPointsEarned($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ExamAttempt whereTotalPointsPossible($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ExamAttempt whereTotalQuestions($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ExamAttempt whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ExamAttempt whereUserAgent($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ExamAttempt whereUserId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ExamAttempt whereViolations($value)
 * @mixin \Eloquent
 */
class ExamAttempt extends Model
{
    use HasFactory;

    protected $fillable = [
        'exam_id',
        'user_id',
        'is_guest',
        'guest_name',
        'guest_email',
        'guest_token',
        'started_at',
        'submitted_at',
        'time_spent',
        'score',
        'total_points_earned',
        'total_points_possible',
        'passed',
        'status',
        'tab_switches',
        'fullscreen_exits',
        'window_blurs',
        'multiple_screen_detections',
        'inactivity_triggers',
        'key_blocks',
        'violations',
        'shuffled_question_ids',
        'ip_address',
        'user_agent',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'submitted_at' => 'datetime',
        'passed' => 'boolean',
        'is_guest' => 'boolean',
        'violations' => 'array',
        'shuffled_question_ids' => 'array',
        'time_spent' => 'float',
        'window_blurs' => 'integer',
        'multiple_screen_detections' => 'integer',
        'inactivity_triggers' => 'integer',
        'key_blocks' => 'integer',
    ];

    /**
     * Get the exam this attempt belongs to
     */
    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    /**
     * Get the user (student) who took this exam
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get all answers for this attempt
     */
    public function answers(): HasMany
    {
        return $this->hasMany(Answer::class, 'attempt_id');
    }

    /**
     * Order attempts alphabetically by the student name.
     *
     * Guests (user_id = null / empty users.name) fall back to guest_name so that
     * they are interleaved with registered students instead of being dropped.
     * The explicit select() is required after the join so that `users` columns do
     * not overwrite the attempt attributes (and created_at stays unambiguous).
     */
    public function scopeOrderByStudentName($query)
    {
        return $query
            ->leftJoin('users', 'users.id', '=', 'exam_attempts.user_id')
            ->select('exam_attempts.*')
            ->orderByRaw("LOWER(COALESCE(NULLIF(users.name, ''), exam_attempts.guest_name, '')) asc")
            ->orderByDesc('exam_attempts.submitted_at')
            ->orderBy('exam_attempts.id');
    }

    /**
     * Apply the exam-results column filters shared by the results tables and
     * the Excel/PDF exports.
     *
     * Supported keys (all optional, empty values are ignored):
     *  - exam_id   : required only for filter=best (scope of the best attempt).
     *  - name      : case-insensitive match on users.name OR guest_name.
     *  - result    : passed | failed | pending (passed = null).
     *  - min_score : score >= value.
     *  - max_score : score <= value.
     *  - from / to : submitted_at date range (inclusive days).
     *  - class_id  : restrict to a school class of the attempt's user.
     *  - filter    : all | best (best = highest-scoring attempt per user/guest).
     */
    public function scopeFilterResults($query, array $filters)
    {
        $name = trim((string) ($filters['name'] ?? ''));

        if ($name !== '') {
            $term = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower($name)) . '%';

            // Uses a subquery (instead of the users join) so the scope also works
            // on queries that were not ordered by student name.
            $query->where(function ($q) use ($term) {
                $q->whereIn('exam_attempts.user_id', function ($sub) use ($term) {
                    $sub->select('id')->from('users')->whereRaw('LOWER(name) LIKE ?', [$term]);
                })->orWhereRaw('LOWER(exam_attempts.guest_name) LIKE ?', [$term]);
            });
        }

        $result = $filters['result'] ?? null;
        if (in_array($result, ['passed', 'failed', 'pending'], true)) {
            if ($result === 'passed') {
                $query->where('exam_attempts.passed', true);
            } elseif ($result === 'failed') {
                $query->where('exam_attempts.passed', false);
            } else {
                $query->whereNull('exam_attempts.passed');
            }
        }

        if (isset($filters['min_score']) && is_numeric($filters['min_score'])) {
            $query->where('exam_attempts.score', '>=', (float) $filters['min_score']);
        }

        if (isset($filters['max_score']) && is_numeric($filters['max_score'])) {
            $query->where('exam_attempts.score', '<=', (float) $filters['max_score']);
        }

        $from = $filters['from'] ?? null;
        $to = $filters['to'] ?? null;

        if ($from && $to) {
            $query->whereBetween('exam_attempts.submitted_at', [$from . ' 00:00:00', $to . ' 23:59:59']);
        } elseif ($from) {
            $query->where('exam_attempts.submitted_at', '>=', $from . ' 00:00:00');
        } elseif ($to) {
            $query->where('exam_attempts.submitted_at', '<=', $to . ' 23:59:59');
        }

        if (!empty($filters['class_id'])) {
            $classId = $filters['class_id'];
            $query->whereHas('user', fn ($q) => $q->where('users.school_class_id', $classId));
        }

        if (($filters['filter'] ?? 'all') === 'best' && !empty($filters['exam_id'])) {
            $examId = $filters['exam_id'];
            $classId = $filters['class_id'] ?? null;

            $userBestQuery = static::where('exam_id', $examId)
                ->where('status', '!=', 'in_progress')
                ->whereNotNull('user_id');

            if (!empty($classId)) {
                $userBestQuery->whereHas('user', fn ($q) => $q->where('users.school_class_id', $classId));
            }

            $userBestIds = $userBestQuery
                ->select('id', 'user_id', 'score')
                ->get()
                ->groupBy('user_id')
                ->map(fn ($group) => $group->sortByDesc('score')->first()->id)
                ->values()
                ->toArray();

            $guestBestIds = [];
            if (empty($classId)) {
                $guestBestIds = static::where('exam_id', $examId)
                    ->where('status', '!=', 'in_progress')
                    ->whereNull('user_id')
                    ->select('id', 'guest_email', 'score')
                    ->get()
                    ->groupBy('guest_email')
                    ->map(fn ($group) => $group->sortByDesc('score')->first()->id)
                    ->values()
                    ->toArray();
            }

            $query->whereIn('exam_attempts.id', array_merge($userBestIds, $guestBestIds));
        }

        return $query;
    }

    /**
     * Start the exam attempt
     */
    public function start(): void
    {
        // ✅ FIX: Add null check for exam relationship
        if (!$this->exam) {
            throw new \Exception('Exam not found for this attempt.');
        }

        $this->started_at = now();
        $this->status = 'in_progress';
        $this->ip_address = request()->ip();
        $this->user_agent = request()->userAgent();

        // Shuffle questions if enabled
        if ($this->exam->shuffle_questions) {
            $questionIds = $this->exam->questions()->pluck('id')->shuffle()->toArray();
            $this->shuffled_question_ids = $questionIds;
        }

        $this->save();

        $this->createPlaceholderAnswers();
    }

    /**
     * Submit the exam attempt
     * ✅ FIX BUG #7 & #8: Use atomic update to prevent race condition and double submission
     */
    public function submit(): void
    {
        // Use atomic update to prevent double submission
        $updated = static::where('id', $this->id)
            ->where('status', 'in_progress')
            ->update([
                'submitted_at' => now(),
                'status' => 'submitted',
            ]);

        if (!$updated) {
            // Already submitted or not in progress
            return;
        }

        // Reload to get updated data
        $this->refresh();

        // Calculate time spent in seconds
        if ($this->started_at && $this->submitted_at) {
            $this->time_spent = $this->started_at->diffInSeconds($this->submitted_at);
            $this->save();
        }

        // Auto-grade if possible
        $this->autoGrade();
    }

    /**
     * Auto-grade the attempt (for MCQ, Matching, and auto-gradable Essay questions)
     */
    public function autoGrade(): void
    {
        // ✅ FIX: Add null check for exam relationship
        if (!$this->exam) {
            throw new \Exception('Exam not found for this attempt.');
        }

        $totalPointsEarned = 0;
        $totalPointsPossible = 0;
        $hasManualEssay = false;

        foreach ($this->answers as $answer) {
            // ✅ FIX: Add null check for question relationship
            $question = $answer->question;
            if (!$question) {
                continue; // Skip if question not found
            }

            $totalPointsPossible += $question->points;

            // Handle Essay questions
            if ($question->type === 'essay') {
                if ($question->needsManualGrading()) {
                    // Manual essay - skip auto-grading
                    $hasManualEssay = true;
                    continue;
                } else {
                    // Auto-grade essay (keyword or similarity)
                    $pointsEarned = $question->calculatePoints($answer->answer ?? '');
                    $isCorrect = $pointsEarned == $question->points;

                    $answer->update([
                        'is_correct' => $isCorrect,
                        'points_earned' => $pointsEarned,
                    ]);

                    $totalPointsEarned += $pointsEarned;
                    continue;
                }
            }

            // Auto-grade MCQ and Matching
            $isCorrect = $question->checkAnswer($answer->answer);
            $pointsEarned = $isCorrect ? $question->points : 0;

            $answer->update([
                'is_correct' => $isCorrect,
                'points_earned' => $pointsEarned,
            ]);

            $totalPointsEarned += $pointsEarned;
        }

        $this->total_points_earned = $totalPointsEarned;
        $this->total_points_possible = $totalPointsPossible;

        // ✅ FIX: Add division by zero check
        if ($totalPointsPossible > 0) {
            $this->score = ($totalPointsEarned / $totalPointsPossible) * 100;
            $this->passed = $this->score >= $this->exam->pass_score;
        } else {
            // No questions or all questions have 0 points
            $this->score = 0;
            $this->passed = false;
        }

        // If there are no manual essay questions, mark as graded
        if (!$hasManualEssay) {
            $this->status = 'graded';
        }

        $this->save();

        // Notify student if graded (not a guest attempt)
        if ($this->status === 'graded' && !$this->is_guest && $this->user) {
            $this->user->notify(new \App\Notifications\ExamGraded($this));
        }
    }

    /**
     * Ensure placeholder answers exist for each question.
     */
    protected function createPlaceholderAnswers(): void
    {
        if (!$this->exam) {
            return;
        }

        if ($this->answers()->exists()) {
            return;
        }

        $questions = $this->exam->questions;

        foreach ($questions as $question) {
            $answerData = [
                'attempt_id' => $this->id,
                'question_id' => $question->id,
                'answer' => null,
            ];

            if (
                $this->exam->shuffle_options
                && in_array($question->type, ['mcq_single', 'mcq_multiple'])
            ) {
                $answerData['shuffled_options'] = $question->getShuffledOptions();
            }

            Answer::create($answerData);
        }
    }

    /**
     * Finalize grading (after manual grading of essays)
     */
    public function finalizeGrading(): void
    {
        // Normalisasi NULL ke 0: points_earned bernilai null untuk soal non-essay
        // (belum dinilai / tidak dijawab) sehingga sum('points_earned') akan
        // mengabaikan baris tersebut dan menghasilkan skor yang terlalu kecil.
        $totalPointsEarned = $this->answers->sum(fn ($answer) => (float) ($answer->points_earned ?? 0));
        $totalPointsPossible = $this->answers->sum(function ($answer) {
            return $answer->question->points;
        });

        $this->total_points_earned = $totalPointsEarned;
        $this->total_points_possible = $totalPointsPossible;

        // ✅ FIX: Handle division by zero when no questions or all 0 points
        if ($totalPointsPossible > 0) {
            $this->score = ($totalPointsEarned / $totalPointsPossible) * 100;
            $this->passed = $this->score >= $this->exam->pass_score;
        } else {
            $this->score = 0;
            $this->passed = false;
        }

        $this->status = 'graded';
        $this->save();

        // Notify student that grading is complete
        if (!$this->is_guest && $this->user) {
            $this->user->notify(new \App\Notifications\ExamGraded($this));
        }
    }

    /**
     * Window (seconds) within which a tab switch and a window blur are treated
     * as ONE physical action. Alt-tab fires `visibilitychange` and `blur`
     * almost simultaneously; counting both doubled the violation counter and
     * auto-submitted exams after only two real switches.
     */
    protected const FOCUS_VIOLATION_DEDUP_SECONDS = 2;

    /**
     * Record tab switch violation
     * ✅ FIX BUG #7: Prevent race condition with atomic operations
     */
    public function recordTabSwitch(): bool
    {
        // Refresh to get latest status before checking
        $this->refresh();

        // Check if attempt is still in progress
        if ($this->status !== 'in_progress') {
            return false;
        }

        // ✅ FIX P1: skip when the same focus-loss action was just recorded
        // as a window blur (double-count guard).
        if ($this->isDuplicateFocusViolation()) {
            return false;
        }

        // ✅ FIX: Use atomic increment for tab_switches to prevent race condition
        $this->increment('tab_switches');

        // Refresh to get updated count, then append violation log
        $this->refresh();

        $violations = $this->violations ?? [];
        $violations[] = [
            'type' => 'tab_switch',
            'timestamp' => now()->toIso8601String(),
        ];
        $this->violations = $violations;
        $this->save();

        $autoSubmitted = false;

        // ✅ FIX P1: looser minimum threshold (5). Exams may still configure a
        // higher value, but a stored default of 3 must not end an exam after
        // two accidental alt-tabs.
        $maxTabSwitches = max(5, (int) ($this->exam->max_tab_switches ?? 5));

        // Auto-submit if max tab switches exceeded (use atomic submit)
        if (
            $this->exam->detect_tab_switch
            && $this->tab_switches >= $maxTabSwitches
            && $this->status === 'in_progress'
        ) {
            Log::warning('auto_submit', [
                'attempt_id' => $this->id,
                'trigger' => 'tab_switch',
                'count' => $this->tab_switches,
                'max' => $maxTabSwitches,
            ]);

            $this->submit(); // Submit uses atomic update, so it's safe
            // ✅ FIX: Ujian tetap diakhiri, tetapi akun TIDAK diblokir otomatis.
            // Pelanggaran hanya dicatat untuk ditinjau guru/admin.
            $this->recordCheatingIncident('tab_switch_threshold', 'Terdeteksi kecurangan ujian (tab switch berlebih)', [
                'max_tab_switches' => $maxTabSwitches,
            ]);
            $autoSubmitted = true;
        }

        return $autoSubmitted;
    }

    /**
     * Detect whether a tab_switch / window_blur violation was recorded less
     * than FOCUS_VIOLATION_DEDUP_SECONDS ago. Uses the persisted `violations`
     * JSON so it also works across PHP workers (no in-memory state needed).
     */
    protected function isDuplicateFocusViolation(): bool
    {
        $violations = $this->violations ?? [];

        for ($i = count($violations) - 1; $i >= 0; $i--) {
            $violation = $violations[$i] ?? [];
            $type = $violation['type'] ?? null;

            if (! in_array($type, ['tab_switch', 'window_blur'], true)) {
                continue;
            }

            $timestamp = $violation['timestamp'] ?? null;

            if (! is_string($timestamp) || $timestamp === '') {
                return false;
            }

            try {
                $lastAt = Carbon::parse($timestamp);
            } catch (\Throwable $e) {
                return false;
            }

            return abs(now()->diffInSeconds($lastAt)) < self::FOCUS_VIOLATION_DEDUP_SECONDS;
        }

        return false;
    }

    /**
     * Record fullscreen exit violation
     */
    public function recordFullscreenExit(): void
    {
        $this->increment('fullscreen_exits');

        $violations = $this->violations ?? [];
        $violations[] = [
            'type' => 'fullscreen_exit',
            'timestamp' => now()->toIso8601String(),
        ];

        $this->violations = $violations;
        $this->save();
    }

    /**
     * Record window blur violation
     */
    public function recordWindowBlur(): bool
    {
        $this->refresh();

        if ($this->status !== 'in_progress') {
            return false;
        }

        // ✅ FIX P1: do not count the blur event that immediately follows a
        // tab switch for the same action.
        if ($this->isDuplicateFocusViolation()) {
            return false;
        }

        $this->increment('window_blurs');
        $this->refresh();

        $violations = $this->violations ?? [];
        $violations[] = [
            'type' => 'window_blur',
            'reason' => 'Siswa membuka aplikasi luar / notifikasi',
            'timestamp' => now()->toIso8601String(),
        ];
        $this->violations = $violations;
        $this->save();

        $autoSubmitted = false;

        // ✅ FIX P1: minimum threshold of 5, honouring a higher exam setting.
        $maxWindowBlurs = max(5, (int) ($this->exam->max_window_blurs ?? 5));

        if (
            $this->exam->detect_window_blur
            && $this->window_blurs >= $maxWindowBlurs
            && $this->status === 'in_progress'
        ) {
            Log::warning('auto_submit', [
                'attempt_id' => $this->id,
                'trigger' => 'window_blur',
                'count' => $this->window_blurs,
                'max' => $maxWindowBlurs,
            ]);

            $this->submit();
            // ✅ FIX: Ujian tetap diakhiri, tetapi akun TIDAK diblokir otomatis.
            $this->recordCheatingIncident('window_blur_threshold', 'Terdeteksi kecurangan ujian (keluar aplikasi / window blur berlebih)', [
                'max_window_blurs' => $maxWindowBlurs,
            ]);
            $autoSubmitted = true;
        }

        return $autoSubmitted;
    }

    /**
     * Record multiple screens detection violation
     */
    public function recordMultipleScreenDetection(): bool
    {
        $this->refresh();

        if ($this->status !== 'in_progress') {
            return false;
        }

        $this->increment('multiple_screen_detections');
        $this->refresh();

        $violations = $this->violations ?? [];
        $violations[] = [
            'type' => 'multiple_screens',
            'reason' => 'Terdeteksi monitor tambahan aktif',
            'timestamp' => now()->toIso8601String(),
        ];
        $this->violations = $violations;
        $this->save();

        $autoSubmitted = false;

        // ✅ FIX: Jangan submit pada deteksi pertama. Butuh minimal 2 deteksi,
        // dapat dikonfigurasi via kolom exam atau setting global.
        $maxMultipleScreens = max(2, (int) ($this->exam->max_multiple_screens ?? Setting::get('max_multiple_screens', 2)));

        if (
            $this->exam->detect_multiple_screens
            && $this->multiple_screen_detections >= $maxMultipleScreens
            && $this->status === 'in_progress'
        ) {
            $this->submit();
            // ✅ FIX: Jangan blokir akun otomatis; cukup catat pelanggaran.
            $this->recordCheatingIncident('multiple_screens_detection', 'Terdeteksi kecurangan ujian (menggunakan layar ganda / multiple monitors)', [
                'max_multiple_screens' => $maxMultipleScreens,
            ]);
            $autoSubmitted = true;
        }

        return $autoSubmitted;
    }

    /**
     * Record inactivity violation
     */
    public function recordInactivity(): bool
    {
        $this->refresh();

        if ($this->status !== 'in_progress') {
            return false;
        }

        $this->increment('inactivity_triggers');
        $this->refresh();

        $violations = $this->violations ?? [];
        $violations[] = [
            'type' => 'inactivity',
            'reason' => 'Siswa diam / tidak melakukan aktivitas selama batas waktu',
            'timestamp' => now()->toIso8601String(),
        ];
        $this->violations = $violations;
        $this->save();

        $autoSubmitted = false;

        // ✅ FIX: Inaktivitas butuh minimal 2 deteksi berturut-turut (default
        // longgar), tidak submit pada deteksi pertama. Dapat dikonfigurasi.
        $maxInactivityTriggers = max(2, (int) Setting::get('max_inactivity_triggers', 2));

        if (
            $this->exam->detect_inactivity
            && $this->inactivity_triggers >= $maxInactivityTriggers
            && $this->status === 'in_progress'
        ) {
            $this->submit();
            // ✅ FIX: Jangan blokir akun otomatis; cukup catat pelanggaran.
            $this->recordCheatingIncident('inactivity_threshold', 'Terdeteksi kecurangan ujian (tidak merespon / inaktivitas berlebih)', [
                'max_inactivity_minutes' => $this->exam->max_inactivity_minutes,
                'max_inactivity_triggers' => $maxInactivityTriggers,
            ]);
            $autoSubmitted = true;
        }

        return $autoSubmitted;
    }

    /**
     * Record keyboard/right-click block violation
     */
    public function recordKeyBlock(): void
    {
        $this->refresh();

        if ($this->status !== 'in_progress') {
            return;
        }

        $this->increment('key_blocks');
        $this->refresh();

        $violations = $this->violations ?? [];
        $violations[] = [
            'type' => 'key_block',
            'reason' => 'Mencoba menekan shortcut keyboard yang dilarang, klik kanan, atau menyalin teks',
            'timestamp' => now()->toIso8601String(),
        ];
        $this->violations = $violations;
        $this->save();
    }

    /**
     * Record a cheating incident without blocking the user account.
     *
     * ✅ FIX: Pelanggaran anti-cheat tidak lagi memblokir login secara otomatis.
     * Ujian tetap diakhiri (auto-submit), tetapi akun hanya dicatat agar bisa
     * ditinjau guru/admin. Pemblokiran akun hanya dilakukan bila setting global
     * `anti_cheat_auto_block` diaktifkan secara eksplisit.
     */
    public function recordCheatingIncident(string $type, string $reason, array $details = []): void
    {
        if ($this->is_guest) {
            return;
        }

        $user = $this->user;

        if (!$user) {
            return;
        }

        // Bila admin mengaktifkan blokir otomatis, delegasikan ke mekanisme lama.
        if ($this->shouldAutoBlockCheating()) {
            $this->blockUserForCheating($reason, array_merge(['type' => $type], $details));
            return;
        }

        $priorIncidents = CheatingIncident::where('user_id', $user->id)
            ->where('exam_id', $this->exam_id)
            ->whereNull('resolved_at')
            ->count();

        CheatingIncident::create([
            'user_id' => $user->id,
            'exam_id' => $this->exam_id,
            'exam_attempt_id' => $this->id,
            'type' => $type,
            'warning_count' => $priorIncidents + 1,
            'reason' => $reason,
            'details' => array_merge([
                'tab_switches' => $this->tab_switches,
                'fullscreen_exits' => $this->fullscreen_exits,
                'window_blurs' => $this->window_blurs,
                'multiple_screens' => $this->multiple_screen_detections,
                'inactivity_triggers' => $this->inactivity_triggers,
                'key_blocks' => $this->key_blocks,
                'auto_block' => false,
            ], $details),
            'blocked_at' => null,
            'status' => 'reviewing',
        ]);
    }

    /**
     * Whether a cheating violation should automatically block the user login.
     * Defaults to OFF — blocking is a manual/admin action.
     */
    protected function shouldAutoBlockCheating(): bool
    {
        try {
            return filter_var(Setting::get('anti_cheat_auto_block', false), FILTER_VALIDATE_BOOLEAN);
        } catch (\Throwable $e) {
            // Jangan pernah memblokir user hanya karena setting tidak terbaca.
            return false;
        }
    }

    /**
     * Block associated user login if cheating is detected.
     * Implements graduated response: warn first, block on repeat offenses.
     *
     * ✅ FIX: Method ini tidak lagi dipanggil otomatis oleh record*().
     * Ia hanya berjalan bila setting `anti_cheat_auto_block` aktif.
     *
     * Warning thresholds (configurable via exam settings):
     *  - 1st offense on an exam → warning recorded, no block
     *  - 2nd+ offense OR tab_switches >= max_tab_switches → block
     */
    public function blockUserForCheating(string $reason, array $details = []): void
    {
        if ($this->is_guest) {
            return;
        }

        // ✅ FIX: Guard agar blokir login tidak pernah terjadi tanpa opt-in admin.
        if (!$this->shouldAutoBlockCheating()) {
            $this->recordCheatingIncident(
                $details['type'] ?? 'anti_cheat',
                $reason,
                array_diff_key($details, ['type' => true])
            );
            return;
        }

        $user = $this->user;

        if (!$user) {
            return;
        }

        // Count prior unresolved incidents for this user on this exam
        $priorIncidents = CheatingIncident::where('user_id', $user->id)
            ->where('exam_id', $this->exam_id)
            ->whereNull('resolved_at')
            ->count();

        $isHardBlock = in_array($details['type'] ?? '', [
                'tab_switch_threshold',
                'window_blur_threshold',
                'multiple_screens_detection',
                'inactivity_threshold'
            ])
            || $priorIncidents >= 1
            || ($user->cheat_warning_count ?? 0) >= 2;

        if ($isHardBlock) {
            // Full block
            $incident = CheatingIncident::create([
                'user_id' => $user->id,
                'exam_id' => $this->exam_id,
                'exam_attempt_id' => $this->id,
                'type' => $details['type'] ?? 'anti_cheat',
                'warning_count' => $priorIncidents,
                'reason' => $reason,
                'details' => array_merge([
                    'tab_switches' => $this->tab_switches,
                    'fullscreen_exits' => $this->fullscreen_exits,
                    'window_blurs' => $this->window_blurs,
                    'multiple_screens' => $this->multiple_screen_detections,
                    'inactivity_triggers' => $this->inactivity_triggers,
                    'key_blocks' => $this->key_blocks,
                ], $details),
                'blocked_at' => now(),
                'status' => 'blocked',
            ]);

            $user->blockLogin($reason);

            if ($incident) {
                $incident->notifyStakeholders();
            }
        } else {
            // First offense — issue a warning, do not block login
            $user->increment('cheat_warning_count');

            CheatingIncident::create([
                'user_id' => $user->id,
                'exam_id' => $this->exam_id,
                'exam_attempt_id' => $this->id,
                'type' => $details['type'] ?? 'anti_cheat',
                'warning_count' => 1,
                'reason' => 'Peringatan: ' . $reason,
                'details' => array_merge([
                    'tab_switches' => $this->tab_switches,
                    'fullscreen_exits' => $this->fullscreen_exits,
                    'window_blurs' => $this->window_blurs,
                    'multiple_screens' => $this->multiple_screen_detections,
                    'inactivity_triggers' => $this->inactivity_triggers,
                    'key_blocks' => $this->key_blocks,
                    'graduated_response' => 'warning',
                ], $details),
                'blocked_at' => null,
                'status' => 'reviewing',
            ]);
        }
    }

    /**
     * Get ordered questions for this attempt
     */
    public function getOrderedQuestions()
    {
        // ✅ FIX: Add null check for exam relationship
        if (!$this->exam) {
            return collect([]);
        }

        if ($this->shuffled_question_ids) {
            $questionIds = $this->shuffled_question_ids;
            $questions = $this->exam->questions()->whereIn('id', $questionIds)->get();

            // Sort by the shuffled order
            return collect($questionIds)->map(function ($id) use ($questions) {
                return $questions->firstWhere('id', $id);
            })->filter();
        }

        return $this->exam->questions;
    }

    /**
     * Get time remaining in seconds.
     *
     * ✅ FIX: Sebelumnya method ini mengembalikan 0 ketika attempt tidak valid /
     * bukan `in_progress`, sehingga `isTimeUp()` bernilai true dan ujian
     * ter-submit otomatis hanya karena status anomali (mis. baru submit di tab
     * lain atau attempt sudah graded).
     *
     * Sekarang:
     *  - Mengembalikan `null` bila attempt tidak valid / bukan `in_progress`
     *    (waktu tidak dapat ditentukan — BUKAN berarti habis).
     *  - Mengembalikan `0` HANYA bila attempt valid & waktu benar-benar habis.
     */
    public function getTimeRemaining(): ?int
    {
        // Attempt tidak valid / tidak sedang dikerjakan → waktu tidak diketahui
        if (!$this->started_at || $this->status !== 'in_progress' || !$this->exam) {
            return null;
        }

        $durationInSeconds = $this->exam->duration_minutes * 60;
        $elapsedSeconds = $this->started_at->diffInSeconds(now());

        return max(0, $durationInSeconds - $elapsedSeconds);
    }

    /**
     * Check if time is up.
     *
     * ✅ FIX: Hanya bernilai true bila attempt masih `in_progress`, memiliki
     * `started_at`, dan sisa waktu benar-benar 0. Status non-`in_progress`
     * tidak lagi dianggap sebagai "waktu habis".
     */
    public function isTimeUp(): bool
    {
        return $this->getTimeRemaining() === 0;
    }

    /**
     * Check if time has expired (alias for hasTimeExpired - used by GuestExamController)
     */
    public function hasTimeExpired(): bool
    {
        // ✅ FIX: Add null checks
        if (!$this->started_at || $this->status !== 'in_progress' || !$this->exam) {
            return false;
        }

        $durationInSeconds = $this->exam->duration_minutes * 60;
        $elapsedSeconds = $this->started_at->diffInSeconds(now());

        return $elapsedSeconds >= $durationInSeconds;
    }

    /**
     * Auto-submit the exam attempt (used by GuestExamController)
     * ✅ Uses atomic submit() method to prevent race conditions
     */
    public function autoSubmit(): void
    {
        $this->submit(); // Use existing submit() method which has atomic update
    }

    /**
     * Calculate score for the attempt (used by GuestExamController)
     * This is an alias for autoGrade() to maintain consistency
     */
    public function calculateScore(): void
    {
        // ✅ FIX: Use atomic update to prevent race condition (consistent with submit())
        if ($this->status === 'in_progress') {
            $updated = static::where('id', $this->id)
                ->where('status', 'in_progress')
                ->update([
                    'submitted_at' => now(),
                    'status' => 'submitted',
                ]);

            if (!$updated) {
                // Already submitted by another process
                $this->refresh();
                if ($this->status !== 'submitted' && $this->status !== 'graded') {
                    return;
                }
            } else {
                $this->refresh();

                // Calculate time spent in seconds
                if ($this->started_at && $this->submitted_at) {
                    $this->time_spent = $this->started_at->diffInSeconds($this->submitted_at);
                    $this->save();
                }
            }
        }

        $this->autoGrade();
    }

    /**
     * Get status badge HTML
     */
    public function getStatusBadgeAttribute(): string
    {
        return match ($this->status) {
            'in_progress' => '<span class="px-2 py-1 text-xs font-semibold rounded bg-blue-200 text-blue-800">Sedang Mengerjakan</span>',
            'submitted' => '<span class="px-2 py-1 text-xs font-semibold rounded bg-yellow-200 text-yellow-800">Menunggu Penilaian</span>',
            'graded' => $this->passed
                ? '<span class="px-2 py-1 text-xs font-semibold rounded bg-green-200 text-green-800">Lulus</span>'
                : '<span class="px-2 py-1 text-xs font-semibold rounded bg-red-200 text-red-800">Tidak Lulus</span>',
            default => '<span class="px-2 py-1 text-xs font-semibold rounded bg-gray-200 text-gray-800">Unknown</span>',
        };
    }

    /**
     * Get formatted time spent
     */
    public function getFormattedTimeSpentAttribute(): string
    {
        if (!$this->time_spent) {
            return '-';
        }

        $minutes = floor($this->time_spent / 60);
        $seconds = $this->time_spent % 60;

        return sprintf('%d menit %d detik', $minutes, $seconds);
    }
}
