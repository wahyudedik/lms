<?php

use App\Models\Course;
use App\Models\Exam;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Bab 9.5 — tests/Feature/Admin/ExamAntiCheatFormTest.php
 *
 * Memastikan field anti-cheat baru (`max_multiple_screens`) tersimpan,
 * dinormalisasi (reset ke 2 saat deteksi dimatikan), divalidasi (min 2 / max 10),
 * serta komponen informasi aturan benar-benar dirender di halaman create & show.
 */

function facAdmin(): User
{
    return User::factory()->create([
        'role' => 'admin',
        'email_verified_at' => now(),
        'is_active' => true,
    ]);
}

function facGuru(): User
{
    return User::factory()->create([
        'role' => 'guru',
        'email_verified_at' => now(),
        'is_active' => true,
    ]);
}

function facCourse(User $guru): Course
{
    return Course::factory()->create([
        'instructor_id' => $guru->id,
    ]);
}

function facPayload(Course $course, array $overrides = []): array
{
    return array_merge([
        'course_id' => $course->id,
        'title' => 'Ujian Anti-Cheat',
        'description' => 'Deskripsi ujian',
        'instructions' => 'Instruksi ujian',
        'duration_minutes' => 60,
        'max_attempts' => 1,
        'pass_score' => 70,
        'require_fullscreen' => 0,
        'detect_tab_switch' => 1,
        'max_tab_switches' => 3,
        'detect_window_blur' => 0,
        'detect_multiple_screens' => 1,
        'max_multiple_screens' => 4,
        'detect_inactivity' => 0,
        'block_keys_and_copy' => 0,
        'is_published' => 1,
    ], $overrides);
}

it('menyimpan max_multiple_screens dari form admin', function () {
    $admin = facAdmin();
    $course = facCourse(facGuru());

    $this->actingAs($admin)
        ->post(route('admin.exams.store'), facPayload($course, ['max_multiple_screens' => 4]))
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $exam = Exam::where('course_id', $course->id)->where('title', 'Ujian Anti-Cheat')->firstOrFail();

    expect((int) $exam->max_multiple_screens)->toBe(4)
        ->and((bool) $exam->detect_multiple_screens)->toBeTrue();
});

it('memperbarui max_multiple_screens lewat form admin', function () {
    $admin = facAdmin();
    $course = facCourse(facGuru());
    $exam = Exam::factory()->create([
        'course_id' => $course->id,
        'created_by' => $admin->id,
        'detect_multiple_screens' => true,
        'max_multiple_screens' => 2,
    ]);

    $this->actingAs($admin)
        ->put(route('admin.exams.update', $exam), facPayload($course, ['max_multiple_screens' => 6]))
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect((int) $exam->fresh()->max_multiple_screens)->toBe(6);
});

it('mereset max_multiple_screens ke 2 saat deteksi monitor dimatikan', function () {
    $admin = facAdmin();
    $course = facCourse(facGuru());

    $this->actingAs($admin)
        ->post(route('admin.exams.store'), facPayload($course, [
            'detect_multiple_screens' => 0,
            'max_multiple_screens' => 9,
        ]))
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $exam = Exam::where('course_id', $course->id)->firstOrFail();

    expect((int) $exam->max_multiple_screens)->toBe(2)
        ->and((bool) $exam->detect_multiple_screens)->toBeFalse();
});

it('menolak max_multiple_screens di bawah batas minimum', function () {
    $admin = facAdmin();
    $course = facCourse(facGuru());

    $this->actingAs($admin)
        ->post(route('admin.exams.store'), facPayload($course, ['max_multiple_screens' => 1]))
        ->assertSessionHasErrors('max_multiple_screens')
        ->assertStatus(302);

    expect(Exam::where('course_id', $course->id)->count())->toBe(0);
});

it('menolak max_multiple_screens di atas batas maksimum', function () {
    $admin = facAdmin();
    $course = facCourse(facGuru());

    $this->actingAs($admin)
        ->post(route('admin.exams.store'), facPayload($course, ['max_multiple_screens' => 11]))
        ->assertSessionHasErrors('max_multiple_screens');
});

it('menyimpan dan memperbarui max_multiple_screens dari form guru', function () {
    $guru = facGuru();
    $course = facCourse($guru);

    $this->actingAs($guru)
        ->post(route('guru.exams.store'), facPayload($course, ['max_multiple_screens' => 5]))
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $exam = Exam::where('course_id', $course->id)->firstOrFail();
    expect((int) $exam->max_multiple_screens)->toBe(5);

    $this->actingAs($guru)
        ->put(route('guru.exams.update', $exam), facPayload($course, ['max_multiple_screens' => 8]))
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect((int) $exam->fresh()->max_multiple_screens)->toBe(8);
});

it('menampilkan input max_multiple_screens dan teks ujian dijeda di halaman create guru', function () {
    $guru = facGuru();
    facCourse($guru);

    $response = $this->actingAs($guru)->get(route('guru.exams.create'));

    $response->assertOk();
    $response->assertSee('data-anti-cheat-input="max_multiple_screens"', false);
    $response->assertSee('min="2" max="10"', false);

    expect(strtolower($response->getContent()))->toContain('ujian dijeda');
});

it('menampilkan enam label aturan anti-cheat di halaman show guru', function () {
    $guru = facGuru();
    $course = facCourse($guru);
    $exam = Exam::factory()->create([
        'course_id' => $course->id,
        'created_by' => $guru->id,
        'detect_tab_switch' => true,
        'detect_window_blur' => true,
        'detect_multiple_screens' => true,
        'detect_inactivity' => true,
        'require_fullscreen' => true,
        'block_keys_and_copy' => true,
    ]);

    $response = $this->actingAs($guru)->get(route('guru.exams.show', $exam));

    $response->assertOk();
    $response->assertSee('Aturan Anti-Cheat yang Akan Berlaku');
    $response->assertSee('Pindah tab / aplikasi lain');
    $response->assertSee('Jendela ujian kehilangan fokus');
    $response->assertSee('Monitor / layar tambahan');
    $response->assertSee('Tidak ada aktivitas');
    $response->assertSee('Keluar mode fullscreen');
    $response->assertSee('Shortcut terlarang / klik kanan / copy-paste');
});
