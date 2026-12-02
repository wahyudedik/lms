<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

test('admin can bulk delete other users', function () {
    // Create admin user
    $admin = User::factory()->create([
        'role' => 'admin',
        'email_verified_at' => now(),
        'is_active' => true,
    ]);

    // Create three random users
    $users = User::factory()->count(3)->create([
        'is_active' => true,
    ]);
    $userIds = $users->pluck('id')->toArray();

    // Verify users exist in database
    expect(User::whereIn('id', $userIds)->count())->toBe(3);

    // Act as admin and call bulk destroy
    $response = $this->actingAs($admin)
        ->post(route('admin.users.bulk-destroy'), [
            'ids' => $userIds,
        ]);

    $response->assertRedirect(route('admin.users.index'));
    $response->assertSessionHas('success');

    // Assert that the users are deleted from database
    expect(User::whereIn('id', $userIds)->count())->toBe(0);
});

test('non-admin user cannot bulk delete users', function () {
    // Create student user
    $student = User::factory()->create([
        'role' => 'siswa',
        'email_verified_at' => now(),
        'is_active' => true,
    ]);

    // Create three random users
    $users = User::factory()->count(3)->create([
        'is_active' => true,
    ]);
    $userIds = $users->pluck('id')->toArray();

    // Act as student and try bulk destroy
    $response = $this->actingAs($student)
        ->post(route('admin.users.bulk-destroy'), [
            'ids' => $userIds,
        ]);

    // Role middleware should reject access with 403
    $response->assertStatus(403);

    // Verify users are NOT deleted
    expect(User::whereIn('id', $userIds)->count())->toBe(3);
});

test('bulk delete keeps other users when admin includes own account', function () {
    // Create admin user
    $admin = User::factory()->create([
        'role' => 'admin',
        'email_verified_at' => now(),
        'is_active' => true,
    ]);

    // Create another user
    $user = User::factory()->create([
        'is_active' => true,
    ]);

    // Send bulk destroy containing the admin's own ID
    $response = $this->actingAs($admin)
        ->post(route('admin.users.bulk-destroy'), [
            'ids' => [$admin->id, $user->id],
        ]);

    $response->assertRedirect(route('admin.users.index'));

    // Admin reported as failed with a clear reason
    $response->assertSessionHas('bulk_delete_failed', function ($failed) use ($admin) {
        return collect($failed)->contains(
            fn ($item) => (int) $item['id'] === $admin->id
                && $item['reason'] === 'Akun sendiri tidak dapat dihapus.'
        );
    });

    // Other user is still deleted
    expect(User::find($user->id))->toBeNull();
    expect(User::find($admin->id))->not->toBeNull();

    // Successful part of the batch still reported
    $response->assertSessionHas('success');
});

test('bulk delete partially succeeds when a user has owned relations', function () {
    $admin = User::factory()->create([
        'role' => 'admin',
        'email_verified_at' => now(),
        'is_active' => true,
    ]);

    $plainUsers = User::factory()->count(2)->create(['is_active' => true]);
    $owner = User::factory()->create(['is_active' => true]);

    // Owner has a course => pre-check must block deletion.
    \App\Models\Course::factory()->create(['instructor_id' => $owner->id]);

    $response = $this->actingAs($admin)
        ->post(route('admin.users.bulk-destroy'), [
            'ids' => $plainUsers->pluck('id')->push($owner->id)->all(),
        ]);

    $response->assertRedirect(route('admin.users.index'));
    $response->assertSessionHas('success');

    // The two plain users are gone, the owner remains.
    expect(User::whereIn('id', $plainUsers->pluck('id'))->count())->toBe(0);
    expect(User::find($owner->id))->not->toBeNull();

    $response->assertSessionHas('bulk_delete_failed', function ($failed) use ($owner) {
        return count($failed) === 1
            && (int) $failed[0]['id'] === $owner->id
            && str_contains($failed[0]['reason'], 'kursus');
    });
});

test('bulk delete fails for all users with owned relations', function () {
    $admin = User::factory()->create([
        'role' => 'admin',
        'email_verified_at' => now(),
        'is_active' => true,
    ]);

    $owners = User::factory()->count(2)->create(['is_active' => true]);

    foreach ($owners as $owner) {
        \App\Models\Course::factory()->create(['instructor_id' => $owner->id]);
    }

    $response = $this->actingAs($admin)
        ->post(route('admin.users.bulk-destroy'), [
            'ids' => $owners->pluck('id')->all(),
        ]);

    $response->assertRedirect(route('admin.users.index'));
    $response->assertSessionHas('error');

    // Nothing was deleted.
    expect(User::whereIn('id', $owners->pluck('id'))->count())->toBe(2);

    $response->assertSessionHas('bulk_delete_failed', function ($failed) use ($owners) {
        $failedIds = collect($failed)->pluck('id')->map(fn ($id) => (int) $id)->sort()->values();

        return $failedIds->all() === $owners->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
    });
});

test('bulk delete succeeds for users without owned relations', function () {
    $admin = User::factory()->create([
        'role' => 'admin',
        'email_verified_at' => now(),
        'is_active' => true,
    ]);

    $users = User::factory()->count(3)->create(['is_active' => true]);
    $userIds = $users->pluck('id')->all();

    $response = $this->actingAs($admin)
        ->post(route('admin.users.bulk-destroy'), [
            'ids' => $userIds,
        ]);

    $response->assertRedirect(route('admin.users.index'));
    $response->assertSessionHas('success');
    $response->assertSessionMissing('bulk_delete_failed');

    expect(User::whereIn('id', $userIds)->count())->toBe(0);
});

test('bulk delete still removes user when profile photo file is missing', function () {
    Storage::fake('public');
    Storage::fake(config('filesystems.default'));

    $admin = User::factory()->create([
        'role' => 'admin',
        'email_verified_at' => now(),
        'is_active' => true,
    ]);

    $user = User::factory()->create([
        'is_active' => true,
        'profile_photo' => 'missing-avatar.jpg',
    ]);

    $response = $this->actingAs($admin)
        ->post(route('admin.users.bulk-destroy'), [
            'ids' => [$user->id],
        ]);

    $response->assertRedirect(route('admin.users.index'));
    $response->assertSessionHas('success');
    $response->assertSessionMissing('bulk_delete_failed');

    expect(User::find($user->id))->toBeNull();
});

test('bulk delete validation fails with invalid IDs', function () {
    // Create admin user
    $admin = User::factory()->create([
        'role' => 'admin',
        'email_verified_at' => now(),
        'is_active' => true,
    ]);

    // Call with empty array and non-existent IDs
    $response = $this->actingAs($admin)
        ->post(route('admin.users.bulk-destroy'), [
            'ids' => [9999, 10000],
        ]);

    $response->assertSessionHasErrors('ids.0');
});

test('admin can bulk update class of other users', function () {
    // Create admin user
    $admin = User::factory()->create([
        'role' => 'admin',
        'email_verified_at' => now(),
        'is_active' => true,
    ]);

    // Create a school class
    $schoolClass = \App\Models\SchoolClass::create([
        'name' => 'Kelas X',
        'education_level' => 'sma',
        'capacity' => 30,
    ]);

    // Create three users
    $users = User::factory()->count(3)->create([
        'is_active' => true,
        'school_class_id' => null,
    ]);
    $userIds = $users->pluck('id')->toArray();

    // Act as admin and call bulk update class
    $response = $this->actingAs($admin)
        ->post(route('admin.users.bulk-update-class'), [
            'ids' => $userIds,
            'school_class_id' => $schoolClass->id,
        ]);

    $response->assertRedirect(route('admin.users.index'));
    $response->assertSessionHas('success');

    // Assert that the users have the new school_class_id
    expect(User::whereIn('id', $userIds)->where('school_class_id', $schoolClass->id)->count())->toBe(3);
});

test('non-admin user cannot bulk update class of users', function () {
    // Create student user
    $student = User::factory()->create([
        'role' => 'siswa',
        'email_verified_at' => now(),
        'is_active' => true,
    ]);

    // Create a school class
    $schoolClass = \App\Models\SchoolClass::create([
        'name' => 'Kelas Y',
        'education_level' => 'sma',
        'capacity' => 30,
    ]);

    // Create three users
    $users = User::factory()->count(3)->create([
        'is_active' => true,
        'school_class_id' => null,
    ]);
    $userIds = $users->pluck('id')->toArray();

    // Act as student and try bulk update class
    $response = $this->actingAs($student)
        ->post(route('admin.users.bulk-update-class'), [
            'ids' => $userIds,
            'school_class_id' => $schoolClass->id,
        ]);

    $response->assertStatus(403);

    // Verify users are NOT updated
    expect(User::whereIn('id', $userIds)->where('school_class_id', $schoolClass->id)->count())->toBe(0);
});

test('bulk update class validation fails with invalid class or IDs', function () {
    // Create admin user
    $admin = User::factory()->create([
        'role' => 'admin',
        'email_verified_at' => now(),
        'is_active' => true,
    ]);

    // Call with invalid class ID
    $response = $this->actingAs($admin)
        ->post(route('admin.users.bulk-update-class'), [
            'ids' => [1, 2],
            'school_class_id' => 9999, // non-existent class
        ]);

    $response->assertSessionHasErrors('school_class_id');
});

test('admin can update password of another user', function () {
    $admin = User::factory()->create([
        'role' => 'admin',
        'email_verified_at' => now(),
        'is_active' => true,
    ]);

    $user = User::factory()->create([
        'is_active' => true,
    ]);

    $response = $this->actingAs($admin)
        ->patch(route('admin.users.update-password', $user), [
            'password' => 'newPassword123!',
            'password_confirmation' => 'newPassword123!',
        ]);

    $response->assertRedirect(route('admin.users.edit', $user));
    $response->assertSessionHas('success');

    expect(\Illuminate\Support\Facades\Hash::check('newPassword123!', $user->refresh()->password))->toBeTrue();
    expect($user->must_change_password)->toBeTrue();
    expect($user->password_changed_at)->toBeNull();
});

test('admin can update their own password via admin panel', function () {
    $admin = User::factory()->create([
        'role' => 'admin',
        'email_verified_at' => now(),
        'is_active' => true,
    ]);

    $response = $this->actingAs($admin)
        ->patch(route('admin.users.update-password', $admin), [
            'password' => 'newPassword123!',
            'password_confirmation' => 'newPassword123!',
        ]);

    $response->assertRedirect(route('admin.users.edit', $admin));
    $response->assertSessionHas('success');
    $this->assertAuthenticatedAs($admin);

    expect(\Illuminate\Support\Facades\Hash::check('newPassword123!', $admin->refresh()->password))->toBeTrue();
    // Admin mengganti password sendiri -> tidak dipaksa ganti lagi
    expect($admin->must_change_password)->toBeFalse();
});

test('admin can search users with empty role and status filters', function () {
    $admin = User::factory()->create([
        'role' => 'admin',
        'email_verified_at' => now(),
        'is_active' => true,
    ]);

    $student = User::factory()->create([
        'name' => 'Ahmad Harits',
        'email' => 'ahmad@example.com',
        'role' => 'mahasiswa',
        'is_active' => true,
    ]);

    // Request with search term but empty role and status
    $response = $this->actingAs($admin)
        ->get(route('admin.users.index', [
            'search' => 'Ahmad',
            'role' => '',
            'status' => '',
        ]));

    $response->assertStatus(200);
    $response->assertViewHas('users');

    $users = $response->viewData('users');
    expect($users->contains($student))->toBeTrue();
});


