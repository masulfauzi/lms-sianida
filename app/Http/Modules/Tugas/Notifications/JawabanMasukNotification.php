<?php

namespace App\Http\Modules\Tugas\Notifications;

use App\Notifications\Contracts\DigestNotification;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Guru: jawaban masuk, sebagai ringkasan. Paling banyak satu notifikasi belum dibaca per tugas per
 * guru; jawaban berikutnya menambah `jumlah` dan memperbarui waktu terakhir. Setelah dibaca, jawaban
 * berikutnya membuat ringkasan baru. Tautan ke halaman tracking tugas.
 */
class JawabanMasukNotification extends AssignmentNotification implements DigestNotification, ShouldQueue
{
    public function __construct(
        string $assignmentId,
        string $judul,
        string $courseNama,
        public string $siswaNama,
        public string $waktu,
    ) {
        parent::__construct($assignmentId, $judul, $courseNama);
    }

    public static function type(): string
    {
        return 'tugas.jawaban_masuk';
    }

    public function digestKey(): string
    {
        return $this->assignmentId;
    }

    protected function payload(): array
    {
        return $this->summary(1);
    }

    public function mergeDigest(array $current): array
    {
        return $this->summary(max(1, (int) ($current['jumlah'] ?? 1)) + 1);
    }

    /**
     * @return array<string, mixed>
     */
    protected function summary(int $jumlah): array
    {
        $pesan = $jumlah === 1
            ? "{$this->siswaNama} mengumpulkan {$this->judul} — {$this->courseNama}."
            : "{$jumlah} jawaban masuk untuk {$this->judul} — {$this->courseNama}, terakhir dari {$this->siswaNama}.";

        return [
            ...$this->base(
                'Jawaban masuk',
                $pesan,
                route('tugas.tracking', ['assignment' => $this->assignmentId], false),
            ),
            'jumlah' => $jumlah,
            'terakhir_pada' => $this->waktu,
        ];
    }
}
