<?php

namespace Tests\Feature\Admin;

use App\Exports\QuestionBankTemplateExport;
use App\Imports\QuestionBankImport;
use App\Models\Answer;
use App\Models\Course;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\QuestionBank;
use App\Models\QuestionBankImportHistory;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/

/**
 * Bangun file XLSX nyata berdasarkan headings template.
 *
 * @param  array<int, array<string, mixed>>  $rows  baris assoc (kolom => nilai)
 */
function questionBankImportCreatePath(array $rows): string
{
    $columns = QuestionBankTemplateExport::COLUMNS;

    $sheetRows = [$columns];
    foreach ($rows as $row) {
        $sheetRows[] = array_map(fn ($column) => $row[$column] ?? null, $columns);
    }

    $spreadsheet = new Spreadsheet;
    $spreadsheet->getActiveSheet()->fromArray($sheetRows, null, 'A1');

    $path = tempnam(sys_get_temp_dir(), 'qb_import_') . '.xlsx';
    (new Xlsx($spreadsheet))->save($path);

    return $path;
}

function questionBankImportCreateUploadFile(array $rows): UploadedFile
{
    $path = questionBankImportCreatePath($rows);

    return new UploadedFile(
        $path,
        'question-bank-import.xlsx',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        null,
        true
    );
}

function questionBankImportAdmin(): User
{
    return User::factory()->create([
        'role' => 'admin',
        'email_verified_at' => now(),
        'is_active' => true,
    ]);
}

/**
 * Baris valid minimal untuk tipe tertentu.
 */
function questionBankImportValidRow(string $type = 'mcq_single'): array
{
    $base = [
        'difficulty' => 'easy',
        'question_text' => 'Soal contoh valid',
        'default_points' => '1',
    ];

    return match ($type) {
        'mcq_single' => $base + [
            'type' => 'mcq_single',
            'option_a' => 'Satu',
            'option_b' => 'Dua',
            'correct_answer' => 'A',
        ],
        'mcq_multiple' => $base + [
            'type' => 'mcq_multiple',
            'option_a' => 'Satu',
            'option_b' => 'Dua',
            'correct_answers' => 'A,B',
        ],
        'matching' => $base + [
            'type' => 'matching',
            'pair1_left' => 'Kiri 1',
            'pair1_right' => 'Kanan 1',
            'pair2_left' => 'Kiri 2',
            'pair2_right' => 'Kanan 2',
        ],
        'essay' => $base + [
            'type' => 'essay',
        ],
        default => $base + ['type' => $type],
    };
}

/*
|--------------------------------------------------------------------------
| P0-1: Dry-run pre-check tidak menulis DB
|--------------------------------------------------------------------------
*/

test('validateImport dry-run tidak menambah data question_bank tetapi mengembalikan statistik', function () {
    $admin = questionBankImportAdmin();
    $this->actingAs($admin);

    $file = questionBankImportCreateUploadFile([
        questionBankImportValidRow('mcq_single'),
        // Baris invalid: mcq_single tanpa correct_answer
        [
            'type' => 'mcq_single',
            'difficulty' => 'easy',
            'question_text' => 'Tanpa jawaban',
            'default_points' => '1',
            'option_a' => 'A',
            'option_b' => 'B',
        ],
    ]);

    $before = QuestionBank::count();

    $response = $this->postJson(route('admin.question-bank.validate-import'), [
        'file' => $file,
    ]);

    $response->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('validation.valid_rows', 1)
        ->assertJsonPath('validation.invalid_rows', 1);

    // Kunci perbaikan: pre-check TIDAK boleh menulis apa pun.
    expect(QuestionBank::count())->toBe($before);
    // Dan tidak membuat record riwayat import.
    expect(QuestionBankImportHistory::count())->toBe(0);
});

/*
|--------------------------------------------------------------------------
| P0-1: Import sungguhan menyimpan tepat sekali
|--------------------------------------------------------------------------
*/

test('import menyimpan soal tepat sekali (tidak ganda)', function () {
    $admin = questionBankImportAdmin();
    $this->actingAs($admin);

    $file = questionBankImportCreateUploadFile([
        questionBankImportValidRow('mcq_single'),
    ]);

    $this->post(route('admin.question-bank.import'), ['file' => $file])
        ->assertRedirect();

    expect(QuestionBank::count())->toBe(1);

    // Riwayat import tersimpan dan total_rows terisi.
    $history = QuestionBankImportHistory::first();
    expect($history)->not->toBeNull();
    expect($history->status)->toBe('completed');
    expect($history->imported_count)->toBe(1);
    expect($history->total_rows)->toBe(1);
});

/*
|--------------------------------------------------------------------------
| P0-2: Setiap baris contoh template punya jumlah sel == jumlah heading
|--------------------------------------------------------------------------
*/

test('setiap baris contoh template memiliki jumlah sel sama dengan headings', function () {
    $export = new QuestionBankTemplateExport();
    $headings = $export->headings();
    $rows = $export->array();

    expect($rows)->not->toBeEmpty();

    foreach ($rows as $index => $row) {
        expect(count($row))->toBe(
            count($headings),
            'Baris contoh ke-' . ($index + 1) . ' memiliki jumlah sel berbeda dari headings'
        );
    }
});

test('template essay memiliki default_points 5 dan explanation terisi', function () {
    $export = new QuestionBankTemplateExport();
    $headings = $export->headings();
    $rows = $export->array();

    $typeIndex = array_search('type', $headings, true);
    $pointsIndex = array_search('default_points', $headings, true);
    $explanationIndex = array_search('explanation', $headings, true);

    $essayRows = array_filter($rows, fn ($row) => $row[$typeIndex] === 'essay');

    expect($essayRows)->not->toBeEmpty();

    foreach ($essayRows as $row) {
        expect($row[$pointsIndex])->toBe('5');
        expect($row[$explanationIndex])->not->toBe('');
    }
});

/*
|--------------------------------------------------------------------------
| P0-3: Validasi per tipe soal
|--------------------------------------------------------------------------
*/

test('mcq_single tanpa correct_answer menghasilkan error dan tidak tersimpan', function () {
    $admin = questionBankImportAdmin();
    Auth::login($admin);

    $path = questionBankImportCreatePath([
        [
            'type' => 'mcq_single',
            'difficulty' => 'easy',
            'question_text' => 'Tanpa jawaban benar',
            'default_points' => '1',
            'option_a' => 'A',
            'option_b' => 'B',
        ],
    ]);

    $import = new QuestionBankImport();
    Excel::import($import, $path);

    $stats = $import->getStats();

    expect($stats['imported'])->toBe(0);
    expect($stats['skipped'])->toBe(1);
    expect($stats['errors'])->toHaveCount(1);
    expect($stats['errors'][0])->toContain('Baris 2');
    expect($stats['errors'][0])->toContain('correct_answer');
    expect(QuestionBank::count())->toBe(0);
});

test('mcq_multiple tanpa jawaban menghasilkan error', function () {
    $admin = questionBankImportAdmin();
    Auth::login($admin);

    $path = questionBankImportCreatePath([
        [
            'type' => 'mcq_multiple',
            'difficulty' => 'easy',
            'question_text' => 'Tanpa jawaban benar',
            'default_points' => '1',
            'option_a' => 'A',
            'option_b' => 'B',
        ],
    ]);

    $import = new QuestionBankImport();
    Excel::import($import, $path);

    $stats = $import->getStats();

    expect($stats['imported'])->toBe(0);
    expect($stats['skipped'])->toBe(1);
    expect($stats['errors'][0])->toContain('correct_answers');
    expect(QuestionBank::count())->toBe(0);
});

test('matching dengan kurang dari 2 pasangan menghasilkan error', function () {
    $admin = questionBankImportAdmin();
    Auth::login($admin);

    $path = questionBankImportCreatePath([
        [
            'type' => 'matching',
            'difficulty' => 'easy',
            'question_text' => 'Hanya satu pasangan',
            'default_points' => '1',
            'pair1_left' => 'Kiri',
            'pair1_right' => 'Kanan',
        ],
    ]);

    $import = new QuestionBankImport();
    Excel::import($import, $path);

    $stats = $import->getStats();

    expect($stats['imported'])->toBe(0);
    expect($stats['skipped'])->toBe(1);
    expect($stats['errors'][0])->toContain('pair1_left');
    expect(QuestionBank::count())->toBe(0);
});

test('essay tanpa jawaban benar tetap tersimpan', function () {
    $admin = questionBankImportAdmin();
    Auth::login($admin);

    $path = questionBankImportCreatePath([
        questionBankImportValidRow('essay'),
    ]);

    $import = new QuestionBankImport();
    Excel::import($import, $path);

    $stats = $import->getStats();

    expect($stats['imported'])->toBe(1);
    expect($stats['skipped'])->toBe(0);
    expect(QuestionBank::count())->toBe(1);
});

/*
|--------------------------------------------------------------------------
| P1-4: Skema CSV == XLSX
|--------------------------------------------------------------------------
*/

test('headings CSV template sama persis dengan headings XLSX', function () {
    $admin = questionBankImportAdmin();
    $this->actingAs($admin);

    $response = $this->get(route('admin.question-bank.download-template', ['format' => 'csv']));
    $response->assertOk();

    $content = $response->getContent();
    $firstLine = strtok($content, "\n");
    $csvHeadings = str_getcsv(trim($firstLine));

    $xlsxHeadings = (new QuestionBankTemplateExport())->headings();

    expect($csvHeadings)->toBe($xlsxHeadings);
    expect($xlsxHeadings)->toContain('pair1_left', 'pair3_right');
});

/*
|--------------------------------------------------------------------------
| P1-5: markAsCompleted mengisi total_rows
|--------------------------------------------------------------------------
*/

/*
|--------------------------------------------------------------------------
| Halaman index + modal import tetap dapat dirender
|--------------------------------------------------------------------------
*/

test('halaman question bank menampilkan panduan import dan daftar kategori', function () {
    $admin = questionBankImportAdmin();
    $this->actingAs($admin);

    \App\Models\QuestionBankCategory::create([
        'name' => 'Matematika',
        'slug' => 'matematika',
        'is_active' => true,
    ]);

    $response = $this->get(route('admin.question-bank.index'));

    $response->assertOk();
    $response->assertSee('Matematika', false);
    $response->assertSee('Kategori yang tidak ada akan dibuat otomatis', false);
    $response->assertSee('HAPUS semua baris contoh', false);
    $response->assertSee('MENAMBAH soal baru', false);
    $response->assertSee('Pre-check (tidak menyimpan)', false);
});

test('halaman riwayat import menampilkan auto-refresh saat ada import pending', function () {
    $admin = questionBankImportAdmin();
    $this->actingAs($admin);

    QuestionBankImportHistory::create([
        'user_id' => $admin->id,
        'filename' => 'pending.xlsx',
        'file_size' => 512,
        'status' => 'pending',
    ]);

    $response = $this->get(route('admin.question-bank.import-history'));

    $response->assertOk();
    $response->assertSee('diperbarui otomatis setiap 5 detik', false);
});

test('markAsCompleted mengisi total_rows dan success rate', function () {
    $admin = questionBankImportAdmin();

    $history = QuestionBankImportHistory::create([
        'user_id' => $admin->id,
        'filename' => 'import.xlsx',
        'file_size' => 1024,
        'status' => 'processing',
        'started_at' => now()->subSeconds(5),
    ]);

    $history->markAsCompleted([
        'imported' => 3,
        'skipped' => 1,
        'errors' => ['Baris 4 (correct_answer) — Soal pilihan ganda wajib memiliki jawaban benar.'],
        'total' => 4,
    ]);

    $history->refresh();

    expect($history->total_rows)->toBe(4);
    expect($history->imported_count)->toBe(3);
    expect($history->skipped_count)->toBe(1);
    expect($history->error_count)->toBe(1);
    expect($history->success_rate)->toBe(75.0);
});

/*
|--------------------------------------------------------------------------
| P0 BLOCKER: opsi import harus berformat [{id, text}] agar grading benar
|--------------------------------------------------------------------------
*/

/**
 * Bangun konteks ujian minimal untuk pengujian clone + grading.
 *
 * @return array{0: User, 1: Exam}
 */
function questionBankImportExamContext(): array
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
        'shuffle_options' => false,
    ]);

    return [$guru, $exam];
}

test('import mcq_single menyimpan opsi berformat id+text dan kunci berupa huruf', function () {
    $admin = questionBankImportAdmin();
    Auth::login($admin);

    $path = questionBankImportCreatePath([
        [
            'type' => 'mcq_single',
            'difficulty' => 'easy',
            'question_text' => 'Ibu kota Indonesia?',
            'default_points' => '1',
            'option_a' => 'Jakarta',
            'option_b' => 'Bandung',
            'option_c' => 'Surabaya',
            'correct_answer' => 'A',
        ],
    ]);

    $import = new QuestionBankImport();
    Excel::import($import, $path);

    $stats = $import->getStats();
    expect($stats['imported'])->toBe(1);

    $question = QuestionBank::firstOrFail();

    // Format opsi harus identik dengan jalur input manual: [['id'=>'A','text'=>...], ...]
    expect($question->options)->toBe([
        ['id' => 'A', 'text' => 'Jakarta'],
        ['id' => 'B', 'text' => 'Bandung'],
        ['id' => 'C', 'text' => 'Surabaya'],
    ]);
    expect($question->correct_answer)->toBe('A');
});

test('grading e2e: soal hasil import yang di-clone ke ujian bernilai benar (bukan 0)', function () {
    $admin = questionBankImportAdmin();
    Auth::login($admin);

    $path = questionBankImportCreatePath([
        [
            'type' => 'mcq_single',
            'difficulty' => 'easy',
            'question_text' => 'Ibu kota Indonesia?',
            'default_points' => '4',
            'option_a' => 'Jakarta',
            'option_b' => 'Bandung',
            'option_c' => 'Surabaya',
            'correct_answer' => 'A',
        ],
    ]);

    $import = new QuestionBankImport();
    Excel::import($import, $path);

    $bankQuestion = QuestionBank::firstOrFail();

    [$guru, $exam] = questionBankImportExamContext();

    $question = $bankQuestion->cloneToExam($exam->id, 1, 4);

    // Opsi hasil clone tetap berformat [{id, text}]
    expect($question->fresh()->options)->toBe($bankQuestion->options);
    expect($question->fresh()->correct_answer)->toBe('A');

    // Simulasi nilai yang dikirim form ujian: take.blade.php mengirim $optionId (huruf),
    // karena opsi sudah berbentuk array.
    $optionIdSubmittedByView = $question->options[0]['id'];
    expect($optionIdSubmittedByView)->toBe('A');

    $student = User::factory()->create(['role' => 'siswa', 'is_active' => true]);

    $attempt = ExamAttempt::create([
        'exam_id' => $exam->id,
        'user_id' => $student->id,
        'is_guest' => false,
        'status' => 'submitted',
    ]);

    Answer::create([
        'attempt_id' => $attempt->id,
        'question_id' => $question->id,
        'answer' => $optionIdSubmittedByView,
    ]);

    // Penilaian otomatis MCQ terjadi di autoGrade() (memanggil Question::checkAnswer()).
    $attempt->refresh()->autoGrade();
    $attempt->refresh();

    $answer = $attempt->answers()->where('question_id', $question->id)->first();

    expect($answer->is_correct)->toBeTrue();
    expect((float) $answer->points_earned)->toBe(4.0);
    expect((float) $attempt->score)->toBe(100.0);
    expect($attempt->passed)->toBeTrue();

    // Kontrak checkAnswer() untuk jawaban yang benar
    expect($question->fresh()->checkAnswer('A'))->toBeTrue();
    expect($question->fresh()->checkAnswer('B'))->toBeFalse();

    // Jawaban berupa TEKS opsi kini juga dinilai benar: form lama mengirim teks
    // opsi sedangkan kunci berupa id, sehingga terjadi mismatch ruang nilai.
    // Baseline bug lama mengunci 'Jakarta' => false; assertion diperbarui
    // karena perilaku itu justru sumber bug "jawaban benar dinilai salah".
    expect($question->fresh()->checkAnswer('Jakarta'))->toBeTrue();
    expect($question->fresh()->checkAnswer('Bandung'))->toBeFalse();
});

test('import mcq_multiple menyimpan opsi id+text dan kunci multi-jawaban tetap huruf', function () {
    $admin = questionBankImportAdmin();
    Auth::login($admin);

    $path = questionBankImportCreatePath([
        [
            'type' => 'mcq_multiple',
            'difficulty' => 'easy',
            'question_text' => 'Manakah bilangan genap?',
            'default_points' => '2',
            'option_a' => '2',
            'option_b' => '3',
            'option_c' => '4',
            'correct_answers' => 'A,C',
        ],
    ]);

    $import = new QuestionBankImport();
    Excel::import($import, $path);

    $question = QuestionBank::firstOrFail();

    expect($question->options)->toBe([
        ['id' => 'A', 'text' => '2'],
        ['id' => 'B', 'text' => '3'],
        ['id' => 'C', 'text' => '4'],
    ]);
    expect($question->correct_answer_multiple)->toBe(['A', 'C']);

    $clone = $question->cloneToExam(Exam::factory()->create()->id, 1, 2);
    expect($clone->fresh()->checkAnswer(['C', 'A']))->toBeTrue();
    expect($clone->fresh()->checkAnswer(['A']))->toBeFalse();
});

/*
|--------------------------------------------------------------------------
| P0 XSS: question_text & explanation disanitasi
|--------------------------------------------------------------------------
*/

test('question_text dan explanation hasil import tersimpan tanpa tag script', function () {
    $admin = questionBankImportAdmin();
    Auth::login($admin);

    $path = questionBankImportCreatePath([
        [
            'type' => 'essay',
            'difficulty' => 'easy',
            'question_text' => '<script>alert(1)</script>Jelaskan fotosintesis',
            'explanation' => '<script>alert(2)</script>Proses tumbuhan',
            'default_points' => '1',
        ],
    ]);

    $import = new QuestionBankImport();
    Excel::import($import, $path);

    expect($import->getStats()['imported'])->toBe(1);

    $question = QuestionBank::firstOrFail();

    expect($question->question_text)->not->toContain('<script');
    expect($question->question_text)->toContain('Jelaskan fotosintesis');
    expect($question->explanation)->not->toContain('<script');
});

/*
|--------------------------------------------------------------------------
| P0: batas jumlah baris per import
|--------------------------------------------------------------------------
*/

test('file melebihi MAX_ROWS tidak diproses dan menghasilkan error batas baris', function () {
    $admin = questionBankImportAdmin();
    Auth::login($admin);

    $rows = [];
    for ($i = 0; $i < QuestionBankImport::MAX_ROWS + 1; $i++) {
        $rows[] = [
            'type' => 'essay',
            'difficulty' => 'easy',
            'question_text' => 'Soal nomor ' . ($i + 1),
            'default_points' => '1',
        ];
    }

    $path = questionBankImportCreatePath($rows);

    $import = new QuestionBankImport();
    Excel::import($import, $path);

    $stats = $import->getStats();

    expect($stats['imported'])->toBe(0);
    expect($stats['total'])->toBe(QuestionBankImport::MAX_ROWS + 1);
    expect($stats['errors'])->toHaveCount(1);
    expect($stats['errors'][0])->toContain('melebihi batas');
    expect($stats['errors'][0])->toContain('2.000');
    expect(QuestionBank::count())->toBe(0);
});

/*
|--------------------------------------------------------------------------
| P0: correct_answer harus cocok dengan id opsi yang ada
|--------------------------------------------------------------------------
*/

test('correct_answer menunjuk opsi yang tidak ada ditolak', function () {
    $admin = questionBankImportAdmin();
    Auth::login($admin);

    $path = questionBankImportCreatePath([
        [
            'type' => 'mcq_single',
            'difficulty' => 'easy',
            'question_text' => 'Soal dengan kunci F padahal opsi hanya A-D',
            'default_points' => '1',
            'option_a' => 'Satu',
            'option_b' => 'Dua',
            'option_c' => 'Tiga',
            'option_d' => 'Empat',
            'correct_answer' => 'F',
        ],
    ]);

    $import = new QuestionBankImport();
    Excel::import($import, $path);

    $stats = $import->getStats();

    expect($stats['imported'])->toBe(0);
    expect($stats['skipped'])->toBe(1);
    expect($stats['errors'][0])->toContain('correct_answer');
    expect($stats['errors'][0])->toContain('tidak cocok dengan opsi');
    expect(QuestionBank::count())->toBe(0);
});

/*
|--------------------------------------------------------------------------
| P1 #6: Validasi heading file import
|--------------------------------------------------------------------------
*/

/**
 * Bangun XLSX dengan headings KUSTOM (untuk menguji validasi header).
 *
 * @param  array<int, string>  $headings
 * @param  array<int, array<string, mixed>>  $rows  baris assoc (kunci = heading persis)
 */
function questionBankImportCreateCustomHeadingsPath(array $headings, array $rows): string
{
    $sheetRows = [$headings];
    foreach ($rows as $row) {
        $sheetRows[] = array_map(fn ($column) => $row[$column] ?? null, $headings);
    }

    $spreadsheet = new Spreadsheet;
    $spreadsheet->getActiveSheet()->fromArray($sheetRows, null, 'A1');

    $path = tempnam(sys_get_temp_dir(), 'qb_import_custom_') . '.xlsx';
    (new Xlsx($spreadsheet))->save($path);

    return $path;
}

test('header salah (question bukan question_text) menghasilkan satu error header dan 0 baris diproses', function () {
    $admin = questionBankImportAdmin();
    Auth::login($admin);

    $path = questionBankImportCreateCustomHeadingsPath(
        ['type', 'difficulty', 'question', 'option_a', 'option_b', 'correct_answer'],
        [[
            'type' => 'mcq_single',
            'difficulty' => 'easy',
            'question' => 'Soal dengan header kolom yang salah',
            'option_a' => 'Satu',
            'option_b' => 'Dua',
            'correct_answer' => 'A',
        ]]
    );

    $import = new QuestionBankImport();
    Excel::import($import, $path);

    $stats = $import->getStats();

    expect($stats['imported'])->toBe(0);
    expect($stats['skipped'])->toBe(0);
    expect($stats['errors'])->toHaveCount(1);
    expect($stats['errors'][0])->toContain('Header file tidak sesuai template');
    expect($stats['errors'][0])->toContain('question_text');
    expect(QuestionBank::count())->toBe(0);
});

test('validasi header juga berjalan pada mode dry-run', function () {
    $admin = questionBankImportAdmin();
    Auth::login($admin);

    $path = questionBankImportCreateCustomHeadingsPath(
        ['type', 'question', 'option_a', 'option_b', 'correct_answer'],
        [[
            'type' => 'mcq_single',
            'question' => 'Header salah saat dry-run',
            'option_a' => 'A',
            'option_b' => 'B',
            'correct_answer' => 'A',
        ]]
    );

    $before = QuestionBank::count();

    $import = new QuestionBankImport();
    $import->dryRun = true;
    Excel::import($import, $path);

    $stats = $import->getStats();

    expect($stats['imported'])->toBe(0);
    expect($stats['errors'][0])->toContain('Header file tidak sesuai template');
    expect(QuestionBank::count())->toBe($before);
});

test('header dengan kapitalisasi dan spasi tetap dikenali', function () {
    $admin = questionBankImportAdmin();
    Auth::login($admin);

    $path = questionBankImportCreateCustomHeadingsPath(
        ['Type', 'Difficulty', 'Question Text', 'Option A', 'Option B', 'Correct Answer'],
        [[
            'Type' => 'mcq_single',
            'Difficulty' => 'easy',
            'Question Text' => 'Soal dengan header bervariasi',
            'Option A' => 'Satu',
            'Option B' => 'Dua',
            'Correct Answer' => 'A',
        ]]
    );

    $import = new QuestionBankImport();
    Excel::import($import, $path);

    $stats = $import->getStats();

    expect($stats['imported'])->toBe(1);
    expect($stats['skipped'])->toBe(0);
    expect(QuestionBank::count())->toBe(1);
    expect(QuestionBank::firstOrFail()->question_text)->toBe('Soal dengan header bervariasi');
});

/*
|--------------------------------------------------------------------------
| P1 #7: Template == header yang dibaca import
|--------------------------------------------------------------------------
*/

test('template download memuat semua kolom yang dibaca import', function () {
    $admin = questionBankImportAdmin();
    $this->actingAs($admin);

    $columns = QuestionBankTemplateExport::COLUMNS;

    $requiredByImport = [
        'type',
        'difficulty',
        'question_text',
        'option_a',
        'option_b',
        'option_c',
        'option_d',
        'option_e',
        'option_f',
        'options_json',
        'correct_answer',
        'correct_answers',
        'correct_answer_json',
        'pair1_left',
        'pair1_right',
        'pair2_left',
        'pair2_right',
        'pair3_left',
        'pair3_right',
        'pairs_json',
        'default_points',
        'explanation',
    ];

    foreach ($requiredByImport as $column) {
        expect($columns)->toContain($column);
    }

    // Header CSV yang diunduh == COLUMNS (sinkron XLSX/CSV/import).
    $response = $this->get(route('admin.question-bank.download-template', ['format' => 'csv']));
    $response->assertOk();

    $firstLine = strtok($response->getContent(), "\n");
    expect(str_getcsv(trim($firstLine)))->toBe($columns);
});

test('baris contoh template mencakup kolom option_f, options_json, correct_answer_json, pairs_json', function () {
    $export = new QuestionBankTemplateExport();
    $headings = $export->headings();
    $rows = $export->array();

    $valueFor = function (array $row, string $column) use ($headings) {
        $index = array_search($column, $headings, true);

        return $index === false ? null : $row[$index];
    };

    $filled = [
        'option_f' => false,
        'options_json' => false,
        'correct_answer_json' => false,
        'pairs_json' => false,
    ];

    foreach ($rows as $row) {
        foreach (array_keys($filled) as $column) {
            if ((string) $valueFor($row, $column) !== '') {
                $filled[$column] = true;
            }
        }
    }

    foreach ($filled as $column => $isFilled) {
        expect($isFilled)->toBeTrue("Kolom {$column} tidak punya contoh terisi di template.");
    }
});
