<?php

/**
 * Opsi C — Command `cheating:auto-unblock`.
 *
 * Memverifikasi jaring pengaman §11: insiden yang melewati `auto_unblock_at`
 * (atau fallback `--days`) di-resolve, user dibuka blokirnya, dan attempt yang
 * masih `paused` dilanjutkan kembali — termasuk mode `--dry-run` yang tidak
 * boleh mengubah apa pun, serta attempt yang sudah `submitted`/`in_progress`.
 */

use App\Models\CheatingIncident;
use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
    $this->travelTo(Carbon::parse('2026-01-05 08:00:00'));
});

/**
 * @return array{0: User, 1: ExamAttempt}
 */
function auPausedAttempt(): array
{
    $exam = Exam::factory()->create();
    $student = User::factory()->create(['role' => 'siswa']);

    Enrollment::factory()->create([
        'user_id' => $student->id,
        'course_id' => $exam->course_id,
        'status' => 'active',
    ]);

    $attempt = ExamAttempt::create([
        'exam_id' => $exam->id,
        'user_id' => $student->id,
        'status' => 'paused',
        'started_at' => now()->subMinutes(10),
        'paused_at' => now(),
        'tab_switches' => 3,
    ]);

    return [$student, $attempt];
}

function auIncident(ExamAttempt $attempt, array $attributes = []): CheatingIncident
{
    return CheatingIncident::create(array_merge([
        'user_id' => $attempt->user_id,
        'exam_id' => $attempt->exam_id,
        'exam_attempt_id' => $attempt->id,
        'type' => 'tab_switch_threshold',
        'reason' => 'Uji auto-unblock',
        'status' => CheatingIncident::STATUS_BLOCKED,
        'blocked_at' => now()->subDays(8),
        'paused_at' => now()->subDays(8),
        'auto_unblock_at' => now()->subMinute(),
    ], $attributes));
}

test('insiden blocked yang melewati auto_unblock_at membuka blokir user dan melanjutkan attempt', function () {
    [$student, $attempt] = auPausedAttempt();

    $incident = auIncident($attempt);
    $attempt->forceFill(['blocked_incident_id' => $incident->id])->save();
    $student->blockLogin('Uji blokir');

    $this->artisan('cheating:auto-unblock')->assertSuccessful();

    expect($incident->fresh()->status)->toBe(CheatingIncident::STATUS_RESOLVED)
        ->and($incident->fresh()->resolved_at)->not->toBeNull()
        ->and($student->fresh()->is_login_blocked)->toBeFalse()
        ->and($attempt->fresh()->status)->toBe('in_progress')
        ->and($attempt->fresh()->paused_at)->toBeNull()
        ->and($attempt->fresh()->resume_count)->toBe(1);
});

test('insiden reviewing yang melewati auto_unblock_at ikut diproses dan attempt dilanjutkan', function () {
    [$student, $attempt] = auPausedAttempt();

    $incident = auIncident($attempt, [
        'type' => 'key_block_warning',
        'status' => CheatingIncident::STATUS_REVIEWING,
        'blocked_at' => null,
    ]);
    $attempt->forceFill(['blocked_incident_id' => $incident->id])->save();

    $this->artisan('cheating:auto-unblock')->assertSuccessful();

    expect($incident->fresh()->status)->toBe(CheatingIncident::STATUS_RESOLVED)
        ->and($attempt->fresh()->status)->toBe('in_progress')
        ->and($attempt->fresh()->resume_count)->toBe(1);
});

test('mode dry-run tidak mengubah data dan menampilkan tabel berisi Attempt ID', function () {
    [$student, $attempt] = auPausedAttempt();

    $incident = auIncident($attempt);
    $attempt->forceFill(['blocked_incident_id' => $incident->id])->save();
    $student->blockLogin('Uji blokir');

    $this->artisan('cheating:auto-unblock', ['--dry-run' => true])
        ->expectsOutputToContain('Attempt ID')
        ->assertSuccessful();

    expect($incident->fresh()->status)->toBe(CheatingIncident::STATUS_BLOCKED)
        ->and($incident->fresh()->resolved_at)->toBeNull()
        ->and($student->fresh()->is_login_blocked)->toBeTrue()
        ->and($attempt->fresh()->status)->toBe('paused');
});

test('fallback --days memproses insiden blocked tanpa auto_unblock_at yang sudah lama', function () {
    [$student, $attempt] = auPausedAttempt();

    $incident = auIncident($attempt, [
        'auto_unblock_at' => null,
        'blocked_at' => now()->subDays(9),
        'paused_at' => now()->subDays(9),
    ]);
    $attempt->forceFill(['blocked_incident_id' => $incident->id])->save();
    $student->blockLogin('Uji blokir');

    $this->artisan('cheating:auto-unblock', ['--days' => 7])->assertSuccessful();

    expect($incident->fresh()->status)->toBe(CheatingIncident::STATUS_RESOLVED)
        ->and($student->fresh()->is_login_blocked)->toBeFalse()
        ->and($attempt->fresh()->status)->toBe('in_progress');
});

test('insiden yang belum kedaluwarsa tidak disentuh', function () {
    [$student, $attempt] = auPausedAttempt();

    $incident = auIncident($attempt, [
        'auto_unblock_at' => now()->addDays(3),
        'blocked_at' => now(),
        'paused_at' => now(),
    ]);
    $attempt->forceFill(['blocked_incident_id' => $incident->id])->save();
    $student->blockLogin('Uji blokir');

    $this->artisan('cheating:auto-unblock')->assertSuccessful();

    expect($incident->fresh()->status)->toBe(CheatingIncident::STATUS_BLOCKED)
        ->and($student->fresh()->is_login_blocked)->toBeTrue()
        ->and($attempt->fresh()->status)->toBe('paused')
        ->and($attempt->fresh()->resume_count)->toBe(0);
});

test('attempt yang sudah submitted tidak dilanjutkan dan tidak menyebabkan error', function () {
    [$student, $attempt] = auPausedAttempt();

    $attempt->forceFill([
        'status' => 'submitted',
        'submitted_at' => now(),
        'paused_at' => null,
        'paused_seconds' => 120,
    ])->save();

    $incident = auIncident($attempt);
    $student->blockLogin('Uji blokir');

    $this->artisan('cheating:auto-unblock')->assertSuccessful();

    $attempt->refresh();

    expect($incident->fresh()->status)->toBe(CheatingIncident::STATUS_RESOLVED)
        ->and($attempt->status)->toBe('submitted')
        ->and($attempt->resume_count)->toBe(0)
        ->and((int) $attempt->paused_seconds)->toBe(120);
});

test('paused_seconds bertambah sesuai durasi jeda saat auto-resume', function () {
    [$student, $attempt] = auPausedAttempt();

    $incident = auIncident($attempt, ['paused_at' => now()]);
    $attempt->forceFill(['blocked_incident_id' => $incident->id, 'paused_at' => now()])->save();

    $this->travel(600)->seconds();

    $this->artisan('cheating:auto-unblock')->assertSuccessful();

    $attempt->refresh();

    expect((int) $attempt->paused_seconds)->toBe(600)
        ->and($attempt->status)->toBe('in_progress')
        ->and($attempt->resume_count)->toBe(1);
});

test('attempt in_progress tidak dipanggil resumeFromPause dan counter tidak berubah', function () {
    [$student, $attempt] = auPausedAttempt();

    $attempt->forceFill([
        'status' => 'in_progress',
        'paused_at' => null,
        'paused_seconds' => 300,
        'resume_count' => 2,
    ])->save();

    $incident = auIncident($attempt);
    $student->blockLogin('Uji blokir');

    $this->artisan('cheating:auto-unblock')->assertSuccessful();

    $attempt->refresh();

    expect($incident->fresh()->status)->toBe(CheatingIncident::STATUS_RESOLVED)
        ->and($attempt->status)->toBe('in_progress')
        ->and((int) $attempt->paused_seconds)->toBe(300)
        ->and($attempt->resume_count)->toBe(2)
        ->and($student->fresh()->is_login_blocked)->toBeFalse();
});
