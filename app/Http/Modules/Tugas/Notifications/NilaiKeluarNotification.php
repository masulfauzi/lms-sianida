<?php

namespace App\Http\Modules\Tugas\Notifications;

use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Siswa: nilai tugas keluar (atau diperbarui). Nilainya sendiri tidak ditulis di notifikasi; siswa
 * melihatnya di halaman tugas.
 */
class NilaiKeluarNotification extends AssignmentNotification implements ShouldQueue
{
    public static function type(): string
    {
        return 'tugas.nilai';
    }

    protected function payload(): array
    {
        return $this->base('Nilai keluar', "Tugas {$this->judul} — {$this->courseNama} sudah dinilai.");
    }
}
