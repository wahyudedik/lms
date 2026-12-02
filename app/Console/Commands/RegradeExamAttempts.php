<?php

namespace App\Console\Commands;

use App\Models\ExamAttempt;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Hitung ulang penilaian attempt yang sudah submit.
 *
 * Dipakai untuk memulihkan nilai siswa yang terlanjur dinilai salah akibat
 * mismatch ruang nilai (id opsi vs teks opsi). Command ini TIDAK mengubah
 * isi answers.answer — hanya is_correct, points_earned, dan agregat attempt.
 */
class RegradeExamAttempts extends Command
{
    protected $signature = 'exam:regrade
                            {--attempt= : Hanya proses satu attempt (ID)}
                            {--exam= : Proses semua attempt pada exam tertentu (ID)}
                            {--dry-run : Hitung ulang dan tampilkan ringkasan tanpa menulis DB}';

    protected $description = 'Hitung ulang is_correct/points_earned & skor attempt yang sudah submit';

    public function handle(): int
    {
        $isDryRun = (bool) $this->option('dry-run');
        $attemptId = $this->option('attempt');
        $examId = $this->option('exam');

        if ($attemptId !== null && $examId !== null) {
            $this->error('Gunakan salah satu: --attempt=ID atau --exam=ID (jangan keduanya).');

            return self::FAILURE;
        }

        $query = ExamAttempt::query()->whereNotNull('submitted_at');

        if ($attemptId !== null) {
            $query->whereKey((int) $attemptId);
        } elseif ($examId !== null) {
            $query->where('exam_id', (int) $examId);
        }

        $total = (clone $query)->count();

        if ($total === 0) {
            $this->warn('Tidak ada attempt yang cocok untuk diproses.');

            return self::SUCCESS;
        }

        $this->info(($isDryRun ? '[DRY-RUN] ' : '')."Memproses {$total} attempt...");

        $processed = 0;
        $changedAnswers = 0;
        $recoveredPoints = 0.0;
        $changedAttempts = 0;
        $previewRows = [];

        $query->with(['exam'])->chunkById(100, function ($attempts) use (
            $isDryRun,
            $total,
            &$processed,
            &$changedAnswers,
            &$recoveredPoints,
            &$changedAttempts,
            &$previewRows
        ) {
            foreach ($attempts as $attempt) {
                $processed++;

                $before = [
                    'points' => (float) ($attempt->total_points_earned ?? 0),
                    'score' => (float) ($attempt->score ?? 0),
                ];

                $result = $this->regradeAttempt($attempt, $isDryRun);

                $changedAnswers += $result['changed_answers'];
                $recoveredPoints += $result['recovered_points'];

                $attemptChanged = $result['changed_answers'] > 0
                    || abs($before['points'] - $result['total_points_earned']) > 0.0001
                    || abs($before['score'] - $result['score']) > 0.0001;

                if ($attemptChanged) {
                    $changedAttempts++;
                }

                if ($isDryRun && $attemptChanged) {
                    $previewRows[] = [
                        $attempt->id,
                        $attempt->exam_id,
                        $result['changed_answers'],
                        number_format($before['points'], 2),
                        number_format($result['total_points_earned'], 2),
                        number_format($before['score'], 2),
                        number_format($result['score'], 2),
                    ];
                }

                if ($processed % 100 === 0) {
                    $this->line("  ... {$processed}/{$total} attempt diproses");
                }

                // Lepas referensi agar memori stabil pada dataset besar.
                $attempt->unsetRelation('answers');
            }
        });

        if ($isDryRun && $previewRows !== []) {
            $this->table(
                ['Attempt', 'Exam', 'Jawaban Berubah', 'Poin Lama', 'Poin Baru', 'Skor Lama', 'Skor Baru'],
                array_slice($previewRows, 0, 50)
            );

            if (count($previewRows) > 50) {
                $this->line('  ... '.(count($previewRows) - 50).' attempt lain juga berubah.');
            }
        }

        $this->newLine();
        $this->info('Ringkasan:');
        $this->line("  Attempt diproses          : {$processed}");
        $this->line("  Attempt berubah           : {$changedAttempts}");
        $this->line("  Jawaban salah -> benar    : {$changedAnswers}");
        $this->line('  Total poin dipulihkan     : '.number_format($recoveredPoints, 2));

        if ($isDryRun) {
            $this->warn('Dry-run mode: tidak ada perubahan yang disimpan.');
        }

        return self::SUCCESS;
    }

    /**
     * Hitung ulang satu attempt.
     *
     * @return array{changed_answers: int, recovered_points: float, total_points_earned: float, score: float}
     */
    protected function regradeAttempt(ExamAttempt $attempt, bool $isDryRun): array
    {
        $answers = $attempt->answers()->with('question')->get();

        $changedAnswers = 0;
        $recoveredPoints = 0.0;
        $totalPointsEarned = 0.0;
        $totalPointsPossible = 0.0;
        $hasManualEssay = false;

        foreach ($answers as $answer) {
            $question = $answer->question;

            if (! $question) {
                continue;
            }

            $totalPointsPossible += (float) $question->points;

            if ($question->type === 'essay' && $question->needsManualGrading()) {
                // Essay manual: biarkan penilaian guru apa adanya.
                $hasManualEssay = true;
                $totalPointsEarned += (float) ($answer->points_earned ?? 0);
                continue;
            }

            if ($question->type === 'essay') {
                $pointsEarned = (float) $question->calculatePoints($answer->answer ?? '');
                $isCorrect = $pointsEarned == (float) $question->points;
            } else {
                $isCorrect = $question->checkAnswer($answer->answer);
                $pointsEarned = $isCorrect ? (float) $question->points : 0.0;
            }

            $wasCorrect = (bool) $answer->is_correct;
            $oldPoints = (float) ($answer->points_earned ?? 0);

            if (! $wasCorrect && $isCorrect) {
                $changedAnswers++;
            }

            $recoveredPoints += $pointsEarned - $oldPoints;
            $totalPointsEarned += $pointsEarned;

            $answer->is_correct = $isCorrect;
            $answer->points_earned = $pointsEarned;
        }

        $score = $totalPointsPossible > 0
            ? ($totalPointsEarned / $totalPointsPossible) * 100
            : 0.0;

        if (! $isDryRun) {
            DB::transaction(function () use ($attempt, $answers, $totalPointsEarned, $totalPointsPossible, $hasManualEssay) {
                foreach ($answers as $answer) {
                    if ($answer->isDirty(['is_correct', 'points_earned'])) {
                        $answer->save();
                    }
                }

                $attempt->total_points_earned = $totalPointsEarned;
                $attempt->total_points_possible = $totalPointsPossible;

                if ($totalPointsPossible > 0) {
                    $attempt->score = ($totalPointsEarned / $totalPointsPossible) * 100;
                    $attempt->passed = $attempt->score >= $attempt->exam->pass_score;
                } else {
                    $attempt->score = 0;
                    $attempt->passed = false;
                }

                if (! $hasManualEssay) {
                    $attempt->status = 'graded';
                }

                $attempt->save();
            });
        }

        return [
            'changed_answers' => $changedAnswers,
            'recovered_points' => $recoveredPoints,
            'total_points_earned' => $totalPointsEarned,
            'score' => $score,
        ];
    }
}
