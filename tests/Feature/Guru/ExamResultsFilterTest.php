<?php

namespace Tests\Feature\Guru;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\SchoolClass;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function makeFilterResultsExam(): array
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

function makeFilterClass(string $name): SchoolClass
{
    return SchoolClass::create([
        'name' => $name,
        'education_level' => 'sma',
        'capacity' => 30,
        'is_general' => false,
    ]);
}

function makeFilterStudent(string $name, ?SchoolClass $class = null): User
{
    return User::factory()->create([
        'name' => $name,
        'role' => 'siswa',
        'school_class_id' => $class?->id,
        'is_active' => true,
    ]);
}

function makeFilterAttempt(Exam $exam, User $student, float $score, bool $passed): ExamAttempt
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
        'passed' => $passed,
        'status' => 'graded',
    ]);
}

test('filter nama hanya menampilkan siswa yang cocok', function () {
    [$guru, $exam] = makeFilterResultsExam();

    makeFilterAttempt($exam, makeFilterStudent('Andi Saputra'), 80, true);
    makeFilterAttempt($exam, makeFilterStudent('Citra Dewi'), 75, true);
    makeFilterAttempt($exam, makeFilterStudent('Budi Hartono'), 65, true);

    $response = $this->actingAs($guru)
        ->get(route('guru.exams.results', $exam) . '?name=and');

    $response->assertOk();
    $response->assertSee('Andi Saputra');
    $response->assertDontSee('Citra Dewi');
    $response->assertDontSee('Budi Hartono');
});

test('filter result passed hanya menampilkan siswa lulus', function () {
    [$guru, $exam] = makeFilterResultsExam();

    makeFilterAttempt($exam, makeFilterStudent('Andi Saputra'), 80, true);
    makeFilterAttempt($exam, makeFilterStudent('Citra Dewi'), 40, false);

    $response = $this->actingAs($guru)
        ->get(route('guru.exams.results', $exam) . '?result=passed');

    $response->assertOk();
    $response->assertSee('Andi Saputra');
    $response->assertDontSee('Citra Dewi');
});

test('filter rentang nilai min_score dan max_score diterapkan', function () {
    [$guru, $exam] = makeFilterResultsExam();

    makeFilterAttempt($exam, makeFilterStudent('Andi Saputra'), 85, true);
    makeFilterAttempt($exam, makeFilterStudent('Citra Dewi'), 50, false);
    makeFilterAttempt($exam, makeFilterStudent('Budi Hartono'), 72, true);

    $response = $this->actingAs($guru)
        ->get(route('guru.exams.results', $exam) . '?min_score=70&max_score=90');

    $response->assertOk();
    $response->assertSee('Andi Saputra');
    $response->assertSee('Budi Hartono');
    $response->assertDontSee('Citra Dewi');
});

test('filter class_id hanya menampilkan siswa pada kelas tersebut', function () {
    [$guru, $exam] = makeFilterResultsExam();

    $classA = makeFilterClass('Kelas Filter Alpha');
    $classB = makeFilterClass('Kelas Filter Beta');

    makeFilterAttempt($exam, makeFilterStudent('Andi Saputra', $classA), 80, true);
    makeFilterAttempt($exam, makeFilterStudent('Citra Dewi', $classB), 70, true);

    $response = $this->actingAs($guru)
        ->get(route('guru.exams.results', $exam) . '?class_id=' . $classA->id);

    $response->assertOk();
    $response->assertSee('Andi Saputra');
    $response->assertDontSee('Citra Dewi');
});

test('tab unattempted menampilkan siswa terdaftar secara urut abjad', function () {
    [$guru, $exam] = makeFilterResultsExam();

    foreach (['Citra Dewi', 'Andi Saputra', 'Budi Hartono'] as $name) {
        $student = makeFilterStudent($name);
        Enrollment::factory()->create([
            'user_id' => $student->id,
            'course_id' => $exam->course_id,
            'status' => 'active',
        ]);
    }

    $response = $this->actingAs($guru)
        ->get(route('guru.exams.results', $exam) . '?tab=unattempted');

    $response->assertOk();
    $response->assertSeeInOrder(['Andi Saputra', 'Budi Hartono', 'Citra Dewi']);
});
