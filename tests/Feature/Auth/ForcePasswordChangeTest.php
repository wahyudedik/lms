<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;

/*
|--------------------------------------------------------------------------
| Wajib ganti password setelah login pertama
|--------------------------------------------------------------------------
*/

test('user dengan must_change_password dialihkan ke halaman wajib ganti password', function () {
    $user = User::factory()->create([
        'must_change_password' => true,
    ]);

    $response = $this->actingAs($user)->get('/dashboard');

    $response->assertRedirect(route('password.force'));
});

test('halaman wajib ganti password dapat diakses user yang ditandai', function () {
    $user = User::factory()->create([
        'must_change_password' => true,
    ]);

    $response = $this->actingAs($user)->get(route('password.force'));

    $response->assertOk();
    $response->assertSee('Wajib Ganti Password');
});

test('mengganti password lewat halaman wajib ganti melepas penanda dan redirect ke dashboard', function () {
    $user = User::factory()->create([
        'password' => Hash::make('password'),
        'must_change_password' => true,
    ]);

    $response = $this->actingAs($user)->put(route('password.force.update'), [
        'current_password' => 'password',
        'password' => 'new-password-baru-123',
        'password_confirmation' => 'new-password-baru-123',
    ]);

    $response->assertSessionHasNoErrors();
    $response->assertRedirect(route('dashboard'));

    $user->refresh();
    expect($user->must_change_password)->toBeFalse();
    expect($user->password_changed_at)->not->toBeNull();
    expect(Hash::check('new-password-baru-123', $user->password))->toBeTrue();
});

test('user tanpa penanda wajib ganti password dapat mengakses dashboard normal', function () {
    $user = User::factory()->create([
        'must_change_password' => false,
    ]);

    $response = $this->actingAs($user)->get('/dashboard');

    $response->assertRedirect();
    expect($response->headers->get('Location'))->not->toContain(route('password.force'));
});

test('logout tetap bisa dilakukan saat wajib ganti password', function () {
    $user = User::factory()->create([
        'must_change_password' => true,
    ]);

    $response = $this->actingAs($user)->post(route('logout'));

    $response->assertRedirect();
    expect($response->headers->get('Location'))->not->toContain(route('password.force'));
    $this->assertGuest();
});
