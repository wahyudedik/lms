<?php

namespace Tests\Feature\Admin;

use App\Models\Course;
use App\Models\Exam;
use App\Models\Question;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Test regresi untuk migration
 * 2026_12_02_000002_fix_question_options_double_encode_and_answers.
 *
 * Fokus:
 * - Unwrap JSON options yang ter-encode ganda (double-encoded).
 * - Sinkronisasi correct_answer berbentuk TEKS opsi menjadi id opsi.
 * - Idempotensi migration.
 */
function runQuestionOptionsFixMigration(): void
{
    /** @var object{up: callable} $migration */
    $migration = require database_path(
        'migrations/2026_12_02_000002_fix_question_options_double_encode_and_answers.php'
    );

    $migration->up();
}

/**
 * Buat konteks guru + kursus + ujian untuk baris `questions`.
 *
 * @return array{0: User, 1: Exam}
 */
function makeQuestionOptionsContext(): array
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
    ]);

    return [$guru, $exam];
}

/**
 * Assert nilai kolom JSON tersimpan sebagai array/list objek (bukan JSON string).
 */
function expectJsonArrayColumn(string $table, int $id, string $column): void
{
    $raw = DB::table($table)->where('id', $id)->value($column);

    expect($raw)->toBeString();

    $decoded = json_decode($raw, true);

    expect($decoded)->toBeArray();
    expect(array_is_list($decoded))->toBeTrue();

    foreach ($decoded as $item) {
        expect($item)->toBeArray();
        expect($item)->toHaveKeys(['id', 'text']);
    }

    // MySQL melaporkan 'STRING' untuk JSON string, SQLite melaporkan 'text'.
    try {
        $type = DB::selectOne(
            "SELECT JSON_TYPE({$column}) AS json_type FROM {$table} WHERE id = ?",
            [$id]
        )->json_type;

        expect(strtoupper((string) $type))->not->toBe('STRING');
        expect(strtolower((string) $type))->not->toBe('text');
    } catch (\Throwable $e) {
        // Driver tanpa dukungan JSON_TYPE: verifikasi array di atas sudah cukup.
    }
}

test('question_bank: options double-encoded di-unwrap menjadi array objek', function () {
    $guru = User::factory()->create(['role' => 'guru', 'is_active' => true]);

    $doubleEncoded = json_encode(json_encode([
        ['id' => 'A', 'text' => 'Jakarta'],
        ['id' => 'B', 'text' => 'Bandung'],
    ], JSON_UNESCAPED_UNICODE), JSON_UNESCAPED_UNICODE);

    $id = DB::table('question_bank')->insertGetId([
        'category_id' => null,
        'created_by' => $guru->id,
        'type' => 'mcq_single',
        'question_text' => 'Ibu kota Indonesia?',
        'difficulty' => 'easy',
        'default_points' => 1,
        'options' => $doubleEncoded,
        'correct_answer' => 'A',
        'is_active' => true,
        'is_verified' => false,
        'is_shared' => false,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    runQuestionOptionsFixMigration();

    expectJsonArrayColumn('question_bank', $id, 'options');

    $options = json_decode(DB::table('question_bank')->where('id', $id)->value('options'), true);
    expect($options)->toBe([
        ['id' => 'A', 'text' => 'Jakarta'],
        ['id' => 'B', 'text' => 'Bandung'],
    ]);
});

test('questions: options double-encoded di-unwrap menjadi array objek', function () {
    [, $exam] = makeQuestionOptionsContext();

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

    runQuestionOptionsFixMigration();

    expectJsonArrayColumn('questions', $id, 'options');

    $options = json_decode(DB::table('questions')->where('id', $id)->value('options'), true);
    expect($options)->toBe([
        ['id' => 'A', 'text' => 'Jakarta'],
        ['id' => 'B', 'text' => 'Bandung'],
    ]);
});

test('correct_answer berbentuk teks opsi disinkronkan ke id opsi', function () {
    [, $exam] = makeQuestionOptionsContext();

    // Opsi legacy array string polos + kunci berupa TEKS opsi.
    $id = DB::table('questions')->insertGetId([
        'exam_id' => $exam->id,
        'type' => 'mcq_single',
        'question_text' => 'Ibu kota Indonesia?',
        'options' => json_encode(['Jakarta', 'Bandung'], JSON_UNESCAPED_UNICODE),
        'correct_answer' => json_encode('Jakarta'),
        'points' => 1,
        'order' => 0,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // Sebelum migration: kunci masih teks ('Jakarta') dan opsi masih list string.
    // Grading sekarang memetakan id huruf <-> teks opsi, sehingga jawaban "A"
    // maupun "Jakarta" sama-sama dinilai benar (dulu "A" salah -> bug produksi).
    $before = Question::find($id);
    expect($before->checkAnswer('A'))->toBeTrue();
    expect($before->checkAnswer('Jakarta'))->toBeTrue();
    expect($before->checkAnswer('B'))->toBeFalse();

    runQuestionOptionsFixMigration();

    $raw = json_decode(DB::table('questions')->where('id', $id)->value('correct_answer'), true);
    expect($raw)->toBe('A');

    $after = Question::find($id);
    expect($after->checkAnswer('A'))->toBeTrue();
    expect($after->checkAnswer('B'))->toBeFalse();

    // Opsi juga ikut dinormalisasi.
    expect($after->options)->toBe([
        ['id' => 'A', 'text' => 'Jakarta'],
        ['id' => 'B', 'text' => 'Bandung'],
    ]);
});

test('question_bank: correct_answer teks opsi juga disinkronkan ke id', function () {
    $guru = User::factory()->create(['role' => 'guru', 'is_active' => true]);

    $id = DB::table('question_bank')->insertGetId([
        'category_id' => null,
        'created_by' => $guru->id,
        'type' => 'mcq_single',
        'question_text' => 'Ibu kota Indonesia?',
        'difficulty' => 'easy',
        'default_points' => 1,
        'options' => json_encode(json_encode(['Jakarta', 'Bandung'], JSON_UNESCAPED_UNICODE)),
        'correct_answer' => '  jakarta ',
        'is_active' => true,
        'is_verified' => false,
        'is_shared' => false,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    runQuestionOptionsFixMigration();

    expect(DB::table('question_bank')->where('id', $id)->value('correct_answer'))->toBe('A');
});

test('mcq_multiple: correct_answer_multiple berupa teks opsi dipetakan per elemen', function () {
    [, $exam] = makeQuestionOptionsContext();

    $id = DB::table('questions')->insertGetId([
        'exam_id' => $exam->id,
        'type' => 'mcq_multiple',
        'question_text' => 'Kota di Pulau Jawa?',
        'options' => json_encode(['Jakarta', 'Bandung', 'Makassar'], JSON_UNESCAPED_UNICODE),
        'correct_answer' => json_encode(['Jakarta', 'Bandung'], JSON_UNESCAPED_UNICODE),
        'correct_answer_multiple' => json_encode(['jakarta', ' bandung '], JSON_UNESCAPED_UNICODE),
        'points' => 1,
        'order' => 0,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    runQuestionOptionsFixMigration();

    expect(json_decode(DB::table('questions')->where('id', $id)->value('correct_answer'), true))
        ->toBe(['A', 'B']);
    expect(json_decode(DB::table('questions')->where('id', $id)->value('correct_answer_multiple'), true))
        ->toBe(['A', 'B']);

    $question = Question::find($id);
    expect($question->checkAnswer(['A', 'B']))->toBeTrue();
    expect($question->checkAnswer(['B', 'A']))->toBeTrue();
    expect($question->checkAnswer(['A', 'C']))->toBeFalse();
});

test('correct_answer yang sudah berupa id huruf tidak berubah', function () {
    [, $exam] = makeQuestionOptionsContext();

    $id = DB::table('questions')->insertGetId([
        'exam_id' => $exam->id,
        'type' => 'mcq_single',
        'question_text' => 'Ibu kota Indonesia?',
        'options' => json_encode(['Jakarta', 'Bandung'], JSON_UNESCAPED_UNICODE),
        'correct_answer' => json_encode('B'),
        'points' => 1,
        'order' => 0,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    runQuestionOptionsFixMigration();

    expect(json_decode(DB::table('questions')->where('id', $id)->value('correct_answer'), true))
        ->toBe('B');
});

test('correct_answer yang tidak cocok dengan opsi mana pun tidak berubah', function () {
    [, $exam] = makeQuestionOptionsContext();

    $id = DB::table('questions')->insertGetId([
        'exam_id' => $exam->id,
        'type' => 'mcq_single',
        'question_text' => 'Ibu kota Indonesia?',
        'options' => json_encode(['Jakarta', 'Bandung'], JSON_UNESCAPED_UNICODE),
        'correct_answer' => json_encode('Surabaya'),
        'points' => 1,
        'order' => 0,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    runQuestionOptionsFixMigration();

    expect(json_decode(DB::table('questions')->where('id', $id)->value('correct_answer'), true))
        ->toBe('Surabaya');
});

test('migration idempoten: dijalankan dua kali tidak mengubah data lebih lanjut', function () {
    $guru = User::factory()->create(['role' => 'guru', 'is_active' => true]);
    [, $exam] = makeQuestionOptionsContext();

    $bankId = DB::table('question_bank')->insertGetId([
        'category_id' => null,
        'created_by' => $guru->id,
        'type' => 'mcq_single',
        'question_text' => 'Ibu kota Indonesia?',
        'difficulty' => 'easy',
        'default_points' => 1,
        'options' => json_encode(json_encode(['Jakarta', 'Bandung'], JSON_UNESCAPED_UNICODE)),
        'correct_answer' => 'Jakarta',
        'is_active' => true,
        'is_verified' => false,
        'is_shared' => false,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $questionId = DB::table('questions')->insertGetId([
        'exam_id' => $exam->id,
        'type' => 'mcq_single',
        'question_text' => 'Ibu kota Indonesia?',
        'options' => json_encode(json_encode(['Jakarta', 'Bandung'], JSON_UNESCAPED_UNICODE)),
        'correct_answer' => json_encode('Jakarta'),
        'points' => 1,
        'order' => 0,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    runQuestionOptionsFixMigration();

    $snapshot = function () use ($bankId, $questionId): array {
        return [
            'bank' => DB::table('question_bank')->where('id', $bankId)
                ->first(['options', 'correct_answer']),
            'question' => DB::table('questions')->where('id', $questionId)
                ->first(['options', 'correct_answer']),
        ];
    };

    $first = $snapshot();

    runQuestionOptionsFixMigration();

    $second = $snapshot();

    expect($second)->toEqual($first);

    expect($first['bank']->correct_answer)->toBe('A');
    expect(json_decode($first['question']->correct_answer, true))->toBe('A');
});
