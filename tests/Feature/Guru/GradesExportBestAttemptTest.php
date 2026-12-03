<?php

namespace Tests\Feature\Guru;

use App\Exports\GradesExport;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\SchoolClass;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;

uses(RefreshDatabase::class);

/*
|--------------------------------------------------------------------------
| Helper khusus file ini (prefix c4 agar tidak bentrok dengan test lain)
|--------------------------------------------------------------------------
*/

function c4BestExamContext(): array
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

function c4BestClass(string $name, ?string $major = null): SchoolClass
{
    return SchoolClass::create([
        'name' => $name,
        'major' => $major,
        'education_level' => 'sma',
        'capacity' => 30,
        'is_general' => false,
    ]);
}

function c4BestStudent(string $name, ?SchoolClass $class = null, ?Course $course = null): User
{
    $student = User::factory()->create([
        'name' => $name,
        'role' => 'siswa',
        'school_class_id' => $class?->id,
        'is_active' => true,
    ]);

    if ($course) {
        Enrollment::factory()->create([
            'user_id' => $student->id,
            'course_id' => $course->id,
            'status' => 'active',
        ]);
    }

    return $student;
}

function c4BestAttempt(Exam $exam, User $student, float $score, array $overrides = []): ExamAttempt
{
    return ExamAttempt::create(array_merge([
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
    ], $overrides));
}

function c4BestGuestAttempt(Exam $exam, string $name, float $score, string $email = 'tamu@example.com'): ExamAttempt
{
    return ExamAttempt::create([
        'exam_id' => $exam->id,
        'user_id' => null,
        'is_guest' => true,
        'guest_name' => $name,
        'guest_email' => $email,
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
 * Mengunci urutan "percobaan terakhir" secara deterministik. `created_at`
 * tidak fillable, sehingga diperbarui langsung lewat query builder.
 */
function c4BestSetCreatedAt(ExamAttempt $attempt, Carbon $createdAt): void
{
    DB::table('exam_attempts')->where('id', $attempt->id)->update([
        'created_at' => $createdAt,
    ]);

    $attempt->setAttribute('created_at', $createdAt);
}

/**
 * Menjalankan export Excel lewat controller (jalur nyata termasuk
 * gradeExportBestAttempts()) lalu mengembalikan objek export yang dipakai.
 */
function c4BestDownloadExport($test, User $actor, Exam $exam, string $query = ''): GradesExport
{
    Excel::fake();

    $captured = null;
    $filename = sprintf(
        'nilai_%s_%s.xlsx',
        Str::slug($exam->title),
        now()->format('Ymd_His')
    );

    $test->actingAs($actor)
        ->get(route('guru.reports.export-grades-excel', $exam) . ($query !== '' ? '?' . $query : ''))
        ->assertOk();

    Excel::assertDownloaded($filename, function ($export) use (&$captured) {
        $captured = $export;

        return $export instanceof GradesExport;
    });

    if (! $captured instanceof GradesExport) {
        throw new \RuntimeException('Export Excel tidak terunduh atau bukan instance GradesExport.');
    }

    return $captured;
}

/**
 * Memetakan koleksi export menjadi array baris (14 kolom) memakai mapper
 * GradesExport yang asli.
 */
function c4BestMappedRows(GradesExport $export, Exam $exam): array
{
    $mapper = new GradesExport($export->collection(), $exam->course, $exam);

    return $export->collection()
        ->map(fn ($attempt) => $mapper->map($attempt))
        ->values()
        ->all();
}

/*
|--------------------------------------------------------------------------
| Kasus 1-9 (bab 9.1 spec)
|--------------------------------------------------------------------------
*/

test('kasus 1: best dari 3 attempt memilih skor tertinggi dan mencatat percobaan ke-3', function () {
    $this->travelTo(Carbon::parse('2026-01-15 10:00:00'));

    [$guru, $exam] = c4BestExamContext();
    $student = c4BestStudent('Siswa Tiga Percobaan');

    foreach ([60, 90, 70] as $index => $score) {
        $attempt = c4BestAttempt($exam, $student, $score);
        c4BestSetCreatedAt($attempt, now()->addSeconds($index));
    }

    $export = c4BestDownloadExport($this, $guru, $exam);
    $rows = c4BestMappedRows($export, $exam);

    expect($rows)->toHaveCount(1)
        ->and($rows[0][7])->toBe('90.00')
        ->and($rows[0][13])->toBe(3);
});

test('kasus 2: attempt ke-4 diabaikan karena window hanya 3 percobaan terakhir', function () {
    $this->travelTo(Carbon::parse('2026-01-15 10:00:00'));

    [$guru, $exam] = c4BestExamContext();
    $student = c4BestStudent('Siswa Empat Percobaan');

    // Urutan pembuatan: 100 (paling lama) -> 60 -> 70 -> 80 (terbaru).
    foreach ([100, 60, 70, 80] as $index => $score) {
        $attempt = c4BestAttempt($exam, $student, $score);
        c4BestSetCreatedAt($attempt, now()->addSeconds($index));
    }

    $export = c4BestDownloadExport($this, $guru, $exam);
    $rows = c4BestMappedRows($export, $exam);

    expect($rows)->toHaveCount(1)
        // 100 berada di luar 3 percobaan terakhir -> tidak boleh menang.
        ->and($rows[0][7])->toBe('80.00')
        ->and($rows[0][13])->toBe(3);
});

test('kasus 3: skor sama dipecah lewat submitted_at paling awal', function () {
    $this->travelTo(Carbon::parse('2026-01-15 10:00:00'));

    [$guru, $exam] = c4BestExamContext();
    $student = c4BestStudent('Siswa Seri');

    $awal = c4BestAttempt($exam, $student, 80, [
        'submitted_at' => now()->subMinutes(20),
    ]);
    c4BestSetCreatedAt($awal, now()->subMinutes(20));

    $akhir = c4BestAttempt($exam, $student, 80, [
        'submitted_at' => now()->subMinutes(5),
    ]);
    c4BestSetCreatedAt($akhir, now()->subMinutes(5));

    $export = c4BestDownloadExport($this, $guru, $exam);
    $rows = c4BestMappedRows($export, $exam);

    expect($rows)->toHaveCount(1)
        ->and($rows[0][7])->toBe('80.00')
        ->and($rows[0][5])->toBe(now()->subMinutes(20)->format('d/m/Y H:i'));
});

test('kasus 4: siswa terdaftar tanpa attempt tampil sebagai Belum Mengerjakan', function () {
    $this->travelTo(Carbon::parse('2026-01-15 10:00:00'));

    [$guru, $exam] = c4BestExamContext();
    $student = c4BestStudent('Siswa Pasif', null, $exam->course);

    $export = c4BestDownloadExport($this, $guru, $exam);
    $rows = c4BestMappedRows($export, $exam);

    expect($rows)->toHaveCount(1)
        ->and($rows[0][1])->toBe('Siswa Pasif')
        ->and($rows[0][7])->toBe('-')
        ->and($rows[0][10])->toBe('Belum Mengerjakan')
        ->and($rows[0][13])->toBe('-');
});

test('kasus 5: urutan baris Kelas A-Z lalu Nama A-Z', function () {
    $this->travelTo(Carbon::parse('2026-01-15 10:00:00'));

    [$guru, $exam] = c4BestExamContext();

    $kelasX = c4BestClass('X AKL 2');
    $kelasXI = c4BestClass('XI TKJ 1');
    $kelasXII = c4BestClass('XII RPL 1');

    // Nama sengaja acak agar urutan terbukti ditentukan oleh kelas lebih dulu.
    c4BestAttempt($exam, c4BestStudent('Zulkifli', $kelasXII), 70);
    c4BestAttempt($exam, c4BestStudent('Mira', $kelasX), 75);
    c4BestAttempt($exam, c4BestStudent('Anisa', $kelasXI), 80);

    $export = c4BestDownloadExport($this, $guru, $exam);
    $rows = c4BestMappedRows($export, $exam);

    $kelasTerurut = array_map(fn (array $row) => $row[3], $rows);
    $namaTerurut = array_map(fn (array $row) => $row[1], $rows);

    expect($kelasTerurut)->toBe(['X AKL 2', 'XI TKJ 1', 'XII RPL 1'])
        ->and($namaTerurut)->toBe(['Mira', 'Anisa', 'Zulkifli']);
});

test('kasus 6: kolom Jurusan terisi dari kelas dan fallback tanda hubung', function () {
    $this->travelTo(Carbon::parse('2026-01-15 10:00:00'));

    [$guru, $exam] = c4BestExamContext();

    $kelasRpl = c4BestClass('A Kelas RPL', 'RPL');
    $kelasTanpaMajor = c4BestClass('B Kelas Tanpa Jurusan');

    c4BestAttempt($exam, c4BestStudent('Siswa RPL', $kelasRpl), 85);
    c4BestAttempt($exam, c4BestStudent('Siswa Umum', $kelasTanpaMajor), 80);

    $export = c4BestDownloadExport($this, $guru, $exam);
    $rows = c4BestMappedRows($export, $exam);

    expect($rows)->toHaveCount(2)
        // Kolom M (indeks 12) = Jurusan.
        ->and($rows[0][1])->toBe('Siswa RPL')
        ->and($rows[0][12])->toBe('RPL')
        ->and($rows[1][1])->toBe('Siswa Umum')
        ->and($rows[1][12])->toBe('-');
});

test('kasus 7: AutoFilter mencakup A1:N+baris data dan header dibekukan', function () {
    $this->travelTo(Carbon::parse('2026-01-15 10:00:00'));

    [, $exam] = c4BestExamContext();
    $student = c4BestStudent('Siswa AutoFilter');
    $attempt = c4BestAttempt($exam, $student, 88);
    $attempt->load('exam');

    $binary = Excel::raw(
        new GradesExport(collect([$attempt]), $exam->course, $exam),
        \Maatwebsite\Excel\Excel::XLSX
    );

    $path = tempnam(sys_get_temp_dir(), 'grades_export_') . '.xlsx';
    file_put_contents($path, $binary);

    try {
        $sheet = IOFactory::load($path)->getActiveSheet();

        // Header (baris 1) + 1 baris data (baris 2) = A1:N2.
        expect($sheet->getAutoFilter()->getRange())->toBe('A1:N2')
            ->and($sheet->getFreezePane())->toBe('A2');
    } finally {
        @unlink($path);
    }
});

test('kasus 8: baris guest memakai nama tamu dengan Kelas dan Jurusan tanda hubung', function () {
    $this->travelTo(Carbon::parse('2026-01-15 10:00:00'));

    [$guru, $exam] = c4BestExamContext();
    c4BestGuestAttempt($exam, 'Tamu A', 77);

    $export = c4BestDownloadExport($this, $guru, $exam);
    $rows = c4BestMappedRows($export, $exam);

    expect($rows)->toHaveCount(1)
        ->and($rows[0][1])->toBe('Tamu A')
        ->and($rows[0][3])->toBe('-')
        ->and($rows[0][12])->toBe('-');
});

test('kasus 9: filter class_id hanya mengikutkan siswa kelas terpilih', function () {
    $this->travelTo(Carbon::parse('2026-01-15 10:00:00'));

    [$guru, $exam] = c4BestExamContext();

    $kelasA = c4BestClass('Kelas Filter A');
    $kelasB = c4BestClass('Kelas Filter B');

    c4BestAttempt($exam, c4BestStudent('Siswa Kelas A', $kelasA), 90);
    c4BestAttempt($exam, c4BestStudent('Siswa Kelas B', $kelasB), 60);

    // Siswa terdaftar tanpa attempt di kelas B juga harus tersaring keluar.
    c4BestStudent('Siswa Pasif Kelas B', $kelasB, $exam->course);

    $export = c4BestDownloadExport($this, $guru, $exam, 'class_id=' . $kelasA->id);
    $rows = c4BestMappedRows($export, $exam);

    $nama = array_map(fn (array $row) => $row[1], $rows);

    expect($nama)->toBe(['Siswa Kelas A'])
        ->and($rows[0][3])->toBe($kelasA->name);
});
