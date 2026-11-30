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
