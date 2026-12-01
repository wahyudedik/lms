<?php

namespace Tests\Feature\Admin;

use App\Models\Course;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\User;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Membuat konteks ujian (guru pemilik kursus + admin + ujian).
 *
 * @return array{0: User, 1: User, 2: Exam}
 */
function makeStatisticsExamContext(): array
{
    $guru = User::factory()->create([
        'role' => 'guru',
        'email_verified_at' => now(),
        'is_active' => true,
    ]);

    $admin = User::factory()->create([
        'role' => 'admin',
        'email_verified_at' => now(),
        'is_active' => true,
    ]);

    $course = Course::factory()->create(['instructor_id' => $guru->id]);
    $exam = Exam::factory()->create([
        'course_id' => $course->id,
        'created_by' => $guru->id,
        'pass_score' => 60,
    ]);

    return [$guru, $admin, $exam];
}

/**
 * Membuat attempt graded. score NULL diperbolehkan untuk mensimulasikan
 * attempt yang belum punya nilai (harus diabaikan oleh statistik).
 */
function makeStatisticsAttempt(Exam $exam, string $name, float|int|null $score): ExamAttempt
{
    $student = User::factory()->create([
        'name' => $name,
        'role' => 'siswa',
        'is_active' => true,
    ]);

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
        'passed' => $score !== null ? $score >= 60 : null,
        'status' => 'graded',
    ]);
}

/**
 * Ekstrak isi kartu statistik dari HTML berdasarkan labelnya.
 * Mendukung kartu berbasis <dt>/<dd> (Tertinggi/Terendah) dan berbasis <div>
 * (Rata-rata Nilai).
 */
function extractStatisticsCard(string $html, string $label): string
{
    if (preg_match('/' . preg_quote($label, '/') . '<\/dt>\s*<dd[^>]*>(.*?)<\/dd>/s', $html, $matches)) {
        return trim(strip_tags($matches[1]));
    }

    if (preg_match('/' . preg_quote($label, '/') . '<\/div>\s*<div[^>]*>(.*?)<\/div>/s', $html, $matches)) {
        return trim(strip_tags($matches[1]));
    }

    return '';
}

/**
 * Ambil kartu statistik dari halaman admin & guru sekaligus untuk paritas.
 *
 * @return array{admin: string, guru: string}
 */
function statisticsPagesFor(\Tests\TestCase $testCase, User $guru, User $admin, Exam $exam): array
{
    $adminHtml = $testCase->actingAs($admin)
        ->get(route('admin.exams.results', $exam))
        ->assertOk()
        ->getContent();

    $guruHtml = $testCase->actingAs($guru)
        ->get(route('guru.exams.results', $exam))
        ->assertOk()
        ->getContent();

    return ['admin' => $adminHtml, 'guru' => $guruHtml];
}

test('statistik terendah tertinggi dan rata-rata benar untuk nilai bervariasi', function () {
    [$guru, $admin, $exam] = makeStatisticsExamContext();

    makeStatisticsAttempt($exam, 'Andi Saputra', 60);
    makeStatisticsAttempt($exam, 'Budi Hartono', 80);
    makeStatisticsAttempt($exam, 'Citra Dewi', 100);

    $pages = statisticsPagesFor($this, $guru, $admin, $exam);

    foreach ($pages as $role => $html) {
        expect(extractStatisticsCard($html, 'Nilai Terendah'))->toBe('60.00%', "lowest ({$role})");
        expect(extractStatisticsCard($html, 'Nilai Tertinggi'))->toBe('100.00%', "highest ({$role})");
        expect(extractStatisticsCard($html, 'Rata-rata Nilai'))->toBe('80.00%', "average ({$role})");
    }
});

test('attempt graded dengan score null diabaikan oleh statistik', function () {
    [$guru, $admin, $exam] = makeStatisticsExamContext();

    makeStatisticsAttempt($exam, 'Andi Saputra', 60);
    makeStatisticsAttempt($exam, 'Budi Hartono', 80);
    makeStatisticsAttempt($exam, 'Citra Dewi', 100);
    // Attempt tanpa nilai harus diabaikan, bukan menurunkan MIN menjadi 0.
    makeStatisticsAttempt($exam, 'Dedi Kurniawan', null);

    $pages = statisticsPagesFor($this, $guru, $admin, $exam);

    foreach ($pages as $role => $html) {
        expect(extractStatisticsCard($html, 'Nilai Terendah'))->toBe('60.00%', "lowest ({$role})");
        expect(extractStatisticsCard($html, 'Nilai Tertinggi'))->toBe('100.00%', "highest ({$role})");
        expect(extractStatisticsCard($html, 'Rata-rata Nilai'))->toBe('80.00%', "average ({$role})");
    }
});

test('statistik menampilkan tanda minus bila semua attempt belum punya nilai', function () {
    [$guru, $admin, $exam] = makeStatisticsExamContext();

    makeStatisticsAttempt($exam, 'Andi Saputra', null);
    makeStatisticsAttempt($exam, 'Budi Hartono', null);

    $pages = statisticsPagesFor($this, $guru, $admin, $exam);

    foreach ($pages as $role => $html) {
        expect(extractStatisticsCard($html, 'Nilai Terendah'))->toBe('-', "lowest ({$role})");
        expect(extractStatisticsCard($html, 'Nilai Tertinggi'))->toBe('-', "highest ({$role})");
        expect(extractStatisticsCard($html, 'Rata-rata Nilai'))->toBe('-', "average ({$role})");

        // Pastikan tidak ada satu pun kartu nilai yang dirender sebagai "0.00%"
        // palsu (MIN/AVG/MAX NULL tidak boleh tampil sebagai nol).
        foreach (['Nilai Terendah', 'Nilai Tertinggi', 'Rata-rata Nilai'] as $label) {
            expect(extractStatisticsCard($html, $label))->not->toContain('0.00', "{$label} ({$role})");
        }
    }
});

test('attempt graded dengan score nol nyata tetap menghasilkan nilai terendah nol', function () {
    [$guru, $admin, $exam] = makeStatisticsExamContext();

    makeStatisticsAttempt($exam, 'Andi Saputra', 0);
    makeStatisticsAttempt($exam, 'Budi Hartono', 80);

    $pages = statisticsPagesFor($this, $guru, $admin, $exam);

    foreach ($pages as $role => $html) {
        expect(extractStatisticsCard($html, 'Nilai Terendah'))->toBe('0.00%', "lowest ({$role})");
        expect(extractStatisticsCard($html, 'Nilai Tertinggi'))->toBe('80.00%', "highest ({$role})");
        expect(extractStatisticsCard($html, 'Rata-rata Nilai'))->toBe('40.00%', "average ({$role})");
    }
});

test('statistik pada view admin dan guru identik (paritas)', function () {
    [$guru, $admin, $exam] = makeStatisticsExamContext();

    makeStatisticsAttempt($exam, 'Andi Saputra', 55);
    makeStatisticsAttempt($exam, 'Budi Hartono', 90);
    makeStatisticsAttempt($exam, 'Citra Dewi', null);

    $pages = statisticsPagesFor($this, $guru, $admin, $exam);

    foreach (['Nilai Terendah', 'Nilai Tertinggi', 'Rata-rata Nilai'] as $label) {
        expect(extractStatisticsCard($pages['admin'], $label))
            ->toBe(extractStatisticsCard($pages['guru'], $label), $label);
    }
});
