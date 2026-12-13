<?php

namespace App\Http\Modules\Materi\Notifications;

use App\Notifications\AppNotification;

/**
 * Siswa: materi baru terbit (terlihat). Dikirim dari job AnnounceMaterial (sudah di antrean, per 200
 * penerima). Data skalar saja; halaman materi memeriksa ulang otorisasi (MaterialPolicy) saat dibuka.
 */
class MateriBaruNotification extends AppNotification
{
    public function __construct(
        public string $materialId,
        public string $judul,
        public string $courseNama,
    ) {}

    public static function type(): string
    {
        return 'materi.baru';
    }

    protected function payload(): array
    {
        return [
            'judul' => 'Materi baru',
            'pesan' => "{$this->judul} — {$this->courseNama}",
            'url' => route('materi.show', ['material' => $this->materialId], false),
            'material_id' => $this->materialId,
        ];
    }
}
