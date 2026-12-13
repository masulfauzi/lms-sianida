<?php

namespace App\Http\Modules\Periode\Policies;

use App\Http\Modules\Periode\Models\TahunAjaran;
use App\Models\User;

/**
 * Ditemukan otomatis oleh policy guesser modul (Models\X => Policies\XPolicy).
 * Aturan "default tidak boleh dihapus" ada di TahunAjaranService (butuh pesan dan kunci baris).
 */
class TahunAjaranPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('periode.lihat');
    }

    public function viewTrashed(User $user): bool
    {
        return $user->can('periode.lihat') && $user->can('periode.pulihkan');
    }

    public function create(User $user): bool
    {
        return $user->can('periode.tambah');
    }

    public function update(User $user, TahunAjaran $tahunAjaran): bool
    {
        return $user->can('periode.ubah') && ! $tahunAjaran->trashed();
    }

    public function setDefault(User $user, TahunAjaran $tahunAjaran): bool
    {
        return $user->can('periode.ubah') && ! $tahunAjaran->trashed();
    }

    public function delete(User $user, TahunAjaran $tahunAjaran): bool
    {
        return $user->can('periode.hapus') && ! $tahunAjaran->trashed();
    }

    public function restore(User $user, TahunAjaran $tahunAjaran): bool
    {
        return $user->can('periode.pulihkan') && $tahunAjaran->trashed();
    }

    /**
     * Berpindah periode aktif di sesi sendiri (guru dan admin; siswa selalu memakai default).
     */
    public function switch(User $user): bool
    {
        return $user->can('periode.pindah');
    }
}
