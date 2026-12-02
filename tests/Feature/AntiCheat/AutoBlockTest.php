<?php

/**
 * Opsi C — Matriks aksi pelanggaran (berat vs ringan) & blokir otomatis.
 *
 * Memverifikasi §2.3 & §2.5:
 *  - 4 pelanggaran BERAT (tab, window blur, layar ganda, inaktivitas) SELALU
 *    mem-pause attempt + membuat incident `blocked`, tanpa melihat setting
 *    `anti_cheat_auto_block`.
 *  - 2 pelanggaran RINGAN (shortcut/copy, fullscreen) HANYA membuat incident
 *    `reviewing` pada kelipatan threshold, termasuk saat setting auto-block aktif.
 *  - Guest tidak punya akun: incident `user_id` null + `reviewing`, attempt
 *    di-auto-submit (default) atau dibiarkan `paused` (mode pengawas manual).
 *
 * Waktu dibekukan agar dedup fokus (2 detik) dapat diuji deterministik.
 */

use App\Models\CheatingIncident;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\Question;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\CheatingIncidentDetected;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

beforeEach(function () {
    Notification::fake();
    $this->travelTo(Carbon::parse('2026-01-05 08:00:00'));
});

dataset('ab heavy violation types', [
    'tab_switch',
    'window_blur',
    'multiple_screen',
    'inactivity',
]);

dataset('ab light violation types', [
    'key_block',
    'fullscreen_exit',
]);

/**
 * Exam dengan flag deteksi yang relevan untuk tipe pelanggaran tertentu.
 */
function abExamFor(string $type, array $attributes = []): Exam
{
    $flags = match ($type) {
        'tab_switch' => ['detect_tab_switch' => true, 'max_tab_switches' => 3],
        'window_blur' => ['detect_window_blur' => true, 'max_window_blurs' => 3],
        'multiple_screen' => ['detect_multiple_screens' => true, 'max_multiple_screens' => 2],
        'inactivity' => ['detect_inactivity' => true, 'max_inactivity_minutes' => 3],
        'key_block' => ['block_keys_and_copy' => true],
        'fullscreen_exit' => ['require_fullscreen' => true],
        default => [],
    };

    return Exam::factory()->create(array_merge($flags, $attributes));
}

/**
 * @return array{0: User, 1: ExamAttempt}
 */
function abStudentWithAttempt(Exam $exam): array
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

function abGuestAttempt(Exam $exam, array $attributes = []): ExamAttempt
{
    return ExamAttempt::create(array_merge([
        'exam_id' => $exam->id,
        'user_id' => null,
        'is_guest' => true,
        'guest_name' => 'Tamu Uji',
        'guest_token' => Str::random(32),
        'started_at' => now(),
        'status' => 'in_progress',
    ], $attributes));
}

/**
 * Memicu pelanggaran sampai threshold (atau `$times` kali) dengan jeda 3 detik
 * antar pelanggaran fokus agar tidak terkena dedup 2 detik.
 */
function abTriggerViolation(ExamAttempt $attempt, string $type, ?int $times = null): void
{
    $times ??= $attempt->effectiveThreshold($type);

    for ($i = 0; $i < $times; $i++) {
        $attempt->recordViolation($type);

        if (in_array($type, ['tab_switch', 'window_blur'], true)) {
            test()->travel(3)->seconds();
        }

        $attempt->refresh();

        if ($attempt->status !== 'in_progress') {
            return;
        }
    }
}

test('pelanggaran berat selalu mem-pause dan membuat incident blocked meski anti_cheat_auto_block nonaktif', function (string $type) {
    Setting::set('anti_cheat_auto_block', false, 'boolean', 'anti_cheat');

    $exam = abExamFor($type);
    [$student, $attempt] = abStudentWithAttempt($exam);

    abTriggerViolation($attempt, $type);

    $attempt->refresh();
    $incident = CheatingIncident::where('exam_attempt_id', $attempt->id)->latest('id')->first();

    expect($attempt->status)->toBe('paused')
        ->and($attempt->paused_at)->not->toBeNull()
        ->and($attempt->blocked_incident_id)->not->toBeNull()
        ->and($incident)->not->toBeNull()
        ->and($attempt->blocked_incident_id)->toBe($incident->id)
        ->and($student->fresh()->is_login_blocked)->toBeTrue()
        ->and($incident->status)->toBe(CheatingIncident::STATUS_BLOCKED)
        ->and($incident->blocked_at)->not->toBeNull()
        ->and($incident->auto_unblock_at)->not->toBeNull()
        ->and($incident->paused_at)->not->toBeNull();
})->with('ab heavy violation types');

test('pelanggaran ringan hanya membuat incident reviewing dan tidak mem-pause attempt meski auto block aktif', function (string $type) {
    Setting::set('anti_cheat_auto_block', true, 'boolean', 'anti_cheat');

    $exam = abExamFor($type);
    [$student, $attempt] = abStudentWithAttempt($exam);

    abTriggerViolation($attempt, $type);

    $attempt->refresh();
    $incident = CheatingIncident::where('exam_attempt_id', $attempt->id)->latest('id')->first();

    expect($attempt->status)->toBe('in_progress')
        ->and($attempt->paused_at)->toBeNull()
        ->and($attempt->blocked_incident_id)->toBeNull()
        ->and($incident)->not->toBeNull()
        ->and($incident->status)->toBe(CheatingIncident::STATUS_REVIEWING)
        ->and($incident->paused_at)->toBeNull()
        ->and($incident->blocked_at)->toBeNull()
        ->and($incident->auto_unblock_at)->toBeNull()
        ->and($student->fresh()->is_login_blocked)->toBeFalse();
})->with('ab light violation types');

test('key block di bawah threshold hanya menambah counter tanpa incident', function () {
    $exam = abExamFor('key_block');
    [, $attempt] = abStudentWithAttempt($exam);

    $threshold = $attempt->effectiveThreshold('key_block');

    abTriggerViolation($attempt, 'key_block', $threshold - 1);

    expect($attempt->fresh()->key_blocks)->toBe($threshold - 1)
        ->and(CheatingIncident::where('exam_attempt_id', $attempt->id)->count())->toBe(0);
});

test('key block pada kelipatan threshold membuat dua incident peringatan', function () {
    $exam = abExamFor('key_block');
    [, $attempt] = abStudentWithAttempt($exam);

    $threshold = $attempt->effectiveThreshold('key_block');

    abTriggerViolation($attempt, 'key_block', $threshold * 2);

    $incidents = CheatingIncident::where('exam_attempt_id', $attempt->id)
        ->orderBy('id')
        ->get();

    expect($attempt->fresh()->key_blocks)->toBe($threshold * 2)
        ->and($incidents)->toHaveCount(2)
        ->and($incidents->pluck('type')->unique()->all())->toBe(['key_block_warning'])
        ->and($incidents->pluck('status')->unique()->all())->toBe([CheatingIncident::STATUS_REVIEWING]);
});

test('incident blocked konsisten terisi blocked_at/auto_unblock_at/paused_at dan incident reviewing tidak', function () {
    $heavyExam = abExamFor('tab_switch');
    [, $heavyAttempt] = abStudentWithAttempt($heavyExam);
    abTriggerViolation($heavyAttempt, 'tab_switch');

    $lightExam = abExamFor('fullscreen_exit');
    [, $lightAttempt] = abStudentWithAttempt($lightExam);
    abTriggerViolation($lightAttempt, 'fullscreen_exit');

    $blocked = CheatingIncident::where('exam_attempt_id', $heavyAttempt->id)->latest('id')->first();
    $reviewing = CheatingIncident::where('exam_attempt_id', $lightAttempt->id)->latest('id')->first();

    expect($blocked->status)->toBe(CheatingIncident::STATUS_BLOCKED)
        ->and($blocked->blocked_at)->not->toBeNull()
        ->and($blocked->auto_unblock_at)->not->toBeNull()
        ->and($blocked->paused_at)->not->toBeNull()
        ->and($reviewing->status)->toBe(CheatingIncident::STATUS_REVIEWING)
        ->and($reviewing->blocked_at)->toBeNull()
        ->and($reviewing->auto_unblock_at)->toBeNull()
        ->and($reviewing->paused_at)->toBeNull();
});

test('notifyStakeholders dipanggil sekali per pause ke admin dan instruktur', function () {
    $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
    $instructor = User::factory()->create(['role' => 'guru']);

    $course = Course::factory()->create(['instructor_id' => $instructor->id]);
    $exam = abExamFor('tab_switch', ['course_id' => $course->id]);

    [, $attempt] = abStudentWithAttempt($exam);

    abTriggerViolation($attempt, 'tab_switch');

    Notification::assertSentTo($admin, CheatingIncidentDetected::class);
    Notification::assertSentTo($instructor, CheatingIncidentDetected::class);
    Notification::assertSentToTimes($admin, CheatingIncidentDetected::class, 1);
    Notification::assertSentToTimes($instructor, CheatingIncidentDetected::class, 1);
    Notification::assertCount(2);
});

test('guest auto-submit default menghentikan attempt dengan status submitted dan incident reviewing tanpa user', function () {
    Setting::set('anti_cheat_guest_pause_autosubmit', true, 'boolean', 'anti_cheat');

    $exam = abExamFor('tab_switch');

    // Essay manual agar autoGrade tidak mengubah status menjadi `graded`.
    $essay = Question::factory()->create([
        'exam_id' => $exam->id,
        'type' => 'essay',
        'essay_grading_mode' => 'manual',
        'points' => 10,
    ]);

    $attempt = abGuestAttempt($exam);
    $attempt->answers()->create(['question_id' => $essay->id, 'answer' => 'Jawaban tamu']);

    abTriggerViolation($attempt, 'tab_switch');

    $attempt->refresh();
    $incident = CheatingIncident::where('exam_attempt_id', $attempt->id)->latest('id')->first();

    expect($attempt->status)->toBe('submitted')
        ->and($attempt->paused_at)->toBeNull()
        ->and($attempt->auto_submitted_reason)->toBe('violation:tab_switch_threshold')
        ->and($incident->user_id)->toBeNull()
        ->and($incident->status)->toBe(CheatingIncident::STATUS_REVIEWING)
        ->and($incident->blocked_at)->toBeNull();
});

test('guest dengan auto-submit nonaktif tetap paused dan menyimpan blocked_incident_id', function () {
    Setting::set('anti_cheat_guest_pause_autosubmit', false, 'boolean', 'anti_cheat');

    $exam = abExamFor('tab_switch');
    $attempt = abGuestAttempt($exam);

    abTriggerViolation($attempt, 'tab_switch');

    $attempt->refresh();
    $incident = CheatingIncident::where('exam_attempt_id', $attempt->id)->latest('id')->first();

    expect($attempt->status)->toBe('paused')
        ->and($attempt->auto_submitted_reason)->toBeNull()
        ->and($attempt->blocked_incident_id)->not->toBeNull()
        ->and($attempt->blocked_incident_id)->toBe($incident->id)
        ->and($incident->status)->toBe(CheatingIncident::STATUS_REVIEWING)
        ->and($incident->paused_at)->not->toBeNull();
});

test('blocked_incident_id pada attempt menunjuk incident pemicu yang benar', function () {
    $exam = abExamFor('window_blur');
    [, $attempt] = abStudentWithAttempt($exam);

    abTriggerViolation($attempt, 'window_blur');

    $attempt->refresh();
    $incident = $attempt->blockedIncident;

    expect($incident)->not->toBeNull()
        ->and($incident->id)->toBe($attempt->blocked_incident_id)
        ->and($incident->exam_attempt_id)->toBe($attempt->id)
        ->and($incident->type)->toBe('window_blur_threshold')
        ->and($incident->status)->toBe(CheatingIncident::STATUS_BLOCKED);
});
