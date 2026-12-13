<?php

namespace App\Notifications\Contracts;

/**
 * Notifikasi ringkasan: paling banyak satu notifikasi belum dibaca per (penerima, jenis, kunci).
 * Bila sudah ada, datanya digabung (mis. jumlah + waktu terakhir) alih-alih membuat baris baru.
 * Dikirim lewat App\Notifications\Channels\DigestDatabaseChannel.
 */
interface DigestNotification
{
    /**
     * Kunci pengelompokan, mis. id tugas.
     */
    public function digestKey(): string;

    /**
     * Data baru setelah kejadian ini digabung ke data notifikasi belum dibaca yang sudah ada.
     *
     * @param  array<string, mixed>  $current
     * @return array<string, mixed>
     */
    public function mergeDigest(array $current): array;
}
