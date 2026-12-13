<?php

namespace App\Http\Modules\Kalender\Support;

use Carbon\CarbonInterface;

/**
 * Satu kejadian di kalender. Dikelompokkan dan diwarnai per course (courseId).
 *
 * - status: status milik pengguna sendiri (mis. siswa: belum/dikumpulkan/terlambat/dinilai/dikembalikan),
 *   statusLabel teks tampilnya (bahasa Indonesia);
 * - menunggu: jumlah yang menunggu tindakan pengguna (mis. guru: jawaban belum dinilai).
 */
final readonly class CalendarEvent
{
    public function __construct(
        public string $id,
        public string $jenis,
        public string $judul,
        public CarbonInterface $waktu,
        public string $url,
        public string $courseId,
        public string $courseNama,
        public bool $draf = false,
        public ?string $status = null,
        public ?string $statusLabel = null,
        public ?int $menunggu = null,
    ) {}
}
