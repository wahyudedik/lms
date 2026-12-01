<?php

namespace Tests\Feature\Admin;

use App\Exports\QuestionBankTemplateExport;
use App\Imports\QuestionBankImport;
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
