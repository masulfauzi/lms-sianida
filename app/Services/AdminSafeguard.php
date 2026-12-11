<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Aturan inti agar aplikasi tidak pernah kehilangan admin aktif:
 * - admin tidak boleh mencabut peran admin miliknya sendiri, menonaktifkan, atau menghapus dirinya;
 * - admin aktif terakhir tidak boleh diturunkan, dinonaktifkan, atau dihapus.
 *
 * Dipakai oleh core (hapus akun di pengaturan profil) dan modul (mis. Pengguna).
 */
class AdminSafeguard
{
    public function activeAdminCount(): int
    {
        return User::role(Role::Admin->value)->whereNull('deactivated_at')->count();
    }

    public function isLastActiveAdmin(User $user): bool
    {
        return $user->isAdmin() && $user->isActive() && $this->activeAdminCount() <= 1;
    }

    /**
     * Pastikan $actor boleh mengganti peran $target menjadi $roles.
     *
     * @param  list<string>  $roles
     *
     * @throws ValidationException
     */
    public function ensureCanChangeRoles(User $actor, User $target, array $roles, string $field = 'roles'): void
    {
        $losesAdmin = $target->isAdmin() && ! in_array(Role::Admin->value, $roles, true);

        if (! $losesAdmin) {
            return;
        }

        if ($actor->is($target)) {
            throw ValidationException::withMessages([$field => 'Anda tidak dapat mencabut peran admin milik Anda sendiri.']);
        }

        if ($this->isLastActiveAdmin($target)) {
            throw ValidationException::withMessages([$field => 'Admin aktif terakhir tidak dapat diturunkan perannya.']);
        }
    }

    /**
     * Pastikan $target boleh dinonaktifkan atau dihapus oleh $actor (null = oleh dirinya sendiri lewat pengaturan).
     *
     * @throws ValidationException
     */
    public function ensureCanRemove(?User $actor, User $target, string $field = 'user'): void
    {
        if ($actor?->is($target)) {
            throw ValidationException::withMessages([$field => 'Anda tidak dapat menonaktifkan atau menghapus akun Anda sendiri.']);
        }

        if ($this->isLastActiveAdmin($target)) {
            throw ValidationException::withMessages([$field => 'Admin aktif terakhir tidak dapat dinonaktifkan atau dihapus.']);
        }
    }
}
