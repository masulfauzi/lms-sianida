<?php

namespace App\Http\Modules\Tugas\Notifications;

/**
 * Siswa: tugas baru terbit (terlihat). Dikirim dari job AnnounceAssignment (sudah di antrean dan
 * dipecah per 200 penerima), jadi kelas ini sendiri tidak diantrekan lagi.
 */
class TugasBaruNotification extends AssignmentNotification
{
    public static function type(): string
    {
        return 'tugas.baru';
    }

    protected function payload(): array
    {
        return $this->base('Tugas baru', "{$this->judul} — {$this->courseNama}");
    }
}
