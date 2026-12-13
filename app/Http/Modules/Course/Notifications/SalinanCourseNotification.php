<?php

namespace App\Http\Modules\Course\Notifications;

use App\Notifications\AppNotification;

/**
 * Peminta "Salin course": salinan selesai (tautan ke pengaturan course baru) atau gagal (alasan). Dikirim dari
 * job CopyCourse. Data skalar saja; halaman tujuan memeriksa ulang otorisasi.
 */
class SalinanCourseNotification extends AppNotification
{
    public function __construct(
        public bool $berhasil,
        public string $sourceId,
        public string $sourceNama,
        public ?string $courseId,
        public string $nama,
        public string $tahunAjaran,
        public ?string $alasan = null,
    ) {}

    public static function type(): string
    {
        return 'course.salinan';
    }

    protected function payload(): array
    {
        if ($this->berhasil && $this->courseId !== null) {
            return [
                'judul' => 'Salinan course selesai',
                'pesan' => "{$this->sourceNama} disalin menjadi {$this->nama} (tahun ajaran {$this->tahunAjaran}, draft). "
                    ."Pindah ke periode {$this->tahunAjaran} bila course belum terlihat.",
                'url' => route('course.edit', ['course' => $this->courseId], false),
                'course_id' => $this->courseId,
                'sumber_id' => $this->sourceId,
                'berhasil' => true,
            ];
        }

        return [
            'judul' => 'Salinan course gagal',
            'pesan' => "{$this->sourceNama} gagal disalin ke tahun ajaran {$this->tahunAjaran}: {$this->alasan}",
            'url' => route('course.edit', ['course' => $this->sourceId], false),
            'sumber_id' => $this->sourceId,
            'berhasil' => false,
        ];
    }
}
