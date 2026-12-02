<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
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
        'paused_at',
        'paused_seconds',
        'resume_count',
        'blocked_incident_id',
        'auto_submitted_reason',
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
        'paused_at' => 'datetime',
        'paused_seconds' => 'integer',
        'resume_count' => 'integer',
        'blocked_incident_id' => 'integer',
    ];

    /** Pelanggaran berat → SELALU pause + block (tidak bergantung setting). */
    public const HEAVY_VIOLATIONS = [
        'tab_switch_threshold',
        'window_blur_threshold',
        'multiple_screens_detection',
        'inactivity_threshold',
    ];

    /** Pelanggaran ringan → warning + counter, tidak pause, tidak submit. */
    public const LIGHT_VIOLATIONS = ['fullscreen_exit_warning', 'key_block_warning'];

    /** Peta incident type → kolom counter yang di-reset saat resume. */
    public const COUNTER_BY_INCIDENT_TYPE = [
        'tab_switch_threshold' => 'tab_switches',
        'window_blur_threshold' => 'window_blurs',
        'multiple_screens_detection' => 'multiple_screen_detections',
        'inactivity_threshold' => 'inactivity_triggers',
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
     * Incident pemicu pause aktif pada attempt ini.
     */
    public function blockedIncident(): BelongsTo
    {
        return $this->belongsTo(CheatingIncident::class, 'blocked_incident_id');
    }

    /**
     * Apakah attempt sedang dijeda karena pelanggaran (menunggu keputusan guru/admin)?
     */
    public function isPaused(): bool
    {
        return $this->status === 'paused' && $this->paused_at !== null;
    }

    /**
     * Ambang pelanggaran efektif — SATU sumber kebenaran untuk seluruh pencatat.
     *
     * Urutan prioritas: setelan ujian → setelan global → default, lalu di-floor
     * agar tidak pernah turun di bawah nilai minimum yang aman.
     */
    public function effectiveThreshold(string $type): int
    {
        $exam = $this->exam; // relasi; null-safe

        return match ($type) {
            'tab_switch' => max(3, (int) ($exam?->max_tab_switches
                ?? Setting::get('anti_cheat_tab_switch_threshold', 3))),
            'window_blur' => max(3, (int) ($exam?->max_window_blurs
                ?? Setting::get('anti_cheat_window_blur_threshold', 3))),
            'multiple_screen' => max(2, (int) ($exam?->max_multiple_screens
                ?? Setting::get('max_multiple_screens', 2))),
            'inactivity' => max(2, (int) Setting::get('max_inactivity_triggers', 3)),
            'fullscreen_exit' => max(2, (int) Setting::get('anti_cheat_fullscreen_threshold', 3)),
            'key_block' => max(3, (int) Setting::get('anti_cheat_key_block_threshold', 5)),
            default => PHP_INT_MAX, // tipe tak dikenal → tidak pernah trigger
        };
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
        // Submit manual tidak boleh membajak attempt yang sedang dijeda.
        if ($this->status === 'paused') {
            return;
        }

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

        // Calculate time spent in seconds (dikurangi total pause).
        if ($this->started_at && $this->submitted_at) {
            $this->time_spent = max(
                0,
                $this->started_at->diffInSeconds($this->submitted_at) - (int) $this->paused_seconds
            );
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

        // Ambang efektif (min 3) — satu sumber kebenaran.
        $threshold = $this->effectiveThreshold('tab_switch');

        // Pelanggaran BERAT → pause (bukan submit).
        if (
            $this->exam->detect_tab_switch
            && $this->tab_switches >= $threshold
            && $this->status === 'in_progress'
        ) {
            Log::warning('anti_cheat.tab_switch_threshold', [
                'attempt_id' => $this->id,
                'count' => $this->tab_switches,
                'threshold' => $threshold,
            ]);

            return $this->applyHeavyViolation(
                'tab_switch_threshold',
                'Terdeteksi perpindahan tab berulang',
                ['threshold' => $threshold]
            );
        }

        return false;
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
     * Record fullscreen exit violation (RINGAN: warning, tanpa pause/submit).
     */
    public function recordFullscreenExit(): bool
    {
        $this->refresh();

        if ($this->status !== 'in_progress') {
            return false;
        }

        $this->increment('fullscreen_exits');
        $this->refresh();

        $violations = $this->violations ?? [];
        $violations[] = [
            'type' => 'fullscreen_exit',
            'timestamp' => now()->toIso8601String(),
        ];

        $this->violations = $violations;
        $this->save();

        if (! $this->exam?->require_fullscreen) {
            return false;
        }

        return $this->applyLightViolation(
            'fullscreen_exit_warning',
            'Keluar dari mode fullscreen berulang',
            ['threshold' => $this->effectiveThreshold('fullscreen_exit')]
        );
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

        $threshold = $this->effectiveThreshold('window_blur');

        // Pelanggaran BERAT → pause (bukan submit).
        if (
            $this->exam->detect_window_blur
            && $this->window_blurs >= $threshold
            && $this->status === 'in_progress'
        ) {
            Log::warning('anti_cheat.window_blur_threshold', [
                'attempt_id' => $this->id,
                'count' => $this->window_blurs,
                'threshold' => $threshold,
            ]);

            return $this->applyHeavyViolation(
                'window_blur_threshold',
                'Terdeteksi keluar aplikasi / window blur berulang',
                ['threshold' => $threshold]
            );
        }

        return false;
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

        $threshold = $this->effectiveThreshold('multiple_screen');

        // Pelanggaran BERAT → pause (bukan submit).
        if (
            $this->exam->detect_multiple_screens
            && $this->multiple_screen_detections >= $threshold
            && $this->status === 'in_progress'
        ) {
            return $this->applyHeavyViolation(
                'multiple_screens_detection',
                'Terdeteksi penggunaan layar ganda / multiple monitors',
                ['threshold' => $threshold]
            );
        }

        return false;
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

        $threshold = $this->effectiveThreshold('inactivity');

        // Pelanggaran BERAT → pause (bukan submit).
        if (
            $this->exam->detect_inactivity
            && $this->inactivity_triggers >= $threshold
            && $this->status === 'in_progress'
        ) {
            return $this->applyHeavyViolation(
                'inactivity_threshold',
                'Terdeteksi inaktivitas berlebih / tidak merespon',
                [
                    'threshold' => $threshold,
                    'max_inactivity_minutes' => $this->exam->max_inactivity_minutes,
                ]
            );
        }

        return false;
    }

    /**
     * Record keyboard/right-click block violation.
     *
     * Pelanggaran RINGAN → hanya incident peringatan pada kelipatan threshold.
     * Tidak mem-pause dan tidak men-submit attempt.
     */
    public function recordKeyBlock(): bool
    {
        $this->refresh();

        if ($this->status !== 'in_progress') {
            return false;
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

        // Flag ujian diperiksa SEBELUM aksi; counter tetap bertambah walau flag mati.
        if (! $this->exam?->block_keys_and_copy) {
            return false;
        }

        return $this->applyLightViolation(
            'key_block_warning',
            'Mencoba menekan shortcut keyboard yang dilarang, klik kanan, atau menyalin teks',
            ['threshold' => $this->effectiveThreshold('key_block')]
        );
    }

    /**
     * Catat insiden kecurangan untuk user terdaftar.
     *
     * Keputusan §2.5: pelanggaran BERAT selalu berstatus `blocked`, pelanggaran
     * RINGAN selalu `reviewing`. Setting `anti_cheat_auto_block` TIDAK dievaluasi
     * di sini — blokir ditentukan oleh peta HEAVY_VIOLATIONS.
     *
     * @return CheatingIncident|null null untuk guest / user tidak ada
     */
    public function recordCheatingIncident(string $type, string $reason, array $details = []): ?CheatingIncident
    {
        if ($this->is_guest) {
            return null; // guest: tanpa akun, incident tidak bisa ditautkan ke user
        }

        $user = $this->user;
        if (! $user) {
            return null;
        }

        $isHeavy = in_array($type, self::HEAVY_VIOLATIONS, true);

        $priorIncidents = CheatingIncident::where('user_id', $user->id)
            ->where('exam_id', $this->exam_id)
            ->whereNull('resolved_at')
            ->count();

        // Keputusan #1 & #3 (§2.5): BERAT → selalu blocked; RINGAN → selalu reviewing.
        $blocked = $isHeavy;

        return CheatingIncident::create([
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
                'heavy' => $isHeavy,
                'auto_block' => $blocked,
            ], $details),
            'blocked_at' => $blocked ? now() : null,
            'paused_at' => $isHeavy ? now() : null, // hanya berat yang mem-pause attempt
            // Mitigasi §11: jaring pengaman bila admin lupa me-resume.
            'auto_unblock_at' => $blocked ? now()->addDays(7) : null,
            'status' => $blocked ? CheatingIncident::STATUS_BLOCKED : CheatingIncident::STATUS_REVIEWING,
        ]);
    }

    /**
     * Jeda attempt karena pelanggaran berat (atomic: hanya dari in_progress).
     *
     * Bila guard atomik gagal (sudah pause / sudah submit di worker lain),
     * method mengembalikan false tanpa efek samping.
     */
    public function pauseForCheating(CheatingIncident $incident): bool
    {
        // Guard atomik: hanya in_progress yang boleh dipause.
        $updated = static::where('id', $this->id)
            ->where('status', 'in_progress')
            ->update([
                'status' => 'paused',
                'paused_at' => now(),
                'blocked_incident_id' => $incident->id,
                'updated_at' => now(),
            ]);

        if (! $updated) {
            return false; // sudah pause / sudah submit di worker lain
        }

        $this->refresh();

        // Blokir login hanya untuk user terdaftar (guest tidak punya akun).
        if (! $this->is_guest && $this->user) {
            $this->user->blockLogin($incident->reason ?? 'Kecurangan ujian terdeteksi');
        }

        $incident->notifyStakeholders();

        Log::warning('anti_cheat.paused', [
            'attempt_id' => $this->id,
            'incident_id' => $incident->id,
            'type' => $incident->type,
        ]);

        return true;
    }

    /**
     * Lanjutkan attempt yang dijeda (guru/admin atau auto-unblock).
     *
     * Counter pemicu di-reset (§2.4) sehingga pelanggaran berikutnya harus
     * melewati siklus ambang penuh lagi. Waktu jeda diakumulasikan ke
     * `paused_seconds` agar sisa waktu ujian tetap adil.
     */
    public function resumeFromPause(?User $resumer = null, ?string $notes = null): bool
    {
        if (! $this->isPaused()) {
            return false;
        }

        return DB::transaction(function () use ($resumer, $notes) {
            $locked = static::whereKey($this->id)->lockForUpdate()->first();
            if (! $locked || ! $locked->isPaused()) {
                return false;
            }

            $pausedFor = max(0, (int) $locked->paused_at->diffInSeconds(now()));
            $incident = $locked->blockedIncident; // relasi belongsTo

            $counterColumn = self::COUNTER_BY_INCIDENT_TYPE[$incident?->type ?? ''] ?? null;
            $preResume = $counterColumn ? [$counterColumn => (int) $locked->{$counterColumn}] : [];

            $payload = [
                'status' => 'in_progress',
                'paused_seconds' => (int) $locked->paused_seconds + $pausedFor,
                'paused_at' => null,
                'resume_count' => (int) $locked->resume_count + 1,
                'blocked_incident_id' => null,
            ];
            if ($counterColumn) {
                $payload[$counterColumn] = 0; // reset counter pemicu (lihat §2.4)
            }

            static::whereKey($locked->id)->update($payload);
            // Sinkronkan instance in-memory dengan DB (paused_at sudah null,
            // sehingga incident->paused_at harus diambil SEBELUM refresh).
            $pausedAtBeforeResume = $locked->paused_at;
            $this->refresh();

            if ($incident) {
                $incident->update([
                    'paused_at' => $incident->paused_at ?? $pausedAtBeforeResume,
                    'resumed_at' => now(),
                    'resumed_by' => $resumer?->id,
                    'details' => array_merge($incident->details ?? [], [
                        'pre_resume_counters' => $preResume,
                        'paused_seconds' => $pausedFor,
                        'resume_notes' => $notes,
                    ]),
                ]);
            }

            return true;
        });
    }

    /**
     * Dispatcher pelanggaran (dipakai siswa terdaftar maupun guest).
     *
     * `action` diturunkan dari state SETELAH refresh sehingga otomatis benar
     * untuk ketiga kemungkinan: warning, paused, submitted.
     *
     * @return array{type:string,count:int,threshold:int,action:string,remaining:int,status:string}
     *         action ∈ warning|paused|submitted|ignored
     */
    public function recordViolation(string $type): array
    {
        $map = [
            'tab_switch' => 'recordTabSwitch',
            'window_blur' => 'recordWindowBlur',
            'multiple_screen' => 'recordMultipleScreenDetection',
            'inactivity' => 'recordInactivity',
            'fullscreen_exit' => 'recordFullscreenExit',
            'key_block' => 'recordKeyBlock',
        ];

        if (! isset($map[$type])) {
            return [
                'type' => $type,
                'count' => 0,
                'threshold' => 0,
                'action' => 'ignored',
                'remaining' => 0,
                'status' => $this->status,
            ];
        }

        $this->{$map[$type]}(); // increment + incident sudah di dalam
        $this->refresh();

        $counter = [
            'tab_switch' => 'tab_switches',
            'window_blur' => 'window_blurs',
            'multiple_screen' => 'multiple_screen_detections',
            'inactivity' => 'inactivity_triggers',
            'fullscreen_exit' => 'fullscreen_exits',
            'key_block' => 'key_blocks',
        ][$type];

        $count = (int) $this->{$counter};
        $threshold = $this->effectiveThreshold($type);

        return [
            'type' => $type,
            'count' => $count,
            'threshold' => $threshold,
            'remaining' => max(0, $threshold - ($count % max(1, $threshold))),
            'action' => $this->isPaused() ? 'paused'
                : ($this->status !== 'in_progress' ? 'submitted' : 'warning'),
            'status' => $this->status,
        ];
    }

    /**
     * Pelanggaran BERAT → pause (+ block untuk user terdaftar) atau
     * pause + auto-submit untuk guest.
     *
     * @return bool true bila attempt tidak lagi in_progress (paused/submitted)
     */
    protected function applyHeavyViolation(string $incidentType, string $reason, array $details = []): bool
    {
        $this->refresh();
        if ($this->status !== 'in_progress') {
            return false;
        }

        if ($this->is_guest) {
            $this->pauseAndSubmitGuest($incidentType, $reason, $details);
            $this->refresh();

            return $this->status !== 'in_progress'; // true baik paused maupun submitted
        }

        $incident = $this->recordCheatingIncident($incidentType, $reason, $details);
        if ($incident === null) {
            return false;
        }

        // pauseForCheating() sudah memanggil notifyStakeholders(); jangan dobel.
        return $this->pauseForCheating($incident);
    }

    /**
     * Pelanggaran RINGAN → incident peringatan saja (tanpa pause/submit).
     * Menghasilkan incident hanya pada kelipatan threshold (1×, 2×, 3× …)
     * agar counter besar tidak membanjiri tabel insiden.
     */
    protected function applyLightViolation(string $incidentType, string $reason, array $details = []): bool
    {
        $this->refresh();
        if ($this->status !== 'in_progress') {
            return false;
        }

        $threshold = max(1, (int) ($details['threshold'] ?? 1));
        $counterColumn = $this->counterColumnFor($incidentType);
        $count = $counterColumn === '' ? 0 : (int) $this->{$counterColumn};

        if ($count <= 0 || $count % $threshold !== 0) {
            return false;
        }

        $this->recordCheatingIncident($incidentType, $reason, $details + [
            'threshold' => $threshold,
            'count' => $count,
        ]);

        return true;
    }

    /**
     * Peta incident type → kolom counter pelanggaran terkait.
     */
    protected function counterColumnFor(string $incidentType): string
    {
        return match ($incidentType) {
            'fullscreen_exit_warning' => 'fullscreen_exits',
            'key_block_warning' => 'key_blocks',
            'tab_switch_threshold' => 'tab_switches',
            'window_blur_threshold' => 'window_blurs',
            'multiple_screens_detection' => 'multiple_screen_detections',
            'inactivity_threshold' => 'inactivity_triggers',
            default => '',
        };
    }

    /**
     * Guest tidak punya akun → tidak bisa di-block. Default: attempt langsung
     * dihentikan (auto-submit). Bila pengawas ingin meninjau manual, attempt
     * dibiarkan `paused` agar pengawas dapat melanjutkan.
     */
    protected function pauseAndSubmitGuest(string $incidentType, string $reason, array $details): bool
    {
        $this->refresh();
        if ($this->status !== 'in_progress') {
            return false;
        }

        $autoSubmit = filter_var(
            Setting::get('anti_cheat_guest_pause_autosubmit', true),
            FILTER_VALIDATE_BOOLEAN
        );

        // Jejak untuk guru: incident tanpa user_id (guest tidak punya akun).
        $incident = CheatingIncident::create([
            'user_id' => null,
            'exam_id' => $this->exam_id,
            'exam_attempt_id' => $this->id,
            'type' => $incidentType,
            'reason' => $reason . ' (guest)',
            'details' => array_merge($details, [
                'guest_autosubmit' => $autoSubmit,
                'is_guest' => true,
            ]),
            'blocked_at' => null, // guest tidak pernah "blocked" (tidak ada akun)
            'paused_at' => now(),
            'status' => CheatingIncident::STATUS_REVIEWING,
        ]);

        if ($autoSubmit) {
            // Alur default: guest langsung dihentikan. Status final = submitted,
            // TIDAK pernah tertahan di `paused` (§1.1.1 aturan 2).
            $this->submitAsAuto("violation:{$incidentType}");
        } else {
            // Mode pengawas manual: kekalkan paused agar pengawas bisa melanjutkan.
            $this->forceFill([
                'status' => 'paused',
                'paused_at' => now(),
                'blocked_incident_id' => $incident->id,
            ])->save();
        }

        return true;
    }

    /**
     * Auto-submit dengan jejak alasan (waktu habis / pelanggaran guest).
     *
     * Transisi atomik dari `in_progress` ATAU `paused` → `submitted` dalam satu
     * query, karena dipanggil tepat setelah force `paused` dan saat waktu habis.
     */
    public function submitAsAuto(string $reason): void
    {
        $updated = static::whereKey($this->id)
            ->whereIn('status', ['in_progress', 'paused'])
            ->update([
                'status' => 'submitted',
                'submitted_at' => now(),
                'paused_at' => null,
                'auto_submitted_reason' => $reason,
                'updated_at' => now(),
            ]);

        if (! $updated) {
            return; // sudah submitted/graded di worker lain
        }

        $this->refresh();

        if ($this->started_at && $this->submitted_at) {
            $this->time_spent = max(
                0,
                $this->started_at->diffInSeconds($this->submitted_at) - (int) $this->paused_seconds
            );
            $this->save();
        }

        $this->autoGrade();
    }

    /**
     * Whether a cheating violation should automatically block the user login.
     * Defaults to OFF — blocking is a manual/admin action.
     *
     * @deprecated Sejak Opsi C, blokir tidak lagi dievaluasi dari setting pada
     *             jalur pelanggaran (berat = selalu pause + block). Dipertahankan
     *             agar test lama tidak fatal.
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
     *
     * @deprecated Prosedur manual admin saja; tidak lagi dipanggil dari jalur
     *             pelanggaran mana pun (lihat recordViolation()/applyHeavyViolation()).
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
     * Get time remaining in seconds (memperhitungkan jeda anti-cheat).
     *
     *  - `null` bila waktu tidak dapat ditentukan (belum mulai, bukan attempt
     *    aktif, atau sudah submitted/graded) — BUKAN berarti habis.
     *  - `0` HANYA bila attempt aktif dan waktu benar-benar habis.
     */
    public function getTimeRemaining(): ?int
    {
        if (! $this->started_at || ! $this->exam) {
            return null;
        }
        if (! in_array($this->status, ['in_progress', 'paused'], true)) {
            return null; // submitted/graded → tidak diketahui (BUKAN 0)
        }

        $durationInSeconds = (int) $this->exam->duration_minutes * 60;

        // Saat paused: bekukan waktu berjalan tepat di paused_at.
        $elapsedSeconds = $this->isPaused()
            ? $this->started_at->diffInSeconds($this->paused_at)
            : $this->started_at->diffInSeconds(now());

        // paused_seconds sudah final (pause yang selesai). Pause aktif belum
        // masuk paused_seconds, dan elapsed sudah dibekukan → tidak dobel.
        $elapsedSeconds -= max(0, (int) $this->paused_seconds);

        return max(0, $durationInSeconds - $elapsedSeconds);
    }

    /**
     * Check if time is up.
     *
     * `isPaused()` adalah guard wajib: attempt yang pause tepat pada detik
     * terakhir tidak boleh di-auto-submit saat admin sedang meninjau.
     */
    public function isTimeUp(): bool
    {
        return $this->getTimeRemaining() === 0 && ! $this->isPaused();
    }

    /**
     * Check if time has expired (alias for isTimeUp - used by GuestExamController)
     */
    public function hasTimeExpired(): bool
    {
        $remaining = $this->getTimeRemaining();

        return $remaining !== null && $remaining <= 0 && ! $this->isPaused();
    }

    /**
     * Auto-submit the exam attempt (used by GuestExamController).
     *
     * Delegasi ke submitAsAuto('time_up') agar transisi atomik dari
     * `in_progress` maupun `paused` dan jejak alasan tetap tercatat.
     */
    public function autoSubmit(): void
    {
        $this->submitAsAuto('time_up');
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
            'paused' => '<span class="px-2 py-1 text-xs font-semibold rounded bg-amber-200 text-amber-800">Dijeda — Menunggu Guru</span>',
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
