<?php

namespace Tests\Feature\Admin;

use App\Models\SchoolClass;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
|--------------------------------------------------------------------------
| Helper khusus file ini
|--------------------------------------------------------------------------
*/

function c4MajorAdmin(): User
{
    return User::factory()->create([
        'role' => 'admin',
        'email_verified_at' => now(),
        'is_active' => true,
    ]);
}

test('kasus 1: admin dapat membuat kelas dengan jurusan', function () {
    $admin = c4MajorAdmin();

    $response = $this->actingAs($admin)->post(route('admin.classes.store'), [
        'name' => 'X TKJ 1',
        'major' => 'IPA',
        'education_level' => 'sma',
        'capacity' => 32,
    ]);

    $response->assertRedirect(route('admin.classes.index'));

    $class = SchoolClass::where('name', 'X TKJ 1')->firstOrFail();

    expect($class->major)->toBe('IPA');
});

test('kasus 2: admin dapat mengubah jurusan kelas', function () {
    $admin = c4MajorAdmin();
    $class = SchoolClass::create([
        'name' => 'XI IPA 1',
        'major' => 'IPA',
        'education_level' => 'sma',
        'capacity' => 30,
        'is_general' => false,
    ]);

    $response = $this->actingAs($admin)->put(route('admin.classes.update', $class), [
        'name' => 'XI IPA 1',
        'major' => 'IPS',
        'education_level' => 'sma',
        'capacity' => 30,
    ]);

    $response->assertRedirect(route('admin.classes.index'));

    expect($class->fresh()->major)->toBe('IPS');
});

test('kasus 3: jurusan bersifat opsional — create tanpa jurusan tetap berhasil', function () {
    $admin = c4MajorAdmin();

    $response = $this->actingAs($admin)->post(route('admin.classes.store'), [
        'name' => 'XII Bahasa 1',
        'education_level' => 'sma',
        'capacity' => 28,
    ]);

    $response->assertRedirect(route('admin.classes.index'));

    $class = SchoolClass::where('name', 'XII Bahasa 1')->firstOrFail();

    expect($class->major)->toBeNull();
});

test('kasus 4: validasi jurusan maksimal 100 karakter', function () {
    $admin = c4MajorAdmin();

    $response = $this->actingAs($admin)
        ->from(route('admin.classes.create'))
        ->post(route('admin.classes.store'), [
            'name' => 'X Kelebihan Karakter',
            'major' => str_repeat('A', 101),
            'education_level' => 'sma',
            'capacity' => 30,
        ]);

    $response->assertRedirect(route('admin.classes.create'));
    $response->assertSessionHasErrors('major');

    expect(SchoolClass::where('name', 'X Kelebihan Karakter')->exists())->toBeFalse();
});

test('kasus 5: halaman index kelas menampilkan kolom jurusan beserta nilainya', function () {
    $admin = c4MajorAdmin();

    SchoolClass::create([
        'name' => 'X RPL 1',
        'major' => 'RPL',
        'education_level' => 'smk',
        'capacity' => 36,
        'is_general' => false,
    ]);

    $response = $this->actingAs($admin)->get(route('admin.classes.index'));

    $response->assertOk();
    $response->assertSee('Jurusan');
    $response->assertSee('RPL');
});

test('kasus 6: mengosongkan jurusan lewat edit menyimpan NULL bukan string kosong', function () {
    $admin = c4MajorAdmin();
    $class = SchoolClass::create([
        'name' => 'XII IPS 2',
        'major' => 'IPS',
        'education_level' => 'sma',
        'capacity' => 30,
        'is_general' => false,
    ]);

    $response = $this->actingAs($admin)->put(route('admin.classes.update', $class), [
        'name' => 'XII IPS 2',
        'major' => '',
        'education_level' => 'sma',
        'capacity' => 30,
    ]);

    $response->assertRedirect(route('admin.classes.index'));

    expect($class->fresh()->major)->toBeNull();
});
