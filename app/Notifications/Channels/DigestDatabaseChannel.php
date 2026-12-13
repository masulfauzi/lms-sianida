<?php

namespace App\Notifications\Channels;

use App\Models\User;
use App\Notifications\AppNotification;
use App\Notifications\Contracts\DigestNotification;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Saluran database untuk notifikasi ringkasan (DigestNotification): cari notifikasi belum dibaca
 * dengan jenis dan kunci yang sama milik penerima, lalu perbarui datanya (dan `created_at` agar naik
 * ke atas daftar); bila tidak ada, buat baru. Kunci disimpan di `data.kunci`.
 *
 * Dua worker yang memproses kejadian bersamaan diserialkan oleh cache lock per (penerima, jenis, kunci)
 * sehingga tidak muncul dua notifikasi belum dibaca untuk kunci yang sama.
 */
class DigestDatabaseChannel
{
    public const string KEY = 'kunci';

    public function send(object $notifiable, Notification $notification): ?DatabaseNotification
    {
        if (! $notification instanceof DigestNotification || ! $notification instanceof AppNotification || ! $notifiable instanceof User) {
            throw new LogicException('DigestDatabaseChannel hanya untuk AppNotification + DigestNotification ke User.');
        }

        $type = $notification->databaseType($notifiable);
        $key = $notification->digestKey();
        $lock = 'notifikasi-ringkasan:'.sha1($notifiable->getKey().'|'.$type.'|'.$key);

        return Cache::lock($lock, 10)->block(10, fn () => DB::transaction(function () use ($notifiable, $notification, $type, $key) {
            /** @var DatabaseNotification|null $existing */
            $existing = $notifiable->notifications()
                ->where('type', $type)
                ->whereNull('read_at')
                ->where('data->'.self::KEY, $key)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                /** @var array<string, mixed> $current */
                $current = $existing->data;
                $existing->forceFill([
                    'data' => [...$notification->mergeDigest($current), self::KEY => $key],
                    'created_at' => now(),
                ])->save();

                return $existing;
            }

            /** @var DatabaseNotification */
            return $notifiable->notifications()->create([
                'id' => $notification->id,
                'type' => $type,
                'data' => [...$notification->toDatabase($notifiable), self::KEY => $key],
                'read_at' => null,
            ]);
        }));
    }
}
