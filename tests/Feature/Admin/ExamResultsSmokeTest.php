<?php

namespace Tests\Feature\Admin;

use App\Models\Course;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('halaman hasil ujian admin dapat diakses dan menampilkan header kolom filter', function () {
    $admin = User::factory()->create([
        'role' => 'admin',
        'email_verified_at' => now(),
        'is_active' => true,
    ]);

    $guru = User::factory()->create(['role' => 'guru', 'is_active' => true]);
    $course = Course::factory()->create(['instructor_id' => $guru->id]);
    $exam = Exam::factory()->create([
        'course_id' => $course->id,
        'created_by' => $guru->id,
    ]);

    $student = User::factory()->create(['name' => 'Andi Saputra', 'role' => 'siswa']);
    ExamAttempt::create([
        'exam_id' => $exam->id,
        'user_id' => $student->id,
        'is_guest' => false,
        'started_at' => now()->subMinutes(30),
        'submitted_at' => now()->subMinutes(10),
        'time_spent' => 1200,
        'score' => 82,
        'total_points_earned' => 82,
        'total_points_possible' => 100,
        'passed' => true,
        'status' => 'graded',
    ]);

    $response = $this->actingAs($admin)->get(route('admin.exams.results', $exam));

    $response->assertOk();
    $response->assertSee('Andi Saputra');
    $response->assertSee('resultsFilter', false);
    // Header kolom konsisten dengan view guru (target ikon filter per kolom).
    $response->assertSee('Peserta', false);
    $response->assertSee('Nilai', false);
    $response->assertSee('Waktu Submit', false);
    $response->assertSee('Durasi', false);
    $response->assertSee('Status', false);
    // Kolom khas admin tetap dipertahankan.
    $response->assertSee('Pelanggaran', false);
});

test('halaman hasil ujian admin terurut abjad nama siswa', function () {
    $admin = User::factory()->create([
        'role' => 'admin',
        'email_verified_at' => now(),
        'is_active' => true,
    ]);

    $guru = User::factory()->create(['role' => 'guru', 'is_active' => true]);
    $course = Course::factory()->create(['instructor_id' => $guru->id]);
    $exam = Exam::factory()->create([
        'course_id' => $course->id,
        'created_by' => $guru->id,
    ]);

    foreach (['Citra Dewi', 'Andi Saputra', 'Budi Hartono'] as $index => $name) {
        $student = User::factory()->create(['name' => $name, 'role' => 'siswa']);
        ExamAttempt::create([
            'exam_id' => $exam->id,
            'user_id' => $student->id,
            'is_guest' => false,
            'started_at' => now()->subMinutes(30),
            'submitted_at' => now()->subMinutes(10 - $index),
            'time_spent' => 1200,
            'score' => 70 + $index,
            'total_points_earned' => 70 + $index,
            'total_points_possible' => 100,
            'passed' => true,
            'status' => 'graded',
        ]);
    }

    $response = $this->actingAs($admin)->get(route('admin.exams.results', $exam));

    $response->assertOk();
    $response->assertSeeInOrder(['Andi Saputra', 'Budi Hartono', 'Citra Dewi']);
});
