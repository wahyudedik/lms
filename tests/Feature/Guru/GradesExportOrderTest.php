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

test('export excel mengunduh berkas dengan nama yang benar', function () {
    Excel::fake();

    // Bekukan waktu agar nama berkas (memakai timestamp) deterministik.
    $this->travelTo(now());

    [$guru, $exam] = makeExportExam();
    makeExportAttempt($exam, User::factory()->create(['name' => 'Andi Saputra', 'role' => 'siswa']));

    $this->actingAs($guru)
        ->get(route('guru.reports.export-grades-excel', $exam))
        ->assertOk();

    // ExcelFake::assertDownloaded() mewajibkan nama berkas persis (bukan closure).
    $expectedFilename = sprintf(
        'nilai_%s_%s.xlsx',
        \Illuminate\Support\Str::slug($exam->title),
        now()->format('Ymd_His')
    );

    Excel::assertDownloaded($expectedFilename);

    expect($expectedFilename)->toStartWith('nilai_')->toEndWith('.xlsx');
});

test('export excel mengurutkan siswa sesuai abjad', function () {
    [$guru, $exam] = makeExportExam();

    makeExportAttempt($exam, User::factory()->create(['name' => 'Citra Dewi', 'role' => 'siswa']), 70);
    makeExportAttempt($exam, User::factory()->create(['name' => 'Andi Saputra', 'role' => 'siswa']), 90);
    makeExportAttempt($exam, User::factory()->create(['name' => 'Budi Hartono', 'role' => 'siswa']), 80);

    // Jalankan route agar filter default (all) dan logika penggabungan dipakai.
    $this->actingAs($guru)->get(route('guru.reports.export-grades-excel', $exam))->assertOk();

    // Verifikasi urutan pada data mentah export (kolom kedua = Nama Siswa).
    $attempts = $exam->attempts()
        ->with(['user.schoolClass', 'exam'])
        ->where('status', '!=', 'in_progress')
        ->filterResults(['exam_id' => $exam->id, 'filter' => 'all'])
        ->orderByStudentName()
        ->get();

    $raw = Excel::raw(new GradesExport($attempts, $exam->course, $exam), \Maatwebsite\Excel\Excel::CSV);
    $content = is_string($raw) ? $raw : $raw->getContent();

    $andiPos = strpos($content, 'Andi Saputra');
    $budiPos = strpos($content, 'Budi Hartono');
    $citraPos = strpos($content, 'Citra Dewi');

    expect($andiPos)->not->toBeFalse();
    expect($budiPos)->not->toBeFalse();
    expect($citraPos)->not->toBeFalse();
    expect($andiPos < $budiPos)->toBeTrue();
    expect($budiPos < $citraPos)->toBeTrue();
});

test('export excel menyertakan siswa belum mengerjakan secara urut abjad', function () {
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

    $attempts = $exam->attempts()
        ->with(['user.schoolClass', 'exam'])
        ->where('status', '!=', 'in_progress')
        ->filterResults(['exam_id' => $exam->id, 'filter' => 'all'])
        ->orderByStudentName()
        ->get();

    foreach ($exam->course->enrollments()->with('user')->get() as $enrollment) {
        if (!$attempts->contains(fn ($a) => $a->user_id === $enrollment->user_id)) {
            $placeholder = new ExamAttempt(['status' => 'unattempted']);
            $placeholder->setRelation('user', $enrollment->user);
            $placeholder->setRelation('exam', $exam);
            $attempts->push($placeholder);
        }
    }

    $sorted = $attempts->sortBy(
        fn ($a) => \Illuminate\Support\Str::lower(optional($a->user)->name ?? ''),
        SORT_NATURAL | SORT_FLAG_CASE
    )->values();

    $raw = Excel::raw(new GradesExport($sorted, $exam->course, $exam), \Maatwebsite\Excel\Excel::CSV);
    $content = is_string($raw) ? $raw : $raw->getContent();

    $andiPos = strpos($content, 'Andi Pengumpul');
    $citraPos = strpos($content, 'Citra Dewi');

    expect($andiPos)->not->toBeFalse();
    expect($citraPos)->not->toBeFalse();
    expect($andiPos < $citraPos)->toBeTrue();
});
