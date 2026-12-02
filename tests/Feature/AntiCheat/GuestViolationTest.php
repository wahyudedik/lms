<?php

use App\Models\Answer;
use App\Models\CheatingIncident;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\Question;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

/**
 * Bab 9.6 — tests/Feature/AntiCheat/GuestViolationTest.php
 *
 * Endpoint pelanggaran guest (`guest.exams.log-violation`) memakai dispatcher
 * `recordViolation()` yang sama dengan siswa → ambang identik. Guest tanpa akun
 * tidak dapat diblokir: default auto-submit, atau `paused` pada mode pengawas.
 */

beforeEach(function () {
    Notification::fake();
    $this->travelTo(Carbon::parse('2026-01-05 08:00:00'));
});

function gvExam(array $attributes = []): Exam
{
    return Exam::factory()->create(array_merge([
        'duration_minutes' => 60,
        'detect_tab_switch' => true,
        'max_tab_switches' => 3,
        'allow_token_access' => true,
        'access_token' => 'GUEST01',
        'shuffle_questions' => false,
    ], $attributes));
}

function gvAttempt(Exam $exam, array $attributes = []): ExamAttempt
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
 * Request pelanggaran sebagai guest dengan sesi token yang sah.
 */
function gvViolate(ExamAttempt $attempt, string $type)
{
    return test()->withSession([
        'guest_attempt_token' => $attempt->guest_token,
        'guest_attempt_id' => $attempt->id,
    ])->postJson(route('guest.exams.log-violation', $attempt), ['type' => $type]);
}

it('menerima pelanggaran guest dengan token sesi sah', function () {
    $exam = gvExam();
    $attempt = gvAttempt($exam);

    $response = gvViolate($attempt, 'tab_switch');

    $response->assertOk()
        ->assertJson([
            'success' => true,
            'type' => 'tab_switch',
            'count' => 1,
            'threshold' => 3,
            'remaining' => 2,
            'action' => 'warning',
            'paused' => false,
            'auto_submitted' => false,
        ]);

    expect((int) $attempt->fresh()->tab_switches)->toBe(1);
});

it('menolak pelanggaran guest dengan token sesi salah', function () {
    $exam = gvExam();
    $attempt = gvAttempt($exam);

    $this->withSession([
        'guest_attempt_token' => 'token-palsu',
        'guest_attempt_id' => $attempt->id,
    ])->postJson(route('guest.exams.log-violation', $attempt), ['type' => 'tab_switch'])
        ->assertStatus(403)
        ->assertJson(['success' => false]);

    expect((int) $attempt->fresh()->tab_switches)->toBe(0);
});

it('menolak pelanggaran untuk attempt yang bukan guest', function () {
    $exam = gvExam();
    $user = App\Models\User::factory()->create(['role' => 'siswa']);
    $attempt = gvAttempt($exam, [
        'user_id' => $user->id,
        'is_guest' => false,
        'guest_name' => null,
    ]);

    $this->withSession([
        'guest_attempt_token' => $attempt->guest_token,
        'guest_attempt_id' => $attempt->id,
    ])->postJson(route('guest.exams.log-violation', $attempt), ['type' => 'tab_switch'])
        ->assertStatus(400)
        ->assertJson(['success' => false]);

    expect((int) $attempt->fresh()->tab_switches)->toBe(0);
});

it('menerima keenam jenis pelanggaran guest', function (string $type, string $counter, array $examAttributes) {
    $exam = gvExam($examAttributes);
    $attempt = gvAttempt($exam);

    gvViolate($attempt, $type)
        ->assertOk()
        ->assertJson(['success' => true, 'type' => $type, 'count' => 1]);

    expect((int) $attempt->fresh()->{$counter})->toBe(1);
})->with([
    'tab_switch' => ['tab_switch', 'tab_switches', []],
    'window_blur' => ['window_blur', 'window_blurs', ['detect_window_blur' => true]],
    'multiple_screen' => ['multiple_screen', 'multiple_screen_detections', ['detect_multiple_screens' => true]],
    'inactivity' => ['inactivity', 'inactivity_triggers', ['detect_inactivity' => true]],
    'fullscreen_exit' => ['fullscreen_exit', 'fullscreen_exits', ['require_fullscreen' => true]],
    'key_block' => ['key_block', 'key_blocks', ['block_keys_and_copy' => true]],
]);

it('menolak jenis pelanggaran yang tidak dikenal', function () {
    $exam = gvExam();
    $attempt = gvAttempt($exam);

    $this->withSession([
        'guest_attempt_token' => $attempt->guest_token,
        'guest_attempt_id' => $attempt->id,
    ])->postJson(route('guest.exams.log-violation', $attempt), ['type' => 'bukan_pelanggaran'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('type');
});

it('memicu penghentian ujian guest tepat pada pelanggaran ketiga', function () {
    $exam = gvExam();
    // Essay manual → attempt tetap berstatus `submitted`, bukan `graded`.
    $essay = Question::factory()->create([
        'exam_id' => $exam->id,
        'type' => 'essay',
        'essay_grading_mode' => 'manual',
    ]);
    $attempt = gvAttempt($exam);
    Answer::create([
        'attempt_id' => $attempt->id,
        'question_id' => $essay->id,
        'answer' => null,
    ]);

    gvViolate($attempt, 'tab_switch')->assertJson(['count' => 1, 'action' => 'warning']);

    // Dedup pelanggaran fokus = 2 detik → majukan waktu agar tidak dianggap duplikat.
    $this->travel(3)->seconds();

    gvViolate($attempt, 'tab_switch')->assertJson(['count' => 2, 'action' => 'warning']);

    $this->travel(3)->seconds();

    gvViolate($attempt, 'tab_switch')
        ->assertOk()
        ->assertJson([
            'count' => 3,
            'threshold' => 3,
            'action' => 'submitted',
            'auto_submitted' => true,
        ]);

    $fresh = $attempt->fresh();
    expect($fresh->status)->toBe('submitted')
        ->and($fresh->auto_submitted_reason)->toBe('violation:tab_switch_threshold')
        ->and($fresh->paused_at)->toBeNull();
});

it('membuat insiden guest tanpa user_id berstatus reviewing', function () {
    $exam = gvExam();
    $essay = Question::factory()->create([
        'exam_id' => $exam->id,
        'type' => 'essay',
        'essay_grading_mode' => 'manual',
    ]);
    $attempt = gvAttempt($exam);
    Answer::create([
        'attempt_id' => $attempt->id,
        'question_id' => $essay->id,
        'answer' => null,
    ]);

    foreach ([0, 1, 2] as $_) {
        gvViolate($attempt, 'tab_switch');
        $this->travel(3)->seconds();
    }

    $incident = CheatingIncident::where('exam_attempt_id', $attempt->id)->firstOrFail();

    expect($incident->user_id)->toBeNull()
        ->and($incident->status)->toBe(CheatingIncident::STATUS_REVIEWING)
        ->and($incident->blocked_at)->toBeNull()
        ->and($incident->type)->toBe('tab_switch_threshold')
        ->and($incident->details['is_guest'] ?? null)->toBeTrue();
});

it('menjeda attempt guest ketika mode pengawas manual aktif', function () {
    Setting::set('anti_cheat_guest_pause_autosubmit', false, 'boolean', 'anti_cheat');

    $exam = gvExam();
    $attempt = gvAttempt($exam);

    foreach ([0, 1, 2] as $_) {
        gvViolate($attempt, 'tab_switch');
        $this->travel(3)->seconds();
    }

    $fresh = $attempt->fresh();

    expect($fresh->status)->toBe('paused')
        ->and($fresh->paused_at)->not->toBeNull()
        ->and($fresh->blocked_incident_id)->not->toBeNull();

    $incident = CheatingIncident::findOrFail($fresh->blocked_incident_id);
    expect($incident->status)->toBe(CheatingIncident::STATUS_REVIEWING)
        ->and($incident->paused_at)->not->toBeNull();
});

it('menyertakan status paused pada payload sisa waktu guest', function () {
    $exam = gvExam();
    $attempt = gvAttempt($exam, [
        'status' => 'paused',
        'paused_at' => now(),
    ]);

    $this->withSession([
        'guest_attempt_token' => $attempt->guest_token,
        'guest_attempt_id' => $attempt->id,
    ])->getJson(route('guest.exams.time-remaining', $attempt))
        ->assertOk()
        ->assertJson([
            'success' => true,
            'paused' => true,
            'isTimeUp' => false,
            'seconds_remaining' => 3600,
        ]);
});

it('menampilkan halaman ujian guest tanpa endpoint attempt siswa', function () {
    $exam = gvExam();
    Question::factory()->create(['exam_id' => $exam->id]);
    $attempt = gvAttempt($exam);

    $response = $this->withSession([
        'guest_attempt_token' => $attempt->guest_token,
        'guest_attempt_id' => $attempt->id,
    ])->get(route('guest.exams.take', $attempt));

    $response->assertOk();
    // Endpoint pelanggaran guest (bukan endpoint attempt siswa).
    $response->assertSee('/exam/attempt/${attemptId}/violation', false);
    $response->assertSee('/exam/attempt/${attemptId}/time-remaining', false);
    $response->assertDontSee('/siswa/attempts', false);
});

it('membatasi laju endpoint pelanggaran guest pada 120 permintaan per menit', function () {
    $exam = gvExam();
    $attempt = gvAttempt($exam);

    $session = [
        'guest_attempt_token' => $attempt->guest_token,
        'guest_attempt_id' => $attempt->id,
    ];

    for ($i = 0; $i < 120; $i++) {
        $response = $this->withSession($session)
            ->postJson(route('guest.exams.log-violation', $attempt), ['type' => 'key_block']);

        expect($response->status())->not->toBe(429);
    }

    $throttled = $this->withSession($session)
        ->postJson(route('guest.exams.log-violation', $attempt), ['type' => 'key_block']);

    $throttled->assertStatus(429)
        ->assertJson(['success' => false, 'throttled' => true]);
});
