<?php

use App\Jobs\LogUserActivity;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\Material;
use App\Models\Question;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Kapasitas ujian massal (87 PC / 1 sesi).
 *
 * Test ini mengunci perilaku rate limit yang sudah dinaikkan agar penyesuaian
 * kapasitas tidak "hilang" di kemudian hari:
 *   - guest verify-token          : 60 request / menit per IP (1 lab = 1 IP NAT)
 *   - login gagal per IP          : 120 / menit (hanya login GAGAL yang dihitung)
 *   - anti-cheat per endpoint     : 120 / menit, bucket TERPISAH tiap endpoint
 *                                   (named limiter `exam-anticheat`)
 *   - TrackUserActivity           : tidak men-dispatch job untuk route ujian
 */

$guestSignature = fn (string $ip = '127.0.0.1'): string => sha1('|'.$ip);
$userSignature = fn (int $id): string => sha1((string) $id);

beforeEach(function () use ($guestSignature) {
    // Bucket middleware throttle untuk request guest (verify-token).
    RateLimiter::clear($guestSignature());

    // Bucket manual di GuestExamController.
    RateLimiter::clear('guest-token-127.0.0.1');
    RateLimiter::clear('guest-review-127.0.0.1');

    // Named limiter "login": ThrottleRequests menyimpan key sebagai
    // md5($limiterName.$limitKey) (lihat ThrottleRequests::handleRequestUsingNamedLimiter).
    RateLimiter::clear(md5('login127.0.0.1'));
    RateLimiter::clear('login:127.0.0.1');
});

test('guest verify-token mengizinkan 60 request per IP lalu 429 pada request ke-61', function () use ($guestSignature) {
    RateLimiter::clear($guestSignature());
    RateLimiter::clear('guest-token-127.0.0.1');

    // Token 8 karakter (lolos validasi `size:8`) tetapi tidak terdaftar.
    for ($request = 1; $request <= 60; $request++) {
        $response = $this->post('/exam/verify-token', ['token' => 'INVALID1']);

        expect($response->getStatusCode())->not->toBe(429);
    }

    $this->post('/exam/verify-token', ['token' => 'INVALID1'])->assertStatus(429);
});

test('login gagal per IP: 120 kali masih validasi, request ke-121 kena pesan throttle', function () {
    RateLimiter::clear(md5('login127.0.0.1'));

    for ($attempt = 1; $attempt <= 120; $attempt++) {
        $response = $this->post('/login', [
            'email' => "capacity{$attempt}@example.com",
            'password' => 'wrong-password',
        ]);

        $response->assertStatus(302);
        $response->assertSessionHasErrors('email');

        expect($response->getSession()->get('errors')->first('email'))
            ->not->toContain('Terlalu banyak');
    }

    expect(RateLimiter::attempts(md5('login127.0.0.1')))->toBe(120);

    $response = $this->post('/login', [
        'email' => 'capacity-121@example.com',
        'password' => 'wrong-password',
    ]);

    // Bukan halaman 429 mentah: redirect + pesan yang ramah.
    $response->assertStatus(302);
    $response->assertRedirect(route('login', absolute: false));
    $response->assertSessionHasErrors('email');

    expect($response->getSession()->get('errors')->first('email'))
        ->toContain('Terlalu banyak');

    $this->assertGuest();
});

test('login sukses tidak memakan kuota login gagal per IP', function () {
    RateLimiter::clear(md5('login127.0.0.1'));

    $user = User::factory()->create(['role' => 'siswa', 'is_active' => true]);

    $this->post('/login', [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect();

    $this->assertAuthenticatedAs($user);

    // Limit per-IP hanya menghitung login GAGAL (`->after()`), jadi kuota penuh.
    expect(RateLimiter::attempts(md5('login127.0.0.1')))->toBe(0);

    $this->post('/logout');
    $this->flushSession();

    // Email dibedakan tiap percobaan agar yang teruji hanya limit per-IP;
    // limit per email+IP (5/menit) sengaja tidak diubah dan tetap berlaku.
    for ($attempt = 1; $attempt <= 10; $attempt++) {
        $response = $this->post('/login', [
            'email' => "after-success-{$attempt}@example.com",
            'password' => 'wrong-password',
        ]);

        $response->assertSessionHasErrors('email');

        expect($response->getSession()->get('errors')->first('email'))
            ->not->toContain('Terlalu banyak');
    }

    expect(RateLimiter::attempts(md5('login127.0.0.1')))->toBe(10);
});

test('anti-cheat: 120 request per endpoint per user OK, ke-121 429 JSON, dan bucket terpisah per endpoint', function () use ($userSignature) {
    $guru = User::factory()->create(['role' => 'guru']);
    $siswa = User::factory()->create(['role' => 'siswa', 'is_active' => true]);

    $course = Course::factory()->create(['instructor_id' => $guru->id]);
    $exam = Exam::factory()->create([
        'course_id' => $course->id,
        'created_by' => $guru->id,
        'duration_minutes' => 60,
        'is_published' => true,
        'published_at' => now(),
    ]);
    $question = Question::factory()->create(['exam_id' => $exam->id]);

    Enrollment::factory()->create([
        'user_id' => $siswa->id,
        'course_id' => $course->id,
        'status' => 'active',
    ]);

    $material = Material::factory()->create([
        'course_id' => $course->id,
        'created_by' => $guru->id,
    ]);

    $attempt = ExamAttempt::create([
        'exam_id' => $exam->id,
        'user_id' => $siswa->id,
    ]);
    $attempt->start();

    // Named limiter `exam-anticheat` memakai key
    // per-user + per-route-name, lalu di-hash md5 oleh ThrottleRequests
    // (ThrottleRequests::$shouldHashKeys default true).
    $keyBlockKey = md5('exam-anticheat'.$siswa->id.'|siswa.exams.track-key-block');
    $windowBlurKey = md5('exam-anticheat'.$siswa->id.'|siswa.exams.track-window-blur');
    $materialKey = $userSignature($siswa->id);

    RateLimiter::clear($keyBlockKey);
    RateLimiter::clear($windowBlurKey);
    RateLimiter::clear($materialKey);

    $this->actingAs($siswa);

    for ($request = 1; $request <= 120; $request++) {
        $this->postJson("/siswa/attempts/{$attempt->id}/track-key-block")
            ->assertStatus(200);
    }

    // Request ke-121 ditolak dengan JSON 429 (bukan halaman HTML), sehingga
    // frontend bisa membedakannya dari pelanggaran sungguhan.
    $this->postJson("/siswa/attempts/{$attempt->id}/track-key-block")
        ->assertStatus(429)
        ->assertJson([
            'success' => false,
            'throttled' => true,
        ]);

    expect(RateLimiter::attempts($keyBlockKey))->toBe(120);

    // Endpoint anti-cheat lain punya bucket SENDIRI: 120 request tab-key-block
    // tidak boleh menghabiskan kuota track-window-blur.
    $this->postJson("/siswa/attempts/{$attempt->id}/track-window-blur")
        ->assertStatus(200);

    expect(RateLimiter::attempts($windowBlurKey))->toBe(1);

    // Bucket komentar materi memakai key tanpa prefix -> tidak terpengaruh
    // bucket anti-cheat yang sudah penuh.
    $this->post("/siswa/materials/{$material->id}/comment", ['comment' => 'Halo'])
        ->assertStatus(302);

    expect(RateLimiter::attempts($materialKey))->toBe(1)
        ->and(RateLimiter::attempts($keyBlockKey))->toBe(120);
});

test('TrackUserActivity tidak men-dispatch job untuk route ujian, tapi tetap untuk route biasa', function () {
    Queue::fake();

    $guru = User::factory()->create(['role' => 'guru']);
    $siswa = User::factory()->create(['role' => 'siswa', 'is_active' => true]);

    $course = Course::factory()->create(['instructor_id' => $guru->id]);
    $exam = Exam::factory()->create([
        'course_id' => $course->id,
        'created_by' => $guru->id,
        'duration_minutes' => 60,
        'is_published' => true,
        'published_at' => now(),
    ]);
    $question = Question::factory()->create(['exam_id' => $exam->id]);

    Enrollment::factory()->create([
        'user_id' => $siswa->id,
        'course_id' => $course->id,
        'status' => 'active',
    ]);

    $attempt = ExamAttempt::create([
        'exam_id' => $exam->id,
        'user_id' => $siswa->id,
    ]);
    $attempt->start();

    $this->actingAs($siswa);

    $this->postJson("/siswa/attempts/{$attempt->id}/save-answer", [
        'question_id' => $question->id,
        'answer' => 'A',
    ])->assertStatus(200);

    Queue::assertNothingPushed();

    // Route non-ujian tetap tercatat aktivitasnya.
    $this->get('/siswa/dashboard')->assertStatus(200);

    Queue::assertPushed(LogUserActivity::class, 1);
});
