<?php

namespace Tests\Feature\Guru;

use App\Exports\GradesExport;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Maatwebsite\Excel\Facades\Excel;

uses(RefreshDatabase::class);

function makeExportExam(): array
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

function makeExportAttempt(Exam $exam, User $student, float $score = 80): ExamAttempt
{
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
 * Assert bahwa berkas export hasil controller memuat nama peserta dalam urutan
 * abjad. Callback menerima objek export yang BENAR-BENAR dipakai controller,
 * sehingga pengurutan yang diuji adalah milik `gradeExportAttempts()`.
 *
 * @param  string[]  $expectedOrder
 */
function assertExportOrderedAlphabetically(string $filename, array $expectedOrder): void
{
    Excel::assertDownloaded($filename, function ($export) use ($expectedOrder) {
        if (!$export instanceof GradesExport) {
            return false;
        }

        $names = $export->collection()
            ->map(fn ($attempt) => $attempt->is_guest
                ? ($attempt->guest_name ?? '')
                : (optional($attempt->user)->name ?? ''))
            ->values()
            ->all();

        return $names === $expectedOrder;
    });
}

test('export excel mengunduh berkas dengan nama yang benar', function () {
    Excel::fake();

    // Bekukan waktu agar nama berkas (memakai timestamp) deterministik.
    $this->travelTo(now());

    [$guru, $exam] = makeExportExam();
    makeExportAttempt($exam, User::factory()->create(['name' => 'Andi Saputra', 'role' => 'siswa']));

    $this->actingAs($guru)
        ->get(route('guru.reports.export-grades-excel', $exam))
        ->assertOk();

    $expectedFilename = sprintf(
        'nilai_%s_%s.xlsx',
        \Illuminate\Support\Str::slug($exam->title),
        now()->format('Ymd_His')
    );

    Excel::assertDownloaded($expectedFilename);

    expect($expectedFilename)->toStartWith('nilai_')->toEndWith('.xlsx');
});

test('export excel mengurutkan siswa sesuai abjad', function () {
    Excel::fake();
    $this->travelTo(now());

    [$guru, $exam] = makeExportExam();

    makeExportAttempt($exam, User::factory()->create(['name' => 'Citra Dewi', 'role' => 'siswa']), 70);
    makeExportAttempt($exam, User::factory()->create(['name' => 'Andi Saputra', 'role' => 'siswa']), 90);
    makeExportAttempt($exam, User::factory()->create(['name' => 'Budi Hartono', 'role' => 'siswa']), 80);

    $this->actingAs($guru)->get(route('guru.reports.export-grades-excel', $exam))->assertOk();

    $filename = sprintf('nilai_%s_%s.xlsx', \Illuminate\Support\Str::slug($exam->title), now()->format('Ymd_His'));

    // Menguji objek export yang dipakai controller — bukan query yang dibangun ulang.
    assertExportOrderedAlphabetically($filename, ['Andi Saputra', 'Budi Hartono', 'Citra Dewi']);
});

test('export excel menyertakan siswa belum mengerjakan secara urut abjad', function () {
    Excel::fake();
    $this->travelTo(now());

    [$guru, $exam] = makeExportExam();

    makeExportAttempt($exam, User::factory()->create(['name' => 'Citra Dewi', 'role' => 'siswa']), 70);

    // Siswa terdaftar yang belum mengerjakan — harus muncul di posisi abjad yang tepat.
    $andi = User::factory()->create(['name' => 'Andi Pengumpul', 'role' => 'siswa', 'is_active' => true]);
    Enrollment::factory()->create([
        'user_id' => $andi->id,
        'course_id' => $exam->course_id,
        'status' => 'active',
    ]);

    $this->actingAs($guru)->get(route('guru.reports.export-grades-excel', $exam))->assertOk();

    $filename = sprintf('nilai_%s_%s.xlsx', \Illuminate\Support\Str::slug($exam->title), now()->format('Ymd_His'));

    assertExportOrderedAlphabetically($filename, ['Andi Pengumpul', 'Citra Dewi']);
});

test('nilai nol tetap tampil sebagai 0.00 pada export', function () {
    [$guru, $exam] = makeExportExam();

    $attempt = makeExportAttempt($exam, User::factory()->create(['name' => 'Nol Nilai', 'role' => 'siswa']), 0);

    $row = (new GradesExport(collect([$attempt]), $exam->course, $exam))->map($attempt);

    // Kolom ke-8 = Nilai (%)
    expect($row[7])->toBe('0.00');
});
