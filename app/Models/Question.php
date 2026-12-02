<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $exam_id
 * @property int|null $question_bank_id
 * @property bool $is_from_bank
 * @property string $type
 * @property string $question_text
 * @property string|null $question_image
 * @property array<array-key, mixed>|null $options
 * @property array<array-key, mixed>|null $pairs
 * @property array<array-key, mixed>|null $correct_answer
 * @property array<array-key, mixed>|null $correct_answer_multiple
 * @property numeric $points
 * @property int $order
 * @property string|null $explanation
 * @property string $essay_grading_mode Mode penilaian essay: manual, keyword matching, atau similarity
 * @property array<array-key, mixed>|null $essay_keywords Array kata kunci untuk keyword matching
 * @property array<array-key, mixed>|null $essay_keyword_points Bobot poin per kata kunci
 * @property string|null $essay_model_answer Jawaban model/referensi untuk similarity matching
 * @property int $essay_min_similarity Minimal % similarity untuk lulus (0-100)
 * @property float|null $essay_similarity_penalty Multiplier penalti (0-1) saat similarity di bawah threshold; null = gunakan default 0.5
 * @property bool $essay_case_sensitive Apakah penilaian case-sensitive
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Answer> $answers
 * @property-read int|null $answers_count
 * @property-read \App\Models\Exam $exam
 * @property-read string $essay_grading_mode_display
 * @property-read string $type_display
 * @property-read string $type_icon
 * @property-read \App\Models\QuestionBank|null $questionBank
 * @method static \Database\Factories\QuestionFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Question newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Question newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Question query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Question whereCorrectAnswer($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Question whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Question whereEssayCaseSensitive($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Question whereEssayGradingMode($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Question whereEssayKeywordPoints($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Question whereEssayKeywords($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Question whereEssayMinSimilarity($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Question whereEssayModelAnswer($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Question whereExamId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Question whereExplanation($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Question whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Question whereIsFromBank($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Question whereOptions($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Question whereOrder($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Question wherePairs($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Question wherePoints($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Question whereQuestionBankId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Question whereQuestionImage($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Question whereQuestionText($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Question whereType($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Question whereUpdatedAt($value)
 * @mixin \Eloquent
 */
class Question extends Model
{
    use HasFactory;

    protected $fillable = [
        'exam_id',
        'question_bank_id',
        'is_from_bank',
        'type',
        'question_text',
        'question_image',
        'options',
        'pairs',
        'correct_answer',
        'correct_answer_multiple',
        'points',
        'order',
        'explanation',
        'teacher_notes',
        // Essay grading fields
        'essay_grading_mode',
        'essay_keywords',
        'essay_keyword_points',
        'essay_model_answer',
        'essay_min_similarity',
        'essay_similarity_penalty',
        'essay_case_sensitive',
    ];

    protected $casts = [
        'options' => 'array',
        'pairs' => 'array',
        'correct_answer' => 'array',
        'correct_answer_multiple' => 'array',
        'essay_keywords' => 'array',
        'essay_keyword_points' => 'array',
        'essay_case_sensitive' => 'boolean',
        'is_from_bank' => 'boolean',
    ];

    /**
     * Get the exam this question belongs to
     */
    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    /**
     * Get the question bank source (if from bank)
     */
    public function questionBank(): BelongsTo
    {
        return $this->belongsTo(QuestionBank::class, 'question_bank_id');
    }

    /**
     * Get all answers for this question
     */
    public function answers(): HasMany
    {
        return $this->hasMany(Answer::class);
    }

    /**
     * Get question type display name
     */
    public function getTypeDisplayAttribute(): string
    {
        return match ($this->type) {
            'mcq_single' => 'Pilihan Ganda (Single)',
            'mcq_multiple' => 'Pilihan Ganda (Multiple)',
            'matching' => 'Menjodohkan',
            'essay' => 'Essay',
            default => 'Unknown',
        };
    }

    /**
     * Get question type icon
     */
    public function getTypeIconAttribute(): string
    {
        return match ($this->type) {
            'mcq_single' => 'fas fa-dot-circle',
            'mcq_multiple' => 'fas fa-check-square',
            'matching' => 'fas fa-link',
            'essay' => 'fas fa-align-left',
            default => 'fas fa-question',
        };
    }

    /**
     * Petakan sebuah nilai (id opsi, huruf A-F, atau teks opsi) ke id opsi.
     *
     * Urutan prioritas:
     * 1. null / '' -> null
     * 2. persis sama dengan salah satu options[*]['id'] -> id tersebut
     * 3. huruf A-F dan ada opsi dengan id tersebut -> huruf uppercase
     * 4. cocok dengan options[*]['text'] (trim + mb_strtolower) -> id opsi
     * 5. tidak cocok -> null
     *
     * Tahan terhadap options berupa list string polos (["Jakarta", ...])
     * maupun JSON ter-encode ganda (double-encoded).
     *
     * @param mixed $value
     */
    public function resolveOptionId($value): ?string
    {
        return self::resolveOptionIdFromOptions($value, $this->options);
    }

    /**
     * Versi statis resolveOptionId() yang dapat dipakai model lain (mis. QuestionBank).
     *
     * @param mixed $value
     * @param mixed $options
     */
    public static function resolveOptionIdFromOptions($value, $options): ?string
    {
        $value = self::unwrapScalar($value);

        if ($value === null) {
            return null;
        }

        if (is_bool($value)) {
            $value = $value ? 'true' : 'false';
        }

        if (is_int($value) || is_float($value)) {
            $value = (string) $value;
        }

        if (!is_string($value)) {
            return null;
        }

        $value = trim($value);

        if ($value === '') {
            return null;
        }

        $normalized = self::normalizeOptionsList($options);

        if (empty($normalized)) {
            return null;
        }

        // 2. Persis sama dengan id opsi.
        foreach ($normalized as $option) {
            if ($option['id'] === $value) {
                return $option['id'];
            }
        }

        // 3. Huruf A-F yang memang dipakai sebagai id opsi.
        if (preg_match('/^[A-Fa-f]$/', $value) === 1) {
            $upper = strtoupper($value);

            foreach ($normalized as $option) {
                if ($option['id'] === $upper) {
                    return $upper;
                }
            }
        }

        // 4. Cocok dengan teks opsi.
        $needle = mb_strtolower($value);

        foreach ($normalized as $option) {
            if (mb_strtolower($option['text']) === $needle) {
                return $option['id'];
            }
        }

        return null;
    }

    /**
     * Kembalikan teks opsi untuk sebuah nilai (id/huruf/teks) untuk tampilan review.
     *
     * @param mixed $value
     */
    public function resolveOptionText($value): ?string
    {
        $value = self::unwrapScalar($value);

        if ($value === null) {
            return null;
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if (!is_scalar($value)) {
            return null;
        }

        $text = trim((string) $value);

        if ($text === '') {
            return null;
        }

        $id = self::resolveOptionIdFromOptions($text, $this->options);

        if ($id !== null) {
            foreach (self::normalizeOptionsList($this->options) as $option) {
                if ($option['id'] === $id) {
                    return $option['text'];
                }
            }
        }

        // Bukan opsi (mis. jawaban short_answer): kembalikan nilai apa adanya.
        return $text;
    }

    /**
     * Normalisasi nilai jawaban ke bentuk yang disimpan di tabel answers.
     *
     * - mcq_single/mcq_multiple/true_false -> id opsi / 'true'|'false'
     * - matching/essay/short_answer -> apa adanya
     *
     * @param mixed $value
     * @return mixed
     */
    public function normalizeAnswerForStorage($value)
    {
        if ($value === null) {
            return null;
        }

        if ($this->type === 'mcq_single') {
            $id = $this->resolveOptionId($value);

            return $id ?? $value;
        }

        if ($this->type === 'mcq_multiple') {
            $values = is_array($value) ? $value : [$value];
            $mapped = [];

            foreach ($values as $item) {
                $item = is_array($item) ? ($item['id'] ?? $item['text'] ?? null) : $item;

                if ($item === null || $item === '') {
                    continue;
                }

                $id = $this->resolveOptionId($item);
                $mapped[] = $id ?? $item;
            }

            return $mapped === [] ? $value : array_values(array_unique($mapped));
        }

        if ($this->type === 'true_false') {
            $normalized = self::normalizeBooleanAnswer($value);

            if ($normalized === null) {
                return $value;
            }

            return $normalized ? 'true' : 'false';
        }

        return $value;
    }

    /**
     * Check if answer is correct
     *
     * @param mixed $userAnswer
     * @return bool
     */
    public function checkAnswer($userAnswer): bool
    {
        if ($this->type === 'essay') {
            // Essay requires manual grading
            return false;
        }

        return match ($this->type) {
            'mcq_single' => $this->checkMcqSingleAnswer($userAnswer),
            'mcq_multiple' => $this->checkMcqMultipleAnswer($userAnswer),
            'matching' => $this->checkMatchingAnswer($userAnswer),
            'true_false' => $this->checkTrueFalseAnswer($userAnswer),
            'short_answer' => $this->checkShortAnswerAnswer($userAnswer),
            default => false,
        };
    }

    /**
     * @param mixed $userAnswer
     */
    protected function checkMcqSingleAnswer($userAnswer): bool
    {
        $correct = self::unwrapScalar($this->correct_answer);
        $user = self::unwrapScalar($userAnswer);

        if ($correct === null || $user === null) {
            return false;
        }

        $correctId = $this->resolveOptionId($correct);
        $userId = $this->resolveOptionId($user);

        if ($correctId !== null && $userId !== null) {
            return $correctId === $userId;
        }

        // Fallback agar data yang tidak memiliki options tetap dinilai seperti dulu.
        return mb_strtolower(trim((string) $user)) === mb_strtolower(trim((string) $correct));
    }

    /**
     * @param mixed $userAnswer
     */
    protected function checkMcqMultipleAnswer($userAnswer): bool
    {
        // Kunci utama ada di correct_answer_multiple, namun sebagian data
        // (termasuk form admin/guru) menyimpan kunci di correct_answer.
        $correct = $this->correct_answer_multiple;

        if (empty($correct)) {
            $correct = $this->correct_answer;
        }

        $correct = is_array($correct) ? $correct : ($correct === null ? [] : (array) $correct);
        $user = is_array($userAnswer) ? $userAnswer : ($userAnswer === null ? [] : (array) $userAnswer);

        $normalize = function (array $values): array {
            $mapped = [];

            foreach ($values as $value) {
                if (is_array($value)) {
                    $value = $value['id'] ?? $value['text'] ?? null;
                }

                if ($value === null || $value === '') {
                    continue;
                }

                $id = $this->resolveOptionId($value);
                $mapped[] = $id ?? strtoupper(trim((string) $value));
            }

            sort($mapped);

            return array_values(array_unique($mapped));
        };

        return $normalize($user) === $normalize($correct);
    }

    /**
     * @param mixed $userAnswer
     */
    protected function checkMatchingAnswer($userAnswer): bool
    {
        if (!is_array($userAnswer) || $userAnswer === []) {
            return false;
        }

        $pairs = $this->pairs ?? [];

        if (empty($pairs)) {
            return false;
        }

        // Deteksi format lama [{left, right}, ...].
        $isLegacyFormat = false;
        foreach ($userAnswer as $item) {
            if (is_array($item) && (array_key_exists('left', $item) || array_key_exists('right', $item))) {
                $isLegacyFormat = true;
                break;
            }
        }

        if ($isLegacyFormat) {
            $userPairs = collect($userAnswer);

            foreach (collect($pairs) as $correctPair) {
                if (!is_array($correctPair)) {
                    continue;
                }

                $match = $userPairs->first(function ($userPair) use ($correctPair) {
                    return is_array($userPair)
                        && ($userPair['left'] ?? '') === ($correctPair['left'] ?? '')
                        && ($userPair['right'] ?? '') === ($correctPair['right'] ?? '');
                });

                if (!$match) {
                    return false;
                }
            }

            return true;
        }

        // Format UI nyata: {pairIndex: rightText}.
        foreach ($pairs as $index => $pair) {
            if (!is_array($pair)) {
                continue;
            }

            $expected = $pair['right'] ?? null;

            if ($expected === null) {
                continue;
            }

            if (!array_key_exists($index, $userAnswer) && !array_key_exists((string) $index, $userAnswer)) {
                return false;
            }

            $given = $userAnswer[$index] ?? $userAnswer[(string) $index] ?? null;

            if (is_array($given)) {
                return false;
            }

            if (mb_strtolower(trim((string) $given)) !== mb_strtolower(trim((string) $expected))) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param mixed $userAnswer
     */
    protected function checkTrueFalseAnswer($userAnswer): bool
    {
        $correct = self::normalizeBooleanAnswer(self::unwrapScalar($this->correct_answer));
        $user = self::normalizeBooleanAnswer(self::unwrapScalar($userAnswer));

        if ($correct === null || $user === null) {
            return false;
        }

        return $correct === $user;
    }

    /**
     * @param mixed $userAnswer
     */
    protected function checkShortAnswerAnswer($userAnswer): bool
    {
        $user = self::unwrapScalar($userAnswer);

        if ($user === null) {
            return false;
        }

        $userNormalized = mb_strtolower(trim((string) $user));

        $alternatives = is_array($this->correct_answer)
            ? $this->correct_answer
            : [$this->correct_answer];

        foreach ($alternatives as $alternative) {
            $alternative = self::unwrapScalar($alternative);

            if ($alternative === null) {
                continue;
            }

            if (mb_strtolower(trim((string) $alternative)) === $userNormalized) {
                return true;
            }
        }

        return false;
    }

    /**
     * Normalisasi jawaban boolean/string ('true'/'false'/'1'/'0'/'benar'/'salah').
     *
     * @param mixed $value
     */
    protected static function normalizeBooleanAnswer($value): ?bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if ($value === 1 || $value === 1.0) {
            return true;
        }

        if ($value === 0 || $value === 0.0) {
            return false;
        }

        if (!is_scalar($value)) {
            return null;
        }

        return match (mb_strtolower(trim((string) $value))) {
            'true', '1', 'benar', 't', 'yes', 'ya' => true,
            'false', '0', 'salah', 'f', 'no', 'tidak' => false,
            default => null,
        };
    }

    /**
     * Ambil nilai skalar pertama dari array (data lama kadang membungkus jawaban).
     *
     * @param mixed $value
     * @return mixed
     */
    protected static function unwrapScalar($value)
    {
        $guard = 0;

        while (is_array($value) && $guard < 5) {
            $key = array_key_first($value);

            if ($key === null) {
                return null;
            }

            $value = $value[$key];
            $guard++;
        }

        return $value;
    }

    /**
     * Normalisasi options menjadi list [{id, text}] yang tahan data lama.
     *
     * @param mixed $options
     * @return array<int, array{id: string, text: string}>
     */
    protected static function normalizeOptionsList($options): array
    {
        $decoded = $options;
        $guard = 0;

        // Unwrap JSON ter-encode ganda (maks 5 iterasi).
        while (is_string($decoded) && $guard < 5) {
            $trimmed = trim($decoded);

            if ($trimmed === '') {
                break;
            }

            $next = json_decode($decoded, true);

            if ($next === null && json_last_error() !== JSON_ERROR_NONE) {
                break;
            }

            $decoded = $next;
            $guard++;
        }

        if (!is_array($decoded)) {
            return [];
        }

        $result = [];

        // Peta asosiatif {"A": "Jakarta", ...}.
        if (array_keys($decoded) !== range(0, count($decoded) - 1)) {
            foreach ($decoded as $key => $option) {
                if (is_array($option)) {
                    $id = isset($option['id']) ? (string) $option['id'] : strtoupper((string) $key);
                    $text = isset($option['text']) ? (string) $option['text'] : $id;
                } else {
                    $id = strtoupper((string) $key);
                    $text = (string) $option;
                }

                $result[] = ['id' => $id, 'text' => $text];
            }

            return $result;
        }

        foreach ($decoded as $index => $option) {
            if (is_array($option)) {
                $id = isset($option['id']) ? (string) $option['id'] : chr(65 + (int) $index);
                $text = isset($option['text']) ? (string) $option['text'] : $id;
            } else {
                // List string polos: index dipetakan ke huruf A, B, C, ...
                $id = chr(65 + (int) $index);
                $text = (string) $option;
            }

            $result[] = ['id' => $id, 'text' => $text];
        }

        return $result;
    }

    /**
     * Calculate points earned based on answer
     *
     * @param mixed $userAnswer
     * @return float
     */
    public function calculatePoints($userAnswer): float
    {
        if ($this->type === 'essay') {
            // Essay auto-grading if enabled
            if ($this->essay_grading_mode === 'keyword') {
                return $this->gradeEssayByKeywords($userAnswer);
            } elseif ($this->essay_grading_mode === 'similarity') {
                return $this->gradeEssayBySimilarity($userAnswer);
            }
            // Manual grading - return 0 (guru will grade later)
            return 0;
        }

        return $this->checkAnswer($userAnswer) ? $this->points : 0;
    }

    /**
     * Get shuffled options for MCQ questions
     *
     * @return array|null
     */
    public function getShuffledOptions(): ?array
    {
        if ($this->type !== 'mcq_single' && $this->type !== 'mcq_multiple') {
            return null;
        }

        $options = $this->options;
        shuffle($options);

        return $options;
    }

    /**
     * Get shuffled pairs for matching questions
     *
     * @return array|null
     */
    public function getShuffledPairs(): ?array
    {
        if ($this->type !== 'matching') {
            return null;
        }

        $pairs = $this->pairs;

        // Shuffle only the right items
        $leftItems = array_column($pairs, 'left');
        $rightItems = array_column($pairs, 'right');
        shuffle($rightItems);

        return [
            'left' => $leftItems,
            'right' => $rightItems,
        ];
    }

    /**
     * Auto-grade essay by keyword matching
     *
     * @param string $userAnswer
     * @return float
     */
    public function gradeEssayByKeywords(string $userAnswer): float
    {
        if (empty($this->essay_keywords)) {
            return 0;
        }

        $answer = $this->essay_case_sensitive ? $userAnswer : strtolower($userAnswer);
        $foundKeywords = 0;
        $totalPoints = 0;

        foreach ($this->essay_keywords as $index => $keyword) {
            $searchKeyword = $this->essay_case_sensitive ? $keyword : strtolower($keyword);

            // Check if keyword exists in answer
            if (str_contains($answer, $searchKeyword)) {
                $foundKeywords++;
                // Add points for this keyword
                if (isset($this->essay_keyword_points[$index])) {
                    $totalPoints += $this->essay_keyword_points[$index];
                }
            }
        }

        // Don't exceed maximum points for this question
        return min($totalPoints, $this->points);
    }

    /**
     * Auto-grade essay by similarity matching
     *
     * @param string $userAnswer
     * @return float
     */
    public function gradeEssayBySimilarity(string $userAnswer): float
    {
        if (empty($this->essay_model_answer)) {
            return 0;
        }

        $modelAnswer = $this->essay_case_sensitive ? $this->essay_model_answer : strtolower($this->essay_model_answer);
        $answer = $this->essay_case_sensitive ? $userAnswer : strtolower($userAnswer);

        // Calculate similarity percentage using similar_text
        similar_text($modelAnswer, $answer, $percent);

        // Alternative: use levenshtein for shorter texts
        // $distance = levenshtein($modelAnswer, $answer);
        // $maxLen = max(strlen($modelAnswer), strlen($answer));
        // $percent = (1 - $distance / $maxLen) * 100;

        // Calculate points based on similarity percentage
        $earnedPoints = ($percent / 100) * $this->points;

        // Check if meets minimum similarity threshold
        if ($percent < $this->essay_min_similarity) {
            // Below threshold, apply configurable penalty multiplier (default 0.5 = 50% penalty)
            $penalty = $this->essay_similarity_penalty ?? 0.5;
            $earnedPoints = $earnedPoints * $penalty;
        }

        return round($earnedPoints, 2);
    }

    /**
     * Get essay grading mode display name
     */
    public function getEssayGradingModeDisplayAttribute(): string
    {
        return match ($this->essay_grading_mode) {
            'manual' => 'Manual (Guru Review)',
            'keyword' => 'Keyword Matching',
            'similarity' => 'Similarity Matching',
            default => 'Unknown',
        };
    }

    /**
     * Check if essay needs manual grading
     */
    public function needsManualGrading(): bool
    {
        return $this->type === 'essay' && $this->essay_grading_mode === 'manual';
    }

    /**
     * Check if essay has auto-grading enabled
     */
    public function hasAutoGrading(): bool
    {
        return $this->type === 'essay' && in_array($this->essay_grading_mode, ['keyword', 'similarity']);
    }
}
