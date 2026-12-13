<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Date;

/**
 * Notifikasi di aplikasi (core): registri jenis, pengaturan per pengguna, lonceng, dan daftar.
 *
 * Modul mendaftarkan jenis notifikasinya dari service provider:
 * `NotificationService::registerType('tugas.baru', 'Tugas baru', 'Saat tugas baru terbit di course Anda.', ['siswa'])`.
 * Core tidak mengimpor kelas modul; jenis tak dikenal (modul dihapus) tetap tampil dengan label umum.
 *
 * Pengaturan disimpan di `users.notification_preferences` sebagai `{"jenis": false}` untuk jenis yang
 * dimatikan (bawaan semua aktif). Jenis yang dimatikan tidak dibuat sama sekali (AppNotification::via).
 * Daftar diurutkan `created_at` terbaru; notifikasi ringkasan memperbarui `created_at` saat digabung.
 */
class NotificationService
{
    /** @var array<string, array{label: string, description: string, roles: list<string>}> */
    protected static array $types = [];

    /**
     * @param  list<string>  $roles  peran yang dapat menerima jenis ini (untuk halaman pengaturan); kosong = semua
     */
    public static function registerType(string $type, string $label, string $description = '', array $roles = []): void
    {
        static::$types[$type] = ['label' => $label, 'description' => $description, 'roles' => $roles];
    }

    /**
     * @return array<string, array{label: string, description: string, roles: list<string>}>
     */
    public function types(): array
    {
        return static::$types;
    }

    /**
     * Jenis yang relevan untuk peran pengguna (admin: semua).
     *
     * @return array<string, array{label: string, description: string, roles: list<string>}>
     */
    public function typesFor(User $user): array
    {
        $roles = $user->getRoleNames()->all();

        if (in_array(Role::Admin->value, $roles, true)) {
            return static::$types;
        }

        return array_filter(
            static::$types,
            fn (array $type) => $type['roles'] === [] || array_intersect($type['roles'], $roles) !== [],
        );
    }

    public function isEnabled(User $user, string $type): bool
    {
        return ($user->notification_preferences[$type] ?? true) !== false;
    }

    /**
     * Penerima boleh mendapat notifikasi jenis ini: akun belum dihapus, aktif, dan jenisnya tidak dimatikan.
     */
    public function deliverable(User $user, string $type): bool
    {
        return ! $user->trashed() && $user->isActive() && $this->isEnabled($user, $type);
    }

    /**
     * @return list<array{jenis: string, label: string, keterangan: string, aktif: bool}>
     */
    public function preferencesFor(User $user): array
    {
        $result = [];

        foreach ($this->typesFor($user) as $type => $definition) {
            $result[] = [
                'jenis' => $type,
                'label' => $definition['label'],
                'keterangan' => $definition['description'],
                'aktif' => $this->isEnabled($user, $type),
            ];
        }

        return $result;
    }

    /**
     * Simpan pengaturan untuk jenis yang relevan bagi pengguna; jenis lain yang tersimpan dipertahankan.
     *
     * @param  array<string, bool>  $preferences  jenis => aktif
     */
    public function updatePreferences(User $user, array $preferences): void
    {
        $stored = $user->notification_preferences ?? [];

        foreach (array_keys($this->typesFor($user)) as $type) {
            if (! array_key_exists($type, $preferences)) {
                continue;
            }

            if ($preferences[$type]) {
                unset($stored[$type]);
            } else {
                $stored[$type] = false;
            }
        }

        $user->forceFill(['notification_preferences' => $stored === [] ? null : $stored])->save();
    }

    public function unreadCount(User $user): int
    {
        return $user->unreadNotifications()->count();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function latest(User $user, int $limit = 10): array
    {
        return array_values($user->notifications()
            ->reorder()
            ->latest()
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->map(fn (DatabaseNotification $n) => $this->toClient($n))
            ->all());
    }

    /**
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function paginate(User $user, int $perPage = 20): LengthAwarePaginator
    {
        /** @var LengthAwarePaginator<int, array<string, mixed>> */
        return $user->notifications()
            ->reorder()
            ->latest()
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString()
            ->through(fn (DatabaseNotification $n) => $this->toClient($n));
    }

    /**
     * Notifikasi milik pengguna (selain itu 404, termasuk milik pengguna lain).
     */
    public function findFor(User $user, string $id): DatabaseNotification
    {
        /** @var DatabaseNotification */
        return $user->notifications()->whereKey($id)->firstOrFail();
    }

    public function markRead(DatabaseNotification $notification): void
    {
        if ($notification->read_at === null) {
            $notification->forceFill(['read_at' => Date::now()])->save();
        }
    }

    public function markAllRead(User $user): int
    {
        return $user->unreadNotifications()->update(['read_at' => Date::now()]);
    }

    /**
     * Path tujuan yang aman untuk redirect: hanya path relatif di aplikasi ini ("/..."), bukan
     * "//host" atau URL absolut, sehingga data notifikasi tidak bisa dipakai untuk open redirect.
     */
    public function targetUrl(DatabaseNotification $notification): ?string
    {
        $url = $notification->data['url'] ?? null;

        if (! is_string($url) || ! str_starts_with($url, '/') || str_starts_with($url, '//') || str_contains($url, '\\')) {
            return null;
        }

        return $url;
    }

    /**
     * Bentuk data untuk lonceng dan halaman daftar (tanpa url mentah; klik lewat route notifikasi.buka).
     *
     * @return array<string, mixed>
     */
    public function toClient(DatabaseNotification $notification): array
    {
        /** @var array<string, mixed> $data */
        $data = $notification->data;

        return [
            'id' => $notification->id,
            'jenis' => $notification->type,
            'label' => static::$types[$notification->type]['label'] ?? 'Notifikasi',
            'judul' => is_string($data['judul'] ?? null) ? $data['judul'] : 'Notifikasi',
            'pesan' => is_string($data['pesan'] ?? null) ? $data['pesan'] : '',
            'ada_tautan' => $this->targetUrl($notification) !== null,
            'dibaca' => $notification->read_at !== null,
            'waktu' => $notification->created_at?->toIso8601String(),
        ];
    }
}
