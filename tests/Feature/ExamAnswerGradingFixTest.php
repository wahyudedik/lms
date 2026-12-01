<?php

namespace Tests\Feature;

use App\Models\Answer;
use App\Models\Course;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\Question;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Konteks minimal: guru + kursus + ujian untuk pengujian penilaian.
 *
 * @return array{0: User, 1: Exam}
 */
function makeGradingExamContext(): array
{
    $guru = User::factory()->create([
        'role' => 'guru',
        'email_verified_at' => now(),
        'is_active' => true,
    ]);

    $course = Course::factory()->create(['instructor_id' => $guru->id]);
    $exam = Exam::factory()->create([
        'course_id' => $course->id,
        'created_by' => $guru->id,
        'pass_score' => 60,
    ]);

    return [$guru, $exam];
}

test('mcq_multiple memakai kunci di correct_answer dan urutan jawaban tidak berpengaruh', function () {
    [$guru, $exam] = makeGradingExamContext();

    $question = Question::factory()->create([
        'exam_id' => $exam->id,
        'type' => 'mcq_multiple',
        'correct_answer' => ['A', 'B'],
        'correct_answer_multiple' => null,
        'points' => 1,
    ]);

    expect($question->checkAnswer(['B', 'A']))->toBeTrue();
    expect($question->checkAnswer(['a', ' b ']))->toBeTrue();
    expect($question->checkAnswer(['A']))->toBeFalse();
    expect($question->checkAnswer(['A', 'B', 'C']))->toBeFalse();
    expect($question->checkAnswer('A'))->toBeFalse();
});

test('mcq_multiple juga memakai kunci di correct_answer_multiple bila tersedia', function () {
    [$guru, $exam] = makeGradingExamContext();

    $question = Question::factory()->create([
        'exam_id' => $exam->id,
        'type' => 'mcq_multiple',
        'correct_answer' => null,
        'correct_answer_multiple' => ['C', 'D'],
        'points' => 1,
    ]);

    expect($question->checkAnswer(['D', 'C']))->toBeTrue();
    expect($question->checkAnswer(['C']))->toBeFalse();

    // Kunci di correct_answer_multiple diprioritaskan bila keduanya terisi.
    $question->update(['correct_answer' => ['A']]);
    expect($question->fresh()->checkAnswer(['D', 'C']))->toBeTrue();
    expect($question->fresh()->checkAnswer(['A']))->toBeFalse();
});

test('mcq_single tetap menilai jawaban string dengan benar', function () {
    [$guru, $exam] = makeGradingExamContext();

    $question = Question::factory()->create([
        'exam_id' => $exam->id,
        'type' => 'mcq_single',
        'correct_answer' => 'A',
    ]);

    expect($question->checkAnswer('A'))->toBeTrue();
    expect($question->checkAnswer('B'))->toBeFalse();

    // Data lama yang menyimpan kunci single sebagai array ['A'].
    $legacy = Question::factory()->create([
        'exam_id' => $exam->id,
        'type' => 'mcq_single',
        'correct_answer' => ['A'],
    ]);

    expect($legacy->checkAnswer('A'))->toBeTrue();
    expect($legacy->checkAnswer(['A']))->toBeTrue();
    expect($legacy->checkAnswer('B'))->toBeFalse();
});

test('finalizeGrading menormalkan points_earned null ke nol', function () {
    [$guru, $exam] = makeGradingExamContext();

    $student = User::factory()->create(['role' => 'siswa', 'is_active' => true]);

    $essay = Question::factory()->create([
        'exam_id' => $exam->id,
        'type' => 'essay',
        'points' => 4,
        'correct_answer' => null,
    ]);

    $mcqA = Question::factory()->create([
        'exam_id' => $exam->id,
        'type' => 'mcq_single',
        'correct_answer' => 'A',
        'points' => 3,
    ]);

    $mcqB = Question::factory()->create([
        'exam_id' => $exam->id,
        'type' => 'mcq_single',
        'correct_answer' => 'B',
        'points' => 3,
    ]);

    $attempt = ExamAttempt::create([
        'exam_id' => $exam->id,
        'user_id' => $student->id,
        'is_guest' => false,
        'status' => 'submitted',
    ]);

    Answer::create([
        'attempt_id' => $attempt->id,
        'question_id' => $essay->id,
        'answer' => 'Jawaban esai',
        'points_earned' => 0,
        'is_correct' => false,
    ]);

    // Soal MCQ belum dinilai / tidak dijawab: points_earned NULL harus = 0.
    Answer::create([
        'attempt_id' => $attempt->id,
        'question_id' => $mcqA->id,
        'answer' => 'A',
        'points_earned' => null,
        'is_correct' => null,
    ]);

    Answer::create([
        'attempt_id' => $attempt->id,
        'question_id' => $mcqB->id,
        'answer' => null,
        'points_earned' => null,
        'is_correct' => null,
    ]);

    $attempt->refresh();
    $attempt->finalizeGrading();
    $attempt->refresh();

    expect((float) $attempt->total_points_earned)->toBe(0.0);
    expect((float) $attempt->total_points_possible)->toBe(10.0);
    expect((float) $attempt->score)->toBe(0.0);
    expect($attempt->status)->toBe('graded');

    // Nilai yang dinilai sebagian menghasilkan rasio earned/possible yang benar.
    $attempt->answers()->where('question_id', $mcqA->id)->update(['points_earned' => 3]);
    $attempt->refresh()->finalizeGrading();
    $attempt->refresh();

    expect((float) $attempt->total_points_earned)->toBe(3.0);
    expect((float) $attempt->score)->toBe(30.0);
});

test('finalizeGrading tetap aman saat total poin mungkin nol', function () {
    [$guru, $exam] = makeGradingExamContext();

    $student = User::factory()->create(['role' => 'siswa', 'is_active' => true]);

    $attempt = ExamAttempt::create([
        'exam_id' => $exam->id,
        'user_id' => $student->id,
        'is_guest' => false,
        'status' => 'submitted',
    ]);

    $attempt->finalizeGrading();
    $attempt->refresh();

    expect((float) $attempt->score)->toBe(0.0);
    expect($attempt->passed)->toBeFalse();
    expect($attempt->status)->toBe('graded');
});
