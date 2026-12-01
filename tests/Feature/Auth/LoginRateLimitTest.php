<?php

use App\Models\User;
use App\Support\LoginThrottle;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Regression tests for the login rate limiter ("Aktivitas Terlalu Cepat" 429).
 *
 * The login route uses the named limiter `throttle:login`:
 *   - 5 attempts / minute per email + IP
 *   - 30 FAILED attempts / minute per IP
 * Every limit answers with a redirect + friendly message, never a hard 429.
 */

$clearLoginBuckets = function (array $emails = [], string $ip = '127.0.0.1'): void {
    foreach ($emails as $email) {
        LoginThrottle::clearEmailBucket($email, $ip);
    }

    RateLimiter::clear($ip);
    RateLimiter::clear(md5(LoginThrottle::LIMITER . $ip));
    RateLimiter::clear(LoginThrottle::LIMITER . ':' . $ip);
};

beforeEach(function () use ($clearLoginBuckets) {
    $clearLoginBuckets([]);
});

test('five failed attempts for the same email redirect with a validation error, not a 429', function () use ($clearLoginBuckets) {
    $user = User::factory()->create();
    $clearLoginBuckets([$user->email]);

    for ($attempt = 1; $attempt <= 5; $attempt++) {
        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $response->assertStatus(302);
        $response->assertSessionHasErrors('email');

        expect($response->getSession()->get('errors')->first('email'))
            ->not->toContain('Terlalu banyak');
    }

    $this->assertGuest();
});

test('the sixth attempt within the same minute still redirects with a friendly message instead of a 429', function () use ($clearLoginBuckets) {
    $user = User::factory()->create();
    $clearLoginBuckets([$user->email]);

    for ($attempt = 1; $attempt <= 5; $attempt++) {
        $this->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ])->assertStatus(302);
    }

    $response = $this->post('/login', [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    $response->assertStatus(302);
    $response->assertRedirect(route('login', absolute: false));
    $response->assertSessionHasErrors('email');

    expect($response->getSession()->get('errors')->first('email'))
        ->toContain('Terlalu banyak');

    // The friendly page must render (incl. the Alpine.js countdown markup)
    // instead of an error page.
    $page = $this->get('/login');
    $page->assertStatus(200);
    $page->assertSee('Terlalu banyak');
    $page->assertSee('Coba lagi dalam', false);

    $this->assertGuest();
});

test('a successful login resets the email counter so later failures start over', function () use ($clearLoginBuckets) {
    $user = User::factory()->create();
    $clearLoginBuckets([$user->email]);

    // Three failures, still below the 5/minute limit.
    for ($attempt = 1; $attempt <= 3; $attempt++) {
        $this->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('email');
    }

    $this->assertGuest();

    // Successful login must authenticate and clear the email+IP bucket.
    $this->post('/login', [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticated();

    // Log out and fail again: without the reset, attempt #4..#6 of the original
    // minute would have tripped the limiter. With the reset it is a normal
    // validation error again.
    $this->post('/logout');

    $this->flushSession();

    $response = $this->post('/login', [
        'email' => $user->email,
        'password' => 'wrong-password',
    ]);

    $response->assertStatus(302);
    $response->assertSessionHasErrors('email');

    expect($response->getSession()->get('errors')->first('email'))
        ->not->toContain('Terlalu banyak');
});

test('121 failed attempts from the same IP with different emails never returns a 500', function () use ($clearLoginBuckets) {
    $clearLoginBuckets([]);

    $lastResponse = null;

    // Limit per IP dinaikkan ke 120/menit (ruang lab 87 PC di belakang 1 IP NAT),
    // sehingga throttle baru terjadi pada percobaan ke-121.
    for ($attempt = 1; $attempt <= 121; $attempt++) {
        $lastResponse = $this->post('/login', [
            'email' => "student{$attempt}@example.com",
            'password' => 'wrong-password',
        ]);

        // Never a 500 / server error.
        expect($lastResponse->getStatusCode())->toBeLessThan(500);
    }

    $lastResponse->assertStatus(302);
    $lastResponse->assertRedirect(route('login', absolute: false));
    $lastResponse->assertSessionHasErrors('email');

    $this->assertGuest();
});

test('the blocked account flash message is rendered on the login page', function () {
    $response = $this->withSession(['error' => 'Akun diblokir'])->get('/login');

    $response->assertStatus(200);
    $response->assertSee('Akun diblokir');
});
