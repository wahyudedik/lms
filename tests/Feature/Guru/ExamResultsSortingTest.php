<?php

namespace Tests\Feature\Guru;

use App\Models\Course;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Membuat ujian beserta guru pengampu.
 *
 * @return array{0: User, 1: Exam}
 */
function makeSortingExam(): array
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
 * Membuat percobaan ujian yang sudah dinilai.
 */
function makeGradedAttempt(Exam $exam, ?User $user, ?string $guestName = null, float $score = 80): ExamAttempt
{
    return ExamAttempt::create([
        'exam_id' => $exam->id,
        'user_id' => $user?->id,
        'is_guest' => $user === null,
        'guest_name' => $user === null ? $guestName : null,
        'guest_email' => $user === null ? 'guest@example.test' : null,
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

test('tabel hasil ujian diurutkan sesuai abjad nama siswa', function () {
    [$guru, $exam] = makeSortingExam();

    makeGradedAttempt($exam, User::factory()->create(['name' => 'Citra Dewi', 'role' => 'siswa']), null, 70);
    makeGradedAttempt($exam, User::factory()->create(['name' => 'Andi Saputra', 'role' => 'siswa']), null, 90);
    makeGradedAttempt($exam, User::factory()->create(['name' => 'Budi Hartono', 'role' => 'siswa']), null, 80);

    $response = $this->actingAs($guru)->get(route('guru.exams.results', $exam));

    $response->assertOk();
    $response->assertSeeInOrder(['Andi Saputra', 'Budi Hartono', 'Citra Dewi']);
});

test('peserta tamu tetap tampil dan terurut bersama siswa terdaftar', function () {
    [$guru, $exam] = makeSortingExam();

    makeGradedAttempt($exam, User::factory()->create(['name' => 'Citra Dewi', 'role' => 'siswa']), null, 70);
    makeGradedAttempt($exam, User::factory()->create(['name' => 'Budi Hartono', 'role' => 'siswa']), null, 80);
    makeGradedAttempt($exam, null, 'Ahmad Tamu', 85);

    $response = $this->actingAs($guru)->get(route('guru.exams.results', $exam));

    $response->assertOk();
    $response->assertSee('Ahmad Tamu');
    $response->assertSeeInOrder(['Ahmad Tamu', 'Budi Hartono', 'Citra Dewi']);
});

test('pengurutan abjad tidak menimbulkan error kolom created_at ambigu', function () {
    [$guru, $exam] = makeSortingExam();

    makeGradedAttempt($exam, User::factory()->create(['name' => 'Zulkifli', 'role' => 'siswa']), null, 60);

    $response = $this->actingAs($guru)->get(route('guru.exams.results', $exam));

    $response->assertOk();
    $response->assertSee('Zulkifli');
});
