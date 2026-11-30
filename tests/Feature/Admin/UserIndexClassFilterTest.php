<?php

namespace Tests\Feature\Admin;

use App\Models\SchoolClass;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Membuat user admin untuk mengakses halaman manajemen pengguna.
 */
function makeFilterAdmin(): User
{
    return User::factory()->create([
        'role' => 'admin',
        'email_verified_at' => now(),
        'is_active' => true,
        'school_class_id' => null,
    ]);
}

/**
 * Membuat kelas dengan nama unik agar aman untuk assertion HTML.
 */
function makeFilterClass(string $name, ?string $educationLevel = 'sma'): SchoolClass
{
    return SchoolClass::create([
        'name' => $name,
        'education_level' => $educationLevel,
        'capacity' => 30,
        'is_general' => false,
    ]);
}

test('filter class_id numerik hanya menampilkan user pada kelas tersebut', function () {
    $admin = makeFilterAdmin();

    $classA = makeFilterClass('Filter Kelas Alpha');
    $classB = makeFilterClass('Filter Kelas Beta');

    $studentA = User::factory()->create([
        'name' => 'Siswa Alpha Filter',
        'role' => 'siswa',
        'school_class_id' => $classA->id,
        'is_active' => true,
    ]);

    $studentB = User::factory()->create([
        'name' => 'Siswa Beta Filter',
        'role' => 'siswa',
        'school_class_id' => $classB->id,
        'is_active' => true,
    ]);

    $response = $this->actingAs($admin)
        ->get(route('admin.users.index', ['class_id' => $classA->id]));

    $response->assertOk();
    $response->assertSee($studentA->name);
    $response->assertDontSee($studentB->name);
});

test('filter class_id none hanya menampilkan user tanpa kelas', function () {
    $admin = makeFilterAdmin();

    $class = makeFilterClass('Filter Kelas Gamma');

    $withoutClass = User::factory()->create([
        'name' => 'Siswa Tanpa Kelas Filter',
        'role' => 'siswa',
        'school_class_id' => null,
        'is_active' => true,
    ]);

    $withClass = User::factory()->create([
        'name' => 'Siswa Dengan Kelas Filter',
        'role' => 'siswa',
        'school_class_id' => $class->id,
        'is_active' => true,
    ]);

    $response = $this->actingAs($admin)
        ->get(route('admin.users.index', ['class_id' => 'none']));

    $response->assertOk();
    $response->assertSee($withoutClass->name);
    $response->assertDontSee($withClass->name);
});

test('kolom kelas menampilkan nama kelas milik user', function () {
    $admin = makeFilterAdmin();

    $class = makeFilterClass('Filter Kelas Delta');

    $student = User::factory()->create([
        'name' => 'Siswa Kolom Kelas Filter',
        'role' => 'siswa',
        'school_class_id' => $class->id,
        'is_active' => true,
    ]);

    $response = $this->actingAs($admin)
        ->get(route('admin.users.index'));

    $response->assertOk();
    // Nama user muncul lebih dulu (sel User), lalu nama kelas (sel Kelas) pada baris tabel.
    $response->assertSeeInOrder([$student->name, $class->name]);
});

test('user tanpa kelas menampilkan label tanpa kelas pada kolom kelas', function () {
    $admin = makeFilterAdmin();

    $student = User::factory()->create([
        'name' => 'Siswa Muted Tanpa Kelas',
        'role' => 'siswa',
        'school_class_id' => null,
        'is_active' => true,
    ]);

    $response = $this->actingAs($admin)
        ->get(route('admin.users.index'));

    $response->assertOk();
    $response->assertSeeInOrder([$student->name, __('Tanpa Kelas')]);
});
