<?php

namespace App\Notifications;

use App\Models\User;
use App\Notifications\Channels\DigestDatabaseChannel;
use App\Notifications\Contracts\DigestNotification;
use App\Services\NotificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Dasar semua notifikasi aplikasi (saluran database saja, docs/RENCANA-FITUR-2.md Tahap B).
 * Kelas notifikasi dimiliki modul pengirimnya; core hanya menyediakan dasar ini, registri jenis
 * (NotificationService::registerType), lonceng, daftar, dan pengaturan.
 *
 * - `notifications.type` = kunci jenis (static::type()), bukan nama kelas.
 * - Penerima yang dihapus/dinonaktifkan atau yang mematikan jenis ini tidak mendapat apa pun:
 *   via() kosong saat dikirim/diantrekan, dan shouldSend() memeriksa ulang saat job antrean berjalan.
 * - Data: `judul`, `pesan` (teks yang boleh dilihat penerima saat dibuat), `url` (path relatif
 *   tujuan; halaman tujuan tetap memeriksa otorisasi sendiri), ditambah data khusus jenis.
 */
abstract class AppNotification extends Notification
{
    use Queueable;

    /**
     * Job antrean dibuang (bukan gagal) bila penerima sudah dihapus sebelum job berjalan.
     */
    public bool $deleteWhenMissingModels = true;

    /**
     * Kunci jenis yang didaftarkan modul (mis. "tugas.baru").
     */
    abstract public static function type(): string;

    /**
     * @return array<string, mixed> minimal `judul`, `pesan`, `url`
     */
    abstract protected function payload(): array;

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        if (! $this->deliverableTo($notifiable)) {
            return [];
        }

        return [$this instanceof DigestNotification ? DigestDatabaseChannel::class : 'database'];
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        return $this->deliverableTo($notifiable);
    }

    public function databaseType(object $notifiable): string
    {
        return static::type();
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        return $this->payload();
    }

    protected function deliverableTo(object $notifiable): bool
    {
        return $notifiable instanceof User
            && app(NotificationService::class)->deliverable($notifiable, static::type());
    }
}
