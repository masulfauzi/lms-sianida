<?php

namespace App\Http\Modules\Tugas\Notifications;

use App\Notifications\AppNotification;

/**
 * Dasar notifikasi modul Tugas: data skalar saja (bukan model), sehingga job antrean tidak gagal
 * bila tugas terhapus sebelum job berjalan. Tautan ke halaman tugas; halaman itu memeriksa ulang
 * otorisasi (AssignmentPolicy) saat dibuka.
 */
abstract class AssignmentNotification extends AppNotification
{
    public function __construct(
        public string $assignmentId,
        public string $judul,
        public string $courseNama,
    ) {}

    protected function assignmentUrl(): string
    {
        return route('tugas.show', ['assignment' => $this->assignmentId], false);
    }

    /**
     * @return array<string, mixed>
     */
    protected function base(string $judul, string $pesan, ?string $url = null): array
    {
        return [
            'judul' => $judul,
            'pesan' => $pesan,
            'url' => $url ?? $this->assignmentUrl(),
            'assignment_id' => $this->assignmentId,
        ];
    }
}
