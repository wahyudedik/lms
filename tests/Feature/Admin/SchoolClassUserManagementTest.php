<?php

use App\Models\SchoolClass;
use App\Models\User;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

function makeAdmin(): User
{
    return User::factory()->create([
        'role' => 'admin',
        'email_verified_at' => now(),
        'is_active' => true,
    ]);
}

function makeClass(array $attributes = []): SchoolClass
{
    return SchoolClass::create(array_merge([
        'name' => 'Kelas 10A',
        'education_level' => 'sma',
        'capacity' => 30,
        'is_general' => false,
    ], $attributes));
}

test('admin dapat membuka halaman detail kelas dan melihat nama siswa', function () {
    $admin = makeAdmin();
    $class = makeClass();
    $student = User::factory()->create([
        'role' => 'siswa',
        'school_class_id' => $class->id,
        'is_active' => true,
    ]);

    $response = $this->actingAs($admin)->get(route('admin.classes.show', $class));

    $response->assertOk();
    $response->assertSee($class->name);
    $response->assertSee($student->name);
});

test('admin dapat menghapus siswa dari kelas', function () {
    $admin = makeAdmin();
    $class = makeClass();
    $student = User::factory()->create([
        'role' => 'siswa',
        'school_class_id' => $class->id,
        'is_active' => true,
    ]);

    $response = $this->actingAs($admin)
        ->from(route('admin.classes.show', $class))
        ->delete(route('admin.classes.users.destroy', [$class, $student]));

    $response->assertRedirect(route('admin.classes.show', $class));
    $response->assertSessionHas('success');

    expect($student->fresh()->school_class_id)->toBeNull();
});

test('guard IDOR: user dari kelas lain tidak dapat dihapus dari kelas ini', function () {
    $admin = makeAdmin();
    $class = makeClass();
    $otherClass = makeClass(['name' => 'Kelas 11B']);
    $student = User::factory()->create([
        'role' => 'siswa',
        'school_class_id' => $otherClass->id,
        'is_active' => true,
    ]);

    $response = $this->actingAs($admin)
        ->delete(route('admin.classes.users.destroy', [$class, $student]));

    $response->assertNotFound();
    expect($student->fresh()->school_class_id)->toBe($otherClass->id);
});

test('guard kelas umum: user tidak dapat dihapus dari kelas umum', function () {
    $admin = makeAdmin();
    $general = makeClass([
        'name' => 'Kelas Umum',
        'education_level' => null,
        'capacity' => 999999,
        'is_general' => true,
    ]);
    $student = User::factory()->create([
        'role' => 'siswa',
        'school_class_id' => $general->id,
        'is_active' => true,
    ]);

    $response = $this->actingAs($admin)
        ->from(route('admin.classes.show', $general))
        ->delete(route('admin.classes.users.destroy', [$general, $student]));

    // Ditolak oleh policy (403) atau oleh guard controller (redirect + error).
    expect(in_array($response->status(), [403, 302], true))->toBeTrue();

    if ($response->status() === 302) {
        $response->assertSessionHas('error');
    }

    expect($student->fresh()->school_class_id)->toBe($general->id);
});

test('guard role: user non-siswa tidak dapat dihapus dari kelas', function () {
    $admin = makeAdmin();
    $class = makeClass();
    $teacher = User::factory()->create([
        'role' => 'guru',
        'school_class_id' => $class->id,
        'is_active' => true,
    ]);

    $response = $this->actingAs($admin)
        ->delete(route('admin.classes.users.destroy', [$class, $teacher]));

    $response->assertForbidden();
    expect($teacher->fresh()->school_class_id)->toBe($class->id);
});

test('non-admin tidak dapat mengakses halaman detail kelas', function () {
    $teacher = User::factory()->create([
        'role' => 'guru',
        'email_verified_at' => now(),
        'is_active' => true,
    ]);
    $class = makeClass();

    $response = $this->actingAs($teacher)->get(route('admin.classes.show', $class));

    $response->assertForbidden();
});
