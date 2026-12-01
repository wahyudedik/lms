<?php

namespace Tests\Feature\Admin;

use App\Exports\GradesExport;
use App\Models\Course;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;

uses(RefreshDatabase::class);

/**
 * Membuat konteks ujian (pemilik kursus + ujian) untuk test paritas & export.
 *
 * @return array{0: User, 1: Exam}
 */
function makeParityExamContext(): array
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

function makeParityAttempt(Exam $exam, string $name, float $score = 80): ExamAttempt
{
    $student = User::factory()->create(['name' => $name, 'role' => 'siswa']);

    return ExamAttempt::create([
        'exam_id' => $exam->id,
        'user_id' => $student->id,
        'is_guest' => false,
        'started_at' => now()->subMinutes(30),
        'submitted_at' => now()->subMinutes(10),
        'time_spent' => 1200,
        'score' => $score,
        'total_points_earned' => $score,
        'total_points_possible' => 100,
        'passed' => $score >= 60,
        'status' => 'graded',
    ]);
}

/**
 * Header kolom yang wajib identik di kedua view.
 *
 * @return string[]
 */
function parityRequiredHeaders(): array
{
    return ['Peserta', 'Nilai', 'Status', 'Waktu Submit', 'Durasi'];
}

test('view hasil ujian admin dan guru memiliki struktur kolom serta ikon filter yang sama', function () {
    [$guru, $exam] = makeParityExamContext();

    $admin = User::factory()->create([
        'role' => 'admin',
        'email_verified_at' => now(),
        'is_active' => true,
    ]);

    makeParityAttempt($exam, 'Andi Saputra', 82);

    $adminResponse = $this->actingAs($admin)->get(route('admin.exams.results', $exam));
    $guruResponse = $this->actingAs($guru)->get(route('guru.exams.results', $exam));

    $adminResponse->assertOk();
    $guruResponse->assertOk();

    foreach (parityRequiredHeaders() as $header) {
        $adminResponse->assertSee($header, false);
        $guruResponse->assertSee($header, false);
    }

    // Ikon filter per kolom (nama, nilai, status, tanggal) harus ada di kedua view.
    expect(substr_count($adminResponse->getContent(), 'fa-filter'))->toBeGreaterThanOrEqual(4);
    expect(substr_count($guruResponse->getContent(), 'fa-filter'))->toBeGreaterThanOrEqual(4);

    // Penanda "urut abjad" & JS export yang membuang tab/pagination harus konsisten.
    // Whitespace dinormalisasi karena Blade dapat memecah teks ke beberapa baris.
    $normalizeWhitespace = fn (string $html): string => (string) preg_replace('/\s+/', ' ', $html);

    expect($normalizeWhitespace($adminResponse->getContent()))->toContain('diurutkan sesuai abjad');
    expect($normalizeWhitespace($guruResponse->getContent()))->toContain('diurutkan sesuai abjad');

    expect($adminResponse->getContent())->toContain("params.delete('tab')");
    expect($guruResponse->getContent())->toContain("params.delete('tab')");

    // Kolom khas admin tetap dipertahankan.
    $adminResponse->assertSee('Pelanggaran', false);
});

test('view hasil ujian admin tidak memakai label kolom lama yang divergen', function () {
    [$guru, $exam] = makeParityExamContext();

    $admin = User::factory()->create([
        'role' => 'admin',
        'email_verified_at' => now(),
        'is_active' => true,
    ]);

    makeParityAttempt($exam, 'Andi Saputra', 82);

    $response = $this->actingAs($admin)->get(route('admin.exams.results', $exam));

    $response->assertOk();
    $response->assertDontSee(__('Dikumpulkan'), false);
    $response->assertDontSee(__('Dimulai'), false);
});

test('export excel admin mengunduh berkas dan terurut abjad', function () {
    Excel::fake();
    $this->travelTo(now());

    [$guru, $exam] = makeParityExamContext();

    $admin = User::factory()->create([
        'role' => 'admin',
        'email_verified_at' => now(),
        'is_active' => true,
    ]);

    makeParityAttempt($exam, 'Citra Dewi', 70);
    makeParityAttempt($exam, 'Andi Saputra', 90);
    makeParityAttempt($exam, 'Budi Hartono', 80);

    $this->actingAs($admin)
        ->get(route('admin.reports.export-grades-excel', $exam))
        ->assertOk();

    $filename = sprintf(
        'nilai_%s_%s.xlsx',
        Str::slug($exam->title),
        now()->format('Ymd_His')
    );

    Excel::assertDownloaded($filename, function ($export) {
        if (!$export instanceof GradesExport) {
            return false;
        }

        $names = $export->collection()
            ->map(fn ($attempt) => $attempt->is_guest
                ? ($attempt->guest_name ?? '')
                : (optional($attempt->user)->name ?? ''))
            ->values()
            ->all();

        return $names === ['Andi Saputra', 'Budi Hartono', 'Citra Dewi'];
    });
});

test('heading export memakai label peran (dosen melihat Mahasiswa)', function () {
    [$guru, $exam] = makeParityExamContext();

    $dosen = User::factory()->create([
        'role' => 'dosen',
        'email_verified_at' => now(),
        'is_active' => true,
    ]);

    $this->actingAs($dosen);
    $dosenHeadings = (new GradesExport(collect(), $exam->course, $exam))->headings();

    $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now(), 'is_active' => true]);
    $this->actingAs($admin);
    $adminHeadings = (new GradesExport(collect(), $exam->course, $exam))->headings();

    expect($dosenHeadings[1])->toBe('Nama Mahasiswa');
    expect($adminHeadings[1])->toBe('Nama Siswa');
});
