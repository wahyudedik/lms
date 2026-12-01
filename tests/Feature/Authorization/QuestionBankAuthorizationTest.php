<?php

namespace Tests\Feature\Authorization;

use App\Models\Course;
use App\Models\Exam;
use App\Models\Question;
use App\Models\QuestionBank;
use App\Models\QuestionBankImportHistory;
use App\Models\School;
use App\Models\User;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/

function qbAuthUser(string $role, ?int $schoolId = null): User
{
    return User::factory()->create([
        'role' => $role,
        'school_id' => $schoolId,
        'email_verified_at' => now(),
        'is_active' => true,
    ]);
}

function qbAuthBankQuestion(User $owner, bool $shared = false): QuestionBank
{
    return QuestionBank::create([
        'created_by' => $owner->id,
        'type' => 'mcq_single',
        'question_text' => 'Soal bank milik ' . $owner->id,
        'difficulty' => 'easy',
        'default_points' => 1,
        'options' => [
            ['id' => 'A', 'text' => 'Satu'],
            ['id' => 'B', 'text' => 'Dua'],
        ],
        'correct_answer' => 'A',
        'is_active' => true,
        'is_shared' => $shared,
    ]);
}

function qbAuthExam(User $guru): Exam
{
    $course = Course::factory()->create(['instructor_id' => $guru->id]);

    return Exam::factory()->create([
        'course_id' => $course->id,
        'created_by' => $guru->id,
    ]);
}

/*
|--------------------------------------------------------------------------
| P1 #4: Policy akhirnya dipanggil di Admin\QuestionBankController
|--------------------------------------------------------------------------
*/

test('guru tidak boleh mengakses route admin question bank', function () {
    $guru = qbAuthUser('guru');

    $this->actingAs($guru)
        ->get(route('admin.question-bank.index'))
        ->assertForbidden();
});

test('siswa tidak boleh mengakses route admin question bank', function () {
    $siswa = qbAuthUser('siswa');

    $this->actingAs($siswa)
        ->get(route('admin.question-bank.index'))
        ->assertForbidden();
});

test('admin bisa mengakses index question bank', function () {
    $admin = qbAuthUser('admin');

    $this->actingAs($admin)
        ->get(route('admin.question-bank.index'))
        ->assertOk();
});

/*
|--------------------------------------------------------------------------
| P1 #4: IDOR riwayat import (importHistoryShow / importHistoryDelete)
|--------------------------------------------------------------------------
*/

test('admin sekolah A tidak boleh membuka riwayat import sekolah B', function () {
    $schoolA = School::factory()->create();
    $schoolB = School::factory()->create();

    $adminA = qbAuthUser('admin', $schoolA->id);
    $adminB = qbAuthUser('admin', $schoolB->id);

    $historyB = QuestionBankImportHistory::create([
        'user_id' => $adminB->id,
        'filename' => 'milik-sekolah-b.xlsx',
        'file_size' => 1024,
        'status' => 'completed',
    ]);

    $this->actingAs($adminA)
        ->get(route('admin.question-bank.import-history.show', $historyB))
        ->assertForbidden();
});

test('admin sekolah A tidak boleh menghapus riwayat import sekolah B dan record tetap ada', function () {
    $schoolA = School::factory()->create();
    $schoolB = School::factory()->create();

    $adminA = qbAuthUser('admin', $schoolA->id);
    $adminB = qbAuthUser('admin', $schoolB->id);

    $historyB = QuestionBankImportHistory::create([
        'user_id' => $adminB->id,
        'filename' => 'hapus-sekolah-b.xlsx',
        'file_size' => 2048,
        'status' => 'completed',
    ]);

    $this->actingAs($adminA)
        ->delete(route('admin.question-bank.import-history.delete', $historyB))
        ->assertForbidden();

    expect(QuestionBankImportHistory::whereKey($historyB->id)->exists())->toBeTrue();
});

test('admin sekolah yang sama boleh membuka riwayat import rekannya', function () {
    $school = School::factory()->create();

    $admin1 = qbAuthUser('admin', $school->id);
    $admin2 = qbAuthUser('admin', $school->id);

    $history = QuestionBankImportHistory::create([
        'user_id' => $admin2->id,
        'filename' => 'sekolah-sama.xlsx',
        'file_size' => 512,
        'status' => 'completed',
        'total_rows' => 1,
        'imported_count' => 1,
    ]);

    $this->actingAs($admin1)
        ->get(route('admin.question-bank.import-history.show', $history))
        ->assertOk();
});

test('pemilik riwayat import selalu boleh membuka riwayatnya sendiri', function () {
    $admin = qbAuthUser('admin');

    $history = QuestionBankImportHistory::create([
        'user_id' => $admin->id,
        'filename' => 'milik-sendiri.xlsx',
        'file_size' => 256,
        'status' => 'completed',
    ]);

    $this->actingAs($admin)
        ->get(route('admin.question-bank.import-history.show', $history))
        ->assertOk();
});

test('daftar riwayat import hanya menampilkan milik sekolah sendiri', function () {
    $schoolA = School::factory()->create();
    $schoolB = School::factory()->create();

    $adminA = qbAuthUser('admin', $schoolA->id);
    $adminB = qbAuthUser('admin', $schoolB->id);

    QuestionBankImportHistory::create([
        'user_id' => $adminA->id,
        'filename' => 'punya-a.xlsx',
        'file_size' => 100,
        'status' => 'completed',
    ]);

    QuestionBankImportHistory::create([
        'user_id' => $adminB->id,
        'filename' => 'punya-b.xlsx',
        'file_size' => 100,
        'status' => 'completed',
    ]);

    $this->actingAs($adminA)
        ->get(route('admin.question-bank.import-history'))
        ->assertOk()
        ->assertSee('punya-a.xlsx', false)
        ->assertDontSee('punya-b.xlsx', false);
});

/*
|--------------------------------------------------------------------------
| P1 #5: importFromBank tidak boleh meng-clone soal privat guru lain
|--------------------------------------------------------------------------
*/

test('guru tidak bisa import soal privat milik guru lain ke ujian', function () {
    $guru1 = qbAuthUser('guru');
    $guru2 = qbAuthUser('guru');

    $exam = qbAuthExam($guru1);
    $privateQuestion = qbAuthBankQuestion($guru2, false);

    $response = $this->actingAs($guru1)->postJson(
        route('guru.exams.questions.import-from-bank', $exam),
        ['question_ids' => [$privateQuestion->id]]
    );

    $response->assertForbidden();
    expect(Question::where('exam_id', $exam->id)->count())->toBe(0);
    expect($privateQuestion->fresh()->times_used)->toBe(0);
});

test('guru bisa import soal yang dibagikan (is_shared = true)', function () {
    $guru1 = qbAuthUser('guru');
    $guru2 = qbAuthUser('guru');

    $exam = qbAuthExam($guru1);
    $sharedQuestion = qbAuthBankQuestion($guru2, true);

    $response = $this->actingAs($guru1)->postJson(
        route('guru.exams.questions.import-from-bank', $exam),
        ['question_ids' => [$sharedQuestion->id]]
    );

    $response->assertOk()->assertJsonPath('imported', 1);
    expect(Question::where('exam_id', $exam->id)->count())->toBe(1);
});

test('guru bisa import soal miliknya sendiri', function () {
    $guru = qbAuthUser('guru');

    $exam = qbAuthExam($guru);
    $ownQuestion = qbAuthBankQuestion($guru, false);

    $response = $this->actingAs($guru)->postJson(
        route('guru.exams.questions.import-from-bank', $exam),
        ['question_ids' => [$ownQuestion->id]]
    );

    $response->assertOk()->assertJsonPath('imported', 1);
    expect(Question::where('exam_id', $exam->id)->count())->toBe(1);
});
