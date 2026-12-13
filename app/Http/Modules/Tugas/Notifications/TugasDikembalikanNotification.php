<?php

namespace App\Http\Modules\Tugas\Notifications;

use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Siswa: jawaban dikembalikan guru untuk revisi.
 */
class TugasDikembalikanNotification extends AssignmentNotification implements ShouldQueue
{
    public static function type(): string
    {
        return 'tugas.dikembalikan';
    }

    protected function payload(): array
    {
        return $this->base('Tugas dikembalikan', "Jawaban tugas {$this->judul} — {$this->courseNama} dikembalikan untuk revisi.");
    }
}
