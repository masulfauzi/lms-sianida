<?php

namespace App\Http\Modules\Pengguna\Policies;

use App\Models\User;

/**
 * Otorisasi manajemen pengguna. Aturan "admin terakhir" ada di App\Services\AdminSafeguard
 * karena membutuhkan data input (peran baru) dan pesan validasi.
 */
class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('pengguna.lihat');
    }

    public function create(User $user): bool
    {
        return $user->can('pengguna.tambah');
    }

    /**
     * Hanya admin yang boleh mengubah akun admin lain.
     */
    public function update(User $user, User $target): bool
    {
        return $user->can('pengguna.ubah') && (! $target->isAdmin() || $user->isAdmin());
    }

    /**
     * Hanya admin yang boleh memberi atau mencabut peran admin.
     */
    public function assignAdmin(User $user): bool
    {
        return $user->isAdmin() && $user->can('pengguna.ubah');
    }

    /**
     * Tidak boleh menonaktifkan akun sendiri agar tidak terkunci dari aplikasi.
     */
    public function updateStatus(User $user, User $target): bool
    {
        return $this->update($user, $target) && ! $user->is($target);
    }

    /**
     * Melihat daftar pengguna terhapus (soft delete).
     */
    public function viewTrashed(User $user): bool
    {
        return $user->can('pengguna.lihat') && $user->can('pengguna.pulihkan');
    }

    /**
     * Memulihkan pengguna terhapus; akun admin hanya boleh dipulihkan oleh admin.
     */
    public function restore(User $user, User $target): bool
    {
        return $user->can('pengguna.pulihkan')
            && $target->trashed()
            && (! $target->isAdmin() || $user->isAdmin());
    }

    /**
     * Hapus = soft delete; akun bisa dipulihkan lewat restore().
     */
    public function delete(User $user, User $target): bool
    {
        return $user->can('pengguna.hapus')
            && ! $target->trashed()
            && ! $user->is($target)
            && (! $target->isAdmin() || $user->isAdmin());
    }
}
