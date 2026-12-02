<?php

/**
 * Opsi C — Pause & Resume attempt.
 *
 * Memverifikasi siklus hidup status `paused`:
 *  - pelanggaran berat mem-pause attempt + memblokir login,
 *  - timer dibekukan selama jeda (tidak dobel hitung `paused_seconds`),
 *  - `resumeFromPause()` mengakumulasi jeda & mereset counter pemicu,
 *  - attempt yang dijeda tidak bisa menyimpan jawaban / submit / dibuka.
 *
 * Waktu dibekukan di awal setiap test agar aritmetika detik deterministik.
 */

use App\Models\Answer;
use App\Models\CheatingIncident;
use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\Question;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
    $this->travelTo(Carbon::parse('2026-01-05 08:00:00'));
});

function prExam(array $attributes = []): Exam
{
    return Exam::factory()->create(array_merge([
        'duration_minutes' => 60,
        'detect_tab_switch' => true,
        'max_tab_switches' => 3,
    ], $attributes));
}

/**
 * @return array{0: User, 1: ExamAttempt}
 */
function prStudentWithAttempt(Exam $exam): array
{
    $student = User::factory()->create(['role' => 'siswa']);

    Enrollment::factory()->create([
        'user_id' => $student->id,
        'course_id' => $exam->course_id,
        'status' => 'active',
    ]);

    $attempt = ExamAttempt::create([
        'exam_id' => $exam->id,
        'user_id' => $student->id,
        'status' => 'in_progress',
        'started_at' => now(),
    ]);

    return [$student, $attempt];
}

/**
 * Memicu pelanggaran berat lewat jalur asli (tab switch) sampai ter-pause.
 */
function prPauseViaTabSwitch(ExamAttempt $attempt): void
{
    for ($i = 0; $i < 3; $i++) {
        $attempt->recordViolation('tab_switch');
        test()->travel(3)->seconds();
    }

    $attempt->refresh();
}

/**
 * Menyiapkan kondisi paused secara eksplisit pada waktu sekarang sehingga
 * perhitungan durasi jeda dapat diuji dengan angka pasti.
 */
function prForcePause(ExamAttempt $attempt, string $reason = 'Uji jeda'): CheatingIncident
{
    $incident = CheatingIncident::create([
        'user_id' => $attempt->user_id,
        'exam_id' => $attempt->exam_id,
        'exam_attempt_id' => $attempt->id,
        'type' => 'tab_switch_threshold',
        'reason' => $reason,
        'status' => CheatingIncident::STATUS_BLOCKED,
        'blocked_at' => now(),
        'paused_at' => now(),
        'auto_unblock_at' => now()->addDays(7),
    ]);

    $attempt->forceFill([
        'status' => 'paused',
        'paused_at' => now(),
        'blocked_incident_id' => $incident->id,
        'tab_switches' => 3,
    ])->save();

    $attempt->user?->blockLogin($reason);

    return $incident;
}

test('tab switch mencapai threshold mem-pause attempt, membuat incident blocked, dan memblokir login', function () {
    $exam = prExam(['max_tab_switches' => 3]);
    [$student, $attempt] = prStudentWithAttempt($exam);

    prPauseViaTabSwitch($attempt);

    $attempt->refresh();
    $student->refresh();

    expect($attempt->status)->toBe('paused')
        ->and($attempt->paused_at)->not->toBeNull()
        ->and($attempt->blocked_incident_id)->not->toBeNull()
        ->and($student->is_login_blocked)->toBeTrue();

    $incident = CheatingIncident::find($attempt->blocked_incident_id);

    expect($incident)->not->toBeNull()
        ->and($incident->type)->toBe('tab_switch_threshold')
        ->and($incident->status)->toBe(CheatingIncident::STATUS_BLOCKED);
});

test('timer dibekukan selama attempt dijeda', function () {
    $exam = prExam();
    [, $attempt] = prStudentWithAttempt($exam);

    $this->travel(120)->seconds();
    prForcePause($attempt);

    $remainingAtPause = $attempt->fresh()->getTimeRemaining();

    expect($remainingAtPause)->toBe(3480);

    $this->travel(60)->seconds();

    expect($attempt->fresh()->getTimeRemaining())->toBe($remainingAtPause);
});

test('getTimeRemaining tidak menghitung paused_seconds dua kali', function () {
    $exam = prExam(['duration_minutes' => 60]);
    [, $attempt] = prStudentWithAttempt($exam);

    // 120 detik sudah pernah dijeda (pause selesai), lalu 300 detik berjalan.
    $attempt->forceFill(['paused_seconds' => 120])->save();

    $this->travel(300)->seconds();

    // 3600 - (300 - 120) = 3420
    expect($attempt->fresh()->getTimeRemaining())->toBe(3420);
});

test('resumeFromPause mengakumulasi paused_seconds, menaikkan resume_count, dan mengembalikan status in_progress', function () {
    $exam = prExam();
    [, $attempt] = prStudentWithAttempt($exam);

    $this->travel(300)->seconds();
    prForcePause($attempt);

    $this->travel(90)->seconds();

    $resumed = $attempt->fresh()->resumeFromPause();

    $attempt->refresh();

    expect($resumed)->toBeTrue()
        ->and($attempt->status)->toBe('in_progress')
        ->and($attempt->paused_at)->toBeNull()
        ->and($attempt->resume_count)->toBe(1)
        ->and((int) $attempt->paused_seconds)->toBe(90);
});

test('counter pemicu direset saat resume dan nilai pra-resume tersimpan di details incident', function () {
    $exam = prExam(['max_tab_switches' => 3]);
    [, $attempt] = prStudentWithAttempt($exam);

    prPauseViaTabSwitch($attempt);

    $attempt->refresh();
    expect($attempt->tab_switches)->toBe(3);

    $incidentId = $attempt->blocked_incident_id;
    $attempt->resumeFromPause();
    $attempt->refresh();

    expect($attempt->tab_switches)->toBe(0);

    $incident = CheatingIncident::find($incidentId)->fresh();

    expect($incident->details['pre_resume_counters'] ?? null)->toBe(['tab_switches' => 3])
        ->and($incident->resumed_at)->not->toBeNull();
});

test('sisa waktu setelah resume sama dengan durasi dikurangi waktu aktif', function () {
    $exam = prExam(['duration_minutes' => 60]);
    [, $attempt] = prStudentWithAttempt($exam);

    $this->travel(300)->seconds();
    prForcePause($attempt);

    $this->travel(600)->seconds(); // dijeda 10 menit
    $attempt->refresh()->resumeFromPause();

    $this->travel(60)->seconds();

    // 3600 - (300 aktif + 60 aktif) = 3240; 600 detik jeda tidak dihitung.
    expect($attempt->fresh()->getTimeRemaining())->toBe(3240);
});

test('resume tanpa pause mengembalikan false tanpa perubahan', function () {
    $exam = prExam();
    [, $attempt] = prStudentWithAttempt($exam);

    $result = $attempt->resumeFromPause();

    expect($result)->toBeFalse()
        ->and($attempt->fresh()->status)->toBe('in_progress')
        ->and($attempt->fresh()->resume_count)->toBe(0);
});

test('resume attempt yang sudah submitted mengembalikan false', function () {
    $exam = prExam();
    [, $attempt] = prStudentWithAttempt($exam);

    $attempt->forceFill(['status' => 'submitted', 'submitted_at' => now()])->save();

    expect($attempt->fresh()->resumeFromPause())->toBeFalse()
        ->and($attempt->fresh()->status)->toBe('submitted');
});

test('saveAnswer saat paused mengembalikan 423 dan jawaban tidak tersimpan', function () {
    $exam = prExam();
    $question = Question::factory()->create(['exam_id' => $exam->id]);

    [$student, $attempt] = prStudentWithAttempt($exam);
    prForcePause($attempt);

    $answer = $attempt->answers()->create([
        'question_id' => $question->id,
        'answer' => null,
    ]);

    $response = $this->actingAs($student)->postJson(
        route('siswa.exams.save-answer', $attempt->fresh()),
        ['question_id' => $question->id, 'answer' => 'B']
    );

    $response->assertStatus(423)
        ->assertJson(['paused' => true]);

    expect(Answer::find($answer->id)->answer)->toBeNull();
});

test('submit saat paused ditolak dan status tetap paused', function () {
    $exam = prExam();
    [$student, $attempt] = prStudentWithAttempt($exam);
    prForcePause($attempt);

    $this->actingAs($student)->postJson(route('siswa.exams.submit', $attempt->fresh()))
        ->assertStatus(423);

    // Model-level guard: submit() tidak boleh membajak attempt yang dijeda.
    $attempt->refresh()->submit();

    expect($attempt->fresh()->status)->toBe('paused')
        ->and($attempt->fresh()->submitted_at)->toBeNull();
});

test('take saat paused mengarahkan ke halaman blocked alih-alih halaman ujian', function () {
    $exam = prExam();
    $question = Question::factory()->create(['exam_id' => $exam->id]);

    [$student, $attempt] = prStudentWithAttempt($exam);
    $attempt->answers()->create(['question_id' => $question->id, 'answer' => null]);

    prForcePause($attempt);

    $response = $this->actingAs($student)->get(route('siswa.exams.take', $attempt->fresh()));

    $response->assertRedirect(route('siswa.exams.blocked', $attempt->fresh()));
});

test('hasTimeExpired bernilai false saat attempt dijeda meski sisa waktu nol', function () {
    $exam = prExam(['duration_minutes' => 1]);
    [, $attempt] = prStudentWithAttempt($exam);

    $this->travel(60)->seconds();
    prForcePause($attempt, 'Uji freeze di sisa nol');

    $attempt->refresh();

    expect($attempt->getTimeRemaining())->toBe(0)
        ->and($attempt->hasTimeExpired())->toBeFalse()
        ->and($attempt->isTimeUp())->toBeFalse();
});

test('time_spent setelah submit pasca-resume hanya menghitung waktu aktif', function () {
    $exam = prExam(['duration_minutes' => 60]);
    [, $attempt] = prStudentWithAttempt($exam);

    $this->travel(600)->seconds();
    prForcePause($attempt);

    $this->travel(300)->seconds();
    $attempt->refresh()->resumeFromPause();

    $this->travel(60)->seconds();
    $attempt->refresh()->submit();

    // 960 detik total - 300 detik jeda = 660 detik aktif.
    expect($attempt->fresh()->time_spent)->toEqualWithDelta(660, 1);
});
