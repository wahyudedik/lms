<?php

/**
 * Opsi C — Konsistensi ambang pelanggaran.
 *
 * Membuktikan bahwa `App\Support\AntiCheatPolicy::thresholds()` (dipakai UI)
 * dan `ExamAttempt::effectiveThreshold()` (dipakai penegakan aturan) benar-benar
 * satu sumber kebenaran: nilai, floor, dan fallback setting harus identik.
 */

use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\Setting;
use App\Models\User;
use App\Support\AntiCheatPolicy;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
});

/**
 * Exam dengan seluruh deteksi anti-cheat aktif dan nilai default.
 */
function tcAntiCheatExam(array $attributes = []): Exam
{
    return Exam::factory()->create(array_merge([
        'detect_tab_switch' => true,
        'max_tab_switches' => 3,
        'detect_window_blur' => true,
        'max_window_blurs' => 3,
        'detect_multiple_screens' => true,
        'max_multiple_screens' => 2,
        'detect_inactivity' => true,
        'max_inactivity_minutes' => 3,
        'require_fullscreen' => true,
        'block_keys_and_copy' => true,
    ], $attributes));
}

function tcStudentAttempt(Exam $exam, array $attributes = []): ExamAttempt
{
    $student = User::factory()->create(['role' => 'siswa']);

    return ExamAttempt::create(array_merge([
        'exam_id' => $exam->id,
        'user_id' => $student->id,
        'status' => 'in_progress',
        'started_at' => now(),
    ], $attributes));
}

function tcGuestAttempt(Exam $exam, array $attributes = []): ExamAttempt
{
    return ExamAttempt::create(array_merge([
        'exam_id' => $exam->id,
        'user_id' => null,
        'is_guest' => true,
        'guest_name' => 'Guest Threshold',
        'guest_email' => 'guest-threshold@example.test',
        'guest_token' => 'guest-threshold-token',
        'status' => 'in_progress',
        'started_at' => now(),
    ], $attributes));
}

dataset('tc anti cheat violation types', [
    'tab_switch',
    'window_blur',
    'multiple_screen',
    'inactivity',
    'fullscreen_exit',
    'key_block',
]);

test('policy thresholds identik dengan effectiveThreshold untuk setiap tipe', function (string $type) {
    $exam = tcAntiCheatExam(['max_tab_switches' => 4, 'max_window_blurs' => 5]);
    $attempt = tcStudentAttempt($exam);

    $policy = AntiCheatPolicy::thresholds($exam);

    expect($policy)->toHaveKey($type)
        ->and($policy[$type])->toBe($attempt->effectiveThreshold($type));
})->with('tc anti cheat violation types');

test('max_tab_switches=1 tetap efektif 3 karena floor sistem', function () {
    $exam = tcAntiCheatExam(['max_tab_switches' => 1]);
    $attempt = tcStudentAttempt($exam);

    expect($attempt->effectiveThreshold('tab_switch'))->toBe(3)
        ->and(AntiCheatPolicy::thresholds($exam)['tab_switch'])->toBe(3);
});

test('max_tab_switches=7 dipakai apa adanya di atas floor', function () {
    $exam = tcAntiCheatExam(['max_tab_switches' => 7]);
    $attempt = tcStudentAttempt($exam);

    expect($attempt->effectiveThreshold('tab_switch'))->toBe(7)
        ->and(AntiCheatPolicy::thresholds($exam)['tab_switch'])->toBe(7);
});

test('max_multiple_screens null pada exam memakai setting global 2', function () {
    Setting::set('max_multiple_screens', 2, 'number', 'anti_cheat');

    $attemptTanpaExam = new ExamAttempt();

    expect($attemptTanpaExam->effectiveThreshold('multiple_screen'))->toBe(2)
        ->and(AntiCheatPolicy::thresholds(null)['multiple_screen'])->toBe(2);
});

test('setting max_inactivity_triggers=5 menaikkan ambang inaktivitas menjadi 5', function () {
    Setting::set('max_inactivity_triggers', 5, 'number', 'anti_cheat');

    $exam = tcAntiCheatExam();
    $attempt = tcStudentAttempt($exam);

    expect($attempt->effectiveThreshold('inactivity'))->toBe(5)
        ->and(AntiCheatPolicy::thresholds($exam)['inactivity'])->toBe(5);
});

test('siswa dan guest sama-sama terpicu pada tab switch ke-3', function () {
    $exam = tcAntiCheatExam(['max_tab_switches' => 3]);

    $studentAttempt = tcStudentAttempt($exam);
    $guestAttempt = tcGuestAttempt($exam);

    foreach ([$studentAttempt, $guestAttempt] as $attempt) {
        $attempt->recordViolation('tab_switch');
        $this->travel(3)->seconds();
        $attempt->recordViolation('tab_switch');
        $this->travel(3)->seconds();
        $attempt->recordViolation('tab_switch');
        $this->travel(3)->seconds();
    }

    expect($studentAttempt->fresh()->status)->toBe('paused')
        ->and($studentAttempt->fresh()->isPaused())->toBeTrue()
        ->and($guestAttempt->fresh()->status)->not->toBe('in_progress');
});

test('siswa dan guest sama-sama tidak terpicu pada tab switch ke-2', function () {
    $exam = tcAntiCheatExam(['max_tab_switches' => 3]);

    $studentAttempt = tcStudentAttempt($exam);
    $guestAttempt = tcGuestAttempt($exam);

    foreach ([$studentAttempt, $guestAttempt] as $attempt) {
        $attempt->recordViolation('tab_switch');
        $this->travel(3)->seconds();
        $attempt->recordViolation('tab_switch');
        $this->travel(3)->seconds();
    }

    expect($studentAttempt->fresh()->status)->toBe('in_progress')
        ->and($studentAttempt->fresh()->tab_switches)->toBe(2)
        ->and($guestAttempt->fresh()->status)->toBe('in_progress')
        ->and($guestAttempt->fresh()->tab_switches)->toBe(2);
});

test('tipe pelanggaran tak dikenal tidak pernah memicu aksi', function () {
    $exam = tcAntiCheatExam();
    $attempt = tcStudentAttempt($exam);

    expect($attempt->effectiveThreshold('unknown_type'))->toBe(PHP_INT_MAX);

    $result = $attempt->recordViolation('unknown_type');

    expect($result['action'])->toBe('ignored')
        ->and($result['count'])->toBe(0)
        ->and($attempt->fresh()->status)->toBe('in_progress');
});
