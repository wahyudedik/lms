<?php

namespace Tests\Feature;

use App\Models\Answer;
use App\Models\Course;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\Question;
use App\Models\QuestionBank;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/

/**
 * Konteks minimal (guru + kursus + ujian) untuk pengujian normalisasi jawaban.
 *
 * @return array{0: User, 1: Exam}
 */
function makeNormalizationExamContext(array $examState = []): array
{
    $guru = User::factory()->create([
        'role' => 'guru',
        'email_verified_at' => now(),
        'is_active' => true,
    ]);

    $course = Course::factory()->create(['instructor_id' => $guru->id]);

    $exam = Exam::factory()->create(array_merge([
        'course_id' => $course->id,
        'created_by' => $guru->id,
        'pass_score' => 60,
    ], $examState));

    return [$guru, $exam];
}

/**
 * Soal mcq_single dengan opsi [{id, text}] dan kunci berupa id 'A'.
 */
function makeSingleChoiceQuestion(int $examId, string $correctAnswer = 'A', float $points = 10): Question
{
    return Question::factory()->create([
        'exam_id' => $examId,
        'type' => 'mcq_single',
        'options' => [
            ['id' => 'A', 'text' => 'Jakarta'],
            ['id' => 'B', 'text' => 'Bandung'],
            ['id' => 'C', 'text' => 'Surabaya'],
        ],
        'correct_answer' => $correctAnswer,
        'points' => $points,
    ]);
}

/*
|--------------------------------------------------------------------------
| resolveOptionId / resolveOptionText
|--------------------------------------------------------------------------
*/

test('resolveOptionId memetakan id, huruf kecil, teks opsi, dan menolak nilai asing', function () {
    [, $exam] = makeNormalizationExamContext();
    $question = makeSingleChoiceQuestion($exam->id);

    expect($question->resolveOptionId('A'))->toBe('A');
    expect($question->resolveOptionId('a'))->toBe('A');
    expect($question->resolveOptionId(' Jakarta '))->toBe('A');
    expect($question->resolveOptionId('bandung'))->toBe('B');
    expect($question->resolveOptionId('Surabaya'))->toBe('C');

    // Nilai di luar opsi -> null.
    expect($question->resolveOptionId('D'))->toBeNull();
    expect($question->resolveOptionId('Tidak Ada'))->toBeNull();
    expect($question->resolveOptionId(''))->toBeNull();
    expect($question->resolveOptionId(null))->toBeNull();
});

test('resolveOptionId menangani options berupa list string polos dan JSON ter-encode ganda', function () {
    [, $exam] = makeNormalizationExamContext();

    // Opsi list string polos disimpan langsung sebagai JSON array.
    $plain = Question::factory()->create([
        'exam_id' => $exam->id,
        'type' => 'mcq_single',
        'options' => ['Jakarta', 'Bandung'],
        'correct_answer' => 'A',
        'points' => 1,
    ]);

    expect($plain->resolveOptionId('Jakarta'))->toBe('A');
    expect($plain->resolveOptionId('Bandung'))->toBe('B');
    expect($plain->resolveOptionId('A'))->toBe('A');

    // Simulasikan data legacy double-encoded langsung di DB.
    $doubleEncoded = json_encode(json_encode([
        ['id' => 'A', 'text' => 'Jakarta'],
        ['id' => 'B', 'text' => 'Bandung'],
    ], JSON_UNESCAPED_UNICODE), JSON_UNESCAPED_UNICODE);

    $id = DB::table('questions')->insertGetId([
        'exam_id' => $exam->id,
        'type' => 'mcq_single',
        'question_text' => 'Ibu kota Indonesia?',
        'options' => $doubleEncoded,
        'correct_answer' => json_encode('A'),
        'points' => 1,
        'order' => 0,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $legacy = Question::find($id);

    expect($legacy->resolveOptionId('Jakarta'))->toBe('A');
    expect($legacy->resolveOptionId('A'))->toBe('A');
    expect($legacy->checkAnswer('Jakarta'))->toBeTrue();
});

test('resolveOptionText mengembalikan teks opsi untuk id maupun teks', function () {
    [, $exam] = makeNormalizationExamContext();
    $question = makeSingleChoiceQuestion($exam->id);

    expect($question->resolveOptionText('A'))->toBe('Jakarta');
    expect($question->resolveOptionText('jakarta'))->toBe('Jakarta');
    expect($question->resolveOptionText('Bandung'))->toBe('Bandung');
    expect($question->resolveOptionText(null))->toBeNull();

    // Nilai non-opsi (mis. short_answer) dikembalikan apa adanya.
    expect($question->resolveOptionText('Jawaban bebas'))->toBe('Jawaban bebas');
});

/*
|--------------------------------------------------------------------------
| checkAnswer
|--------------------------------------------------------------------------
*/

test('mcq_single menilai benar untuk data sehat maupun mismatch id vs teks', function () {
    [, $exam] = makeNormalizationExamContext();

    $keyedById = makeSingleChoiceQuestion($exam->id, 'A');
    expect($keyedById->checkAnswer('A'))->toBeTrue();
    expect($keyedById->checkAnswer('Jakarta'))->toBeTrue();
    expect($keyedById->checkAnswer('B'))->toBeFalse();
    expect($keyedById->checkAnswer(null))->toBeFalse();

    // Kunci lama disimpan sebagai teks opsi, jawaban dari form berupa id.
    $keyedByText = makeSingleChoiceQuestion($exam->id, 'Jakarta');
    expect($keyedByText->checkAnswer('A'))->toBeTrue();
    expect($keyedByText->checkAnswer('Jakarta'))->toBeTrue();
    expect($keyedByText->checkAnswer('B'))->toBeFalse();
});

test('mcq_multiple menormalkan id maupun teks opsi tanpa terpengaruh urutan', function () {
    [, $exam] = makeNormalizationExamContext();

    $question = Question::factory()->create([
        'exam_id' => $exam->id,
        'type' => 'mcq_multiple',
        'options' => [
            ['id' => 'A', 'text' => 'Jakarta'],
            ['id' => 'B', 'text' => 'Bandung'],
            ['id' => 'C', 'text' => 'Surabaya'],
        ],
        'correct_answer' => ['A', 'B'],
        'correct_answer_multiple' => null,
        'points' => 2,
    ]);

    expect($question->checkAnswer(['A', 'B']))->toBeTrue();
    expect($question->checkAnswer(['B', 'A']))->toBeTrue();
    expect($question->checkAnswer(['Jakarta', 'Bandung']))->toBeTrue();
    expect($question->checkAnswer(['Bandung', 'Jakarta']))->toBeTrue();
    // Campuran id dan teks.
    expect($question->checkAnswer(['A', 'Bandung']))->toBeTrue();
    expect($question->checkAnswer(['A']))->toBeFalse();
    expect($question->checkAnswer(['A', 'B', 'C']))->toBeFalse();
});

test('matching mendukung format UI {index: rightText} dan format lama', function () {
    [, $exam] = makeNormalizationExamContext();

    $question = Question::factory()->create([
        'exam_id' => $exam->id,
        'type' => 'matching',
        'pairs' => [
            ['left' => 'Satu', 'right' => 'One'],
            ['left' => 'Dua', 'right' => 'Two'],
        ],
        'correct_answer' => null,
        'points' => 2,
    ]);

    // Format UI nyata: object {pairIndex: rightText}.
    expect($question->checkAnswer([0 => 'One', 1 => 'Two']))->toBeTrue();
    expect($question->checkAnswer([0 => 'one', 1 => 'TWO']))->toBeTrue();
    expect($question->checkAnswer([0 => 'Two', 1 => 'One']))->toBeFalse();
    expect($question->checkAnswer([0 => 'One']))->toBeFalse();

    // Format lama [{left, right}, ...].
    expect($question->checkAnswer([
        ['left' => 'Satu', 'right' => 'One'],
        ['left' => 'Dua', 'right' => 'Two'],
    ]))->toBeTrue();

    expect($question->checkAnswer([
        ['left' => 'Satu', 'right' => 'Two'],
        ['left' => 'Dua', 'right' => 'One'],
    ]))->toBeFalse();

    expect($question->checkAnswer([]))->toBeFalse();
});

test('true_false menormalkan boolean, angka, dan istilah benar/salah', function () {
    [, $exam] = makeNormalizationExamContext();

    $trueQuestion = Question::factory()->create([
        'exam_id' => $exam->id,
        'type' => 'true_false',
        'options' => null,
        'correct_answer' => 'true',
        'points' => 1,
    ]);

    expect($trueQuestion->checkAnswer('true'))->toBeTrue();
    expect($trueQuestion->checkAnswer(true))->toBeTrue();
    expect($trueQuestion->checkAnswer('1'))->toBeTrue();
    expect($trueQuestion->checkAnswer('benar'))->toBeTrue();
    expect($trueQuestion->checkAnswer('TRUE'))->toBeTrue();
    expect($trueQuestion->checkAnswer('false'))->toBeFalse();

    $falseQuestion = Question::factory()->create([
        'exam_id' => $exam->id,
        'type' => 'true_false',
        'options' => null,
        'correct_answer' => 'salah',
        'points' => 1,
    ]);

    expect($falseQuestion->checkAnswer('0'))->toBeTrue();
    expect($falseQuestion->checkAnswer(false))->toBeTrue();
    expect($falseQuestion->checkAnswer('Salah'))->toBeTrue();
    expect($falseQuestion->checkAnswer('true'))->toBeFalse();
});

test('short_answer mengabaikan spasi/huruf besar dan mendukung daftar alternatif', function () {
    [, $exam] = makeNormalizationExamContext();

    $question = Question::factory()->create([
        'exam_id' => $exam->id,
        'type' => 'short_answer',
        'options' => null,
        'correct_answer' => 'Jakarta',
        'points' => 1,
    ]);

    expect($question->checkAnswer('  JAKARTA '))->toBeTrue();
    expect($question->checkAnswer('jakarta'))->toBeTrue();
    expect($question->checkAnswer('Bandung'))->toBeFalse();

    $alternatives = Question::factory()->create([
        'exam_id' => $exam->id,
        'type' => 'short_answer',
        'options' => null,
        'correct_answer' => ['Jakarta', 'DKI Jakarta'],
        'points' => 1,
    ]);

    expect($alternatives->checkAnswer('dki jakarta'))->toBeTrue();
    expect($alternatives->checkAnswer('JAKARTA'))->toBeTrue();
    expect($alternatives->checkAnswer('Bogor'))->toBeFalse();
});

test('essay tidak pernah dinilai benar otomatis', function () {
    [, $exam] = makeNormalizationExamContext();

    $question = Question::factory()->create([
        'exam_id' => $exam->id,
        'type' => 'essay',
        'options' => null,
        'correct_answer' => 'apapun',
        'points' => 5,
        'essay_grading_mode' => 'manual',
    ]);

    expect($question->checkAnswer('apapun'))->toBeFalse();
    expect($question->checkAnswer('jawaban lain'))->toBeFalse();
});

/*
|--------------------------------------------------------------------------
| normalizeAnswerForStorage
|--------------------------------------------------------------------------
*/

test('normalizeAnswerForStorage mengubah jawaban ke representasi kanonik', function () {
    [, $exam] = makeNormalizationExamContext();

    $single = makeSingleChoiceQuestion($exam->id);
    expect($single->normalizeAnswerForStorage('Jakarta'))->toBe('A');
    expect($single->normalizeAnswerForStorage('a'))->toBe('A');
    expect($single->normalizeAnswerForStorage('A'))->toBe('A');

    $multiple = Question::factory()->create([
        'exam_id' => $exam->id,
        'type' => 'mcq_multiple',
        'options' => [
            ['id' => 'A', 'text' => 'Jakarta'],
            ['id' => 'B', 'text' => 'Bandung'],
            ['id' => 'C', 'text' => 'Surabaya'],
        ],
        'correct_answer' => ['A', 'B'],
        'points' => 2,
    ]);

    expect($multiple->normalizeAnswerForStorage(['Jakarta', 'bandung']))
        ->toBe(['A', 'B']);
    expect($multiple->normalizeAnswerForStorage('Surabaya'))->toBe(['C']);

    $trueFalse = Question::factory()->create([
        'exam_id' => $exam->id,
        'type' => 'true_false',
        'options' => null,
        'correct_answer' => 'true',
        'points' => 1,
    ]);

    expect($trueFalse->normalizeAnswerForStorage('benar'))->toBe('true');
    expect($trueFalse->normalizeAnswerForStorage('salah'))->toBe('false');

    // Tipe non-MCQ dibiarkan apa adanya.
    $matching = Question::factory()->create([
        'exam_id' => $exam->id,
        'type' => 'matching',
        'pairs' => [['left' => 'Satu', 'right' => 'One']],
        'correct_answer' => null,
        'points' => 1,
    ]);

    expect($matching->normalizeAnswerForStorage([0 => 'One']))->toBe([0 => 'One']);
});

/*
|--------------------------------------------------------------------------
| QuestionBank::cloneToExam
|--------------------------------------------------------------------------
*/

test('cloneToExam menormalkan kunci mcq_single dari teks opsi menjadi id', function () {
    [$guru, $exam] = makeNormalizationExamContext();

    $bank = QuestionBank::create([
        'created_by' => $guru->id,
        'type' => 'mcq_single',
        'question_text' => 'Ibu kota Indonesia?',
        'difficulty' => 'easy',
        'default_points' => 5,
        'options' => ['Jakarta', 'Bandung'],
        // Kunci lama berupa teks opsi.
        'correct_answer' => 'Jakarta',
        'essay_grading_mode' => 'manual',
        'is_active' => true,
    ]);

    $clone = $bank->cloneToExam($exam->id, 1, 5);

    expect($clone->fresh()->correct_answer)->toBe('A');
    expect($clone->fresh()->checkAnswer('A'))->toBeTrue();
    expect($clone->fresh()->checkAnswer('Jakarta'))->toBeTrue();
    expect($clone->fresh()->checkAnswer('B'))->toBeFalse();
});

test('cloneToExam menormalkan correct_answer_multiple menjadi id', function () {
    [$guru, $exam] = makeNormalizationExamContext();

    $bank = QuestionBank::create([
        'created_by' => $guru->id,
        'type' => 'mcq_multiple',
        'question_text' => 'Kota di Pulau Jawa?',
        'difficulty' => 'easy',
        'default_points' => 4,
        'options' => [
            ['id' => 'A', 'text' => 'Jakarta'],
            ['id' => 'B', 'text' => 'Bandung'],
            ['id' => 'C', 'text' => 'Makassar'],
        ],
        'correct_answer' => null,
        'correct_answer_multiple' => ['Jakarta', 'Bandung'],
        'essay_grading_mode' => 'manual',
        'is_active' => true,
    ]);

    $clone = $bank->cloneToExam($exam->id, 1, 4);

    expect($clone->fresh()->correct_answer_multiple)->toBe(['A', 'B']);
    expect($clone->fresh()->checkAnswer(['A', 'B']))->toBeTrue();
    expect($clone->fresh()->checkAnswer(['Jakarta', 'Bandung']))->toBeTrue();
    expect($clone->fresh()->checkAnswer(['A']))->toBeFalse();
});

/*
|--------------------------------------------------------------------------
| End-to-end saveAnswer: normalisasi saat menyimpan
|--------------------------------------------------------------------------
*/

test('saveAnswer siswa menyimpan id opsi walaupun form mengirim teks opsi', function () {
    [, $exam] = makeNormalizationExamContext();
    $student = User::factory()->create(['role' => 'siswa', 'is_active' => true]);

    $question = makeSingleChoiceQuestion($exam->id, 'A', 10);

    $attempt = ExamAttempt::create([
        'exam_id' => $exam->id,
        'user_id' => $student->id,
        'is_guest' => false,
    ]);
    $attempt->start();

    $this->actingAs($student);

    $response = $this->postJson(route('siswa.exams.save-answer', $attempt), [
        'question_id' => $question->id,
        'answer' => 'Jakarta',
    ]);

    $response->assertOk();
    $response->assertJson(['success' => true]);

    $stored = Answer::where('attempt_id', $attempt->id)
        ->where('question_id', $question->id)
        ->firstOrFail();

    expect($stored->answer)->toBe('A');

    // Submit -> autoGrade memakai kunci yang ternormalisasi.
    $this->post(route('siswa.exams.submit', $attempt));

    $attempt->refresh();
    $stored->refresh();

    expect($stored->is_correct)->toBeTrue();
    expect((float) $stored->points_earned)->toBe(10.0);
    expect((float) $attempt->score)->toBe(100.0);
    expect($attempt->passed)->toBeTrue();
});

test('saveAnswer guest menyimpan id opsi dan submit menilai benar', function () {
    [, $exam] = makeNormalizationExamContext();
    $question = makeSingleChoiceQuestion($exam->id, 'A', 10);

    $attempt = ExamAttempt::create([
        'exam_id' => $exam->id,
        'user_id' => null,
        'is_guest' => true,
        'guest_name' => 'Tamu',
        'guest_email' => 'tamu@example.test',
        'guest_token' => 'guest-token-normalisasi',
        'status' => 'in_progress',
        'started_at' => now(),
    ]);

    session(['guest_attempt_token' => 'guest-token-normalisasi']);

    $response = $this->postJson(route('guest.exams.save-answer', $attempt->id), [
        'question_id' => $question->id,
        'answer' => 'Jakarta',
    ]);

    $response->assertOk();
    $response->assertJson(['success' => true]);

    $stored = Answer::where('attempt_id', $attempt->id)
        ->where('question_id', $question->id)
        ->firstOrFail();

    expect($stored->answer)->toBe('A');

    $this->post(route('guest.exams.submit', $attempt->id));

    $attempt->refresh();
    $stored->refresh();

    expect($stored->is_correct)->toBeTrue();
    expect((float) $stored->points_earned)->toBe(10.0);
    expect((float) $attempt->score)->toBe(100.0);
});

/*
|--------------------------------------------------------------------------
| Command exam:regrade
|--------------------------------------------------------------------------
*/

test('exam:regrade --dry-run tidak mengubah DB, run nyata memperbaiki nilai', function () {
    [, $exam] = makeNormalizationExamContext();
    $student = User::factory()->create(['role' => 'siswa', 'is_active' => true]);

    $question = makeSingleChoiceQuestion($exam->id, 'A', 10);

    $attempt = ExamAttempt::create([
        'exam_id' => $exam->id,
        'user_id' => $student->id,
        'is_guest' => false,
        'status' => 'submitted',
        'submitted_at' => now(),
        'score' => 0,
        'total_points_earned' => 0,
        'total_points_possible' => 10,
        'passed' => false,
    ]);

    // Simulasi attempt lama: jawaban tersimpan sebagai teks opsi & dinilai salah.
    $answer = Answer::create([
        'attempt_id' => $attempt->id,
        'question_id' => $question->id,
        'answer' => 'Jakarta',
        'is_correct' => false,
        'points_earned' => 0,
    ]);

    $answerId = $answer->id;

    $this->artisan('exam:regrade', [
        '--attempt' => $attempt->id,
        '--dry-run' => true,
    ])->assertSuccessful();

    // Dry-run tidak boleh menulis apa pun.
    $unchanged = Answer::find($answerId);
    expect($unchanged->is_correct)->toBeFalse();
    expect((float) $unchanged->points_earned)->toBe(0.0);
    expect((float) $attempt->fresh()->score)->toBe(0.0);

    $this->artisan('exam:regrade', [
        '--attempt' => $attempt->id,
    ])->assertSuccessful();

    $fixed = Answer::find($answerId);
    $attempt->refresh();

    expect($fixed->is_correct)->toBeTrue();
    expect((float) $fixed->points_earned)->toBe(10.0);
    expect((float) $attempt->score)->toBe(100.0);
    expect($attempt->passed)->toBeTrue();
    expect($attempt->status)->toBe('graded');

    // Isi jawaban tidak boleh diubah oleh command.
    expect($fixed->answer)->toBe('Jakarta');
});

test('exam:regrade menolak penggunaan --attempt dan --exam bersamaan', function () {
    $this->artisan('exam:regrade', [
        '--attempt' => 1,
        '--exam' => 2,
    ])->assertFailed();
});

/*
|--------------------------------------------------------------------------
| Review views: tampilkan teks opsi, bukan huruf mentah / "Not determined"
|--------------------------------------------------------------------------
*/

test('review siswa menampilkan teks opsi kunci dan jawaban pengguna', function () {
    [, $exam] = makeNormalizationExamContext([
        'show_correct_answers' => true,
        'show_results_immediately' => true,
    ]);
    $student = User::factory()->create(['role' => 'siswa', 'is_active' => true]);

    $question = makeSingleChoiceQuestion($exam->id, 'A', 10);

    $attempt = ExamAttempt::create([
        'exam_id' => $exam->id,
        'user_id' => $student->id,
        'is_guest' => false,
        'status' => 'graded',
        'submitted_at' => now(),
        'score' => 100,
        'total_points_earned' => 10,
        'total_points_possible' => 10,
        'passed' => true,
    ]);

    Answer::create([
        'attempt_id' => $attempt->id,
        'question_id' => $question->id,
        'answer' => 'A',
        'is_correct' => true,
        'points_earned' => 10,
    ]);

    $this->actingAs($student);

    $response = $this->get(route('siswa.exams.review-attempt', $attempt));

    $response->assertOk();
    $response->assertSee('Jakarta');
    $response->assertDontSee('Not determined');
});

test('review guest menampilkan teks opsi kunci', function () {
    [, $exam] = makeNormalizationExamContext([
        'show_correct_answers' => true,
        'show_results_immediately' => true,
    ]);

    $question = makeSingleChoiceQuestion($exam->id, 'A', 10);

    $attempt = ExamAttempt::create([
        'exam_id' => $exam->id,
        'user_id' => null,
        'is_guest' => true,
        'guest_name' => 'Tamu',
        'guest_email' => 'tamu@example.test',
        'guest_token' => 'guest-review-token',
        'status' => 'graded',
        'submitted_at' => now(),
        'score' => 100,
        'total_points_earned' => 10,
        'total_points_possible' => 10,
        'passed' => true,
    ]);

    Answer::create([
        'attempt_id' => $attempt->id,
        'question_id' => $question->id,
        'answer' => 'A',
        'is_correct' => true,
        'points_earned' => 10,
    ]);

    session(['guest_attempt_token' => 'guest-review-token']);

    $response = $this->get(route('guest.exams.review', $attempt->id));

    $response->assertOk();
    $response->assertSee('Jakarta');
    $response->assertDontSee('Not determined');
});
