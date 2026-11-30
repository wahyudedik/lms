<?php

namespace Tests\Feature;

use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class LandingPageTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function test_landing_page_returns_200(): void
    {
        School::factory()->create(['is_landing_active' => true]);

        $response = $this->get('/');

        $response->assertStatus(200);
    }

    #[Test]
    public function test_landing_page_displays_active_school_name(): void
    {
        $school = School::factory()->create([
            'name' => 'Sekolah Aktif Test',
            'is_landing_active' => true,
        ]);

        $response = $this->get('/');

        $response->assertStatus(200);
        $response->assertSee('Sekolah Aktif Test');
    }

    #[Test]
    public function test_landing_page_falls_back_to_first_school_when_none_active(): void
    {
        $firstSchool = School::factory()->create([
            'name' => 'Sekolah Pertama',
            'is_landing_active' => false,
        ]);
        School::factory()->create([
            'name' => 'Sekolah Kedua',
            'is_landing_active' => false,
        ]);

        $response = $this->get('/');

        $response->assertStatus(200);
        $response->assertSee('Sekolah Pertama');
    }

    #[Test]
    public function test_landing_page_shows_no_exams_message_when_empty(): void
    {
        School::factory()->create(['is_landing_active' => true]);

        $response = $this->get('/');

        $response->assertStatus(200);
        $response->assertSee('MAPEL Ujian');
        $response->assertSee('Belum ada ujian yang dijadwalkan');
    }

    #[Test]
    public function test_landing_page_uses_cache(): void
    {
        $school = School::factory()->create(['is_landing_active' => true]);

        // Clear cache first
        Cache::forget(School::CACHE_KEY_ACTIVE_LANDING);

        $this->get('/');

        $this->assertTrue(Cache::has(School::CACHE_KEY_ACTIVE_LANDING));
    }

    #[Test]
    public function test_landing_page_shows_hero_title(): void
    {
        School::factory()->create([
            'is_landing_active' => true,
            'hero_title' => 'Judul Hero Kustom',
        ]);

        $response = $this->get('/');

        $response->assertSee('Judul Hero Kustom');
    }

    #[Test]
    public function test_landing_page_shows_default_hero_title_when_null(): void
    {
        School::factory()->create([
            'is_landing_active' => true,
            'hero_title' => null,
        ]);

        $response = $this->get('/');

        $response->assertSee('Get your');
        $response->assertSee('Education');
        $response->assertSee('today!');
    }

    #[Test]
    public function test_landing_page_shows_published_exam(): void
    {
        $school = School::factory()->create(['is_landing_active' => true]);

        $this->createExamForSchool($school, [
            'title' => 'Ujian Matematika Kelas X',
            'is_published' => true,
            'published_at' => now(),
        ]);

        $response = $this->get('/');

        $response->assertStatus(200);
        $response->assertSee('MAPEL Ujian');
        $response->assertSee('Ujian Matematika Kelas X');
    }

    #[Test]
    public function test_landing_page_does_not_show_draft_exam(): void
    {
        $school = School::factory()->create(['is_landing_active' => true]);

        $this->createExamForSchool($school, [
            'title' => 'Ujian Draft Rahasia',
            'is_published' => false,
            'published_at' => null,
        ]);

        $response = $this->get('/');

        $response->assertStatus(200);
        $response->assertDontSee('Ujian Draft Rahasia');
    }

    #[Test]
    public function test_landing_page_shows_published_exam_created_by_admin_even_if_instructor_differs(): void
    {
        $school = School::factory()->create(['is_landing_active' => true]);
        $otherSchool = School::factory()->create();

        // Admin belongs to the active school but the course instructor belongs to another school.
        $admin = User::factory()->create(['school_id' => $school->id, 'role' => 'admin']);
        $instructor = User::factory()->create(['school_id' => $otherSchool->id, 'role' => 'guru']);
        $course = \App\Models\Course::factory()->create([
            'instructor_id' => $instructor->id,
            'status' => 'published',
        ]);

        \App\Models\Exam::factory()->create([
            'course_id' => $course->id,
            'created_by' => $admin->id,
            'title' => 'Ujian Dibuat Admin Lintas Sekolah',
            'is_published' => true,
            'published_at' => now(),
        ]);

        $response = $this->get('/');

        $response->assertStatus(200);
        $response->assertSee('Ujian Dibuat Admin Lintas Sekolah');
    }

    #[Test]
    public function test_landing_page_shows_published_exam_when_instructor_has_no_school(): void
    {
        $school = School::factory()->create(['is_landing_active' => true]);

        // Legacy instructor without a school_id must not hide the exam.
        $instructor = User::factory()->create(['school_id' => null, 'role' => 'guru']);
        $course = \App\Models\Course::factory()->create([
            'instructor_id' => $instructor->id,
            'status' => 'published',
        ]);

        \App\Models\Exam::factory()->create([
            'course_id' => $course->id,
            'created_by' => $instructor->id,
            'title' => 'Ujian Tanpa Pengajar',
            'is_published' => true,
            'published_at' => now(),
        ]);

        $response = $this->get('/');

        $response->assertStatus(200);
        $response->assertSee('Ujian Tanpa Pengajar');
    }

    #[Test]
    public function test_landing_page_hides_published_exam_from_another_school(): void
    {
        School::factory()->create(['is_landing_active' => true]);
        $otherSchool = School::factory()->create();

        $instructor = User::factory()->create(['school_id' => $otherSchool->id, 'role' => 'guru']);
        $course = \App\Models\Course::factory()->create([
            'instructor_id' => $instructor->id,
            'status' => 'published',
        ]);

        \App\Models\Exam::factory()->create([
            'course_id' => $course->id,
            'created_by' => $instructor->id,
            'title' => 'Ujian Milik Sekolah Lain',
            'is_published' => true,
            'published_at' => now(),
        ]);

        $response = $this->get('/');

        $response->assertStatus(200);
        $response->assertDontSee('Ujian Milik Sekolah Lain');
    }

    /**
     * Create a published course + exam belonging to the given school.
     */
    private function createExamForSchool(School $school, array $attributes = []): \App\Models\Exam
    {
        $instructor = User::factory()->create([
            'school_id' => $school->id,
            'role' => 'guru',
        ]);

        $course = \App\Models\Course::factory()->create([
            'instructor_id' => $instructor->id,
            'status' => 'published',
        ]);

        return \App\Models\Exam::factory()->create(array_merge([
            'course_id' => $course->id,
            'created_by' => $instructor->id,
        ], $attributes));
    }
}
