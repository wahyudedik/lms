<?php

namespace App\Policies;

use App\Models\SchoolClass;
use App\Models\User;

class SchoolClassPolicy
{
    /**
     * Tentukan apakah user dapat melihat daftar kelas.
     */
    public function viewAny(User $user): bool
    {
        return $user->role === 'admin';
    }

    /**
     * Tentukan apakah user dapat membuat kelas.
     */
    public function create(User $user): bool
    {
        return $user->role === 'admin';
    }

    /**
     * Tentukan apakah user dapat memperbarui kelas.
     */
    public function update(User $user, SchoolClass $class): bool
    {
        return $user->role === 'admin';
    }

    /**
     * Tentukan apakah user dapat menghapus kelas.
     */
    public function delete(User $user, SchoolClass $class): bool
    {
        return $user->role === 'admin';
    }

    /**
     * Tentukan apakah user dapat melihat detail kelas.
     */
    public function view(User $user, SchoolClass $class): bool
    {
        return $user->role === 'admin';
    }

    /**
     * Tentukan apakah user boleh menghapus target user dari kelas.
     */
    public function removeUser(User $user, SchoolClass $class, User $target): bool
    {
        if ($user->role !== 'admin') {
            return false;
        }

        if ($class->is_general) {
            return false;
        }

        if (! in_array($target->role, ['siswa', 'mahasiswa'], true)) {
            return false;
        }

        return true;
    }
}
