<?php

namespace App\Services\Sianida;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Menyiapkan akun LMS untuk siswa yang kredensialnya sudah diverifikasi Sianida:
 * memperbarui akun yang sudah ada atau membuat akun siswa baru.
 */
class SianidaSiswaProvisioner
{
    /** Domain email pengganti; `.invalid` tidak pernah bisa dikirimi (RFC 2606). */
    public const string PLACEHOLDER_DOMAIN = 'siswa.sianida.invalid';

    /**
     * @throws ValidationException akun LMS dihapus/dinonaktifkan admin
     */
    public function provision(SianidaSiswa $siswa): User
    {
        // Kunci per akun Sianida agar dua login paralel tidak membuat akun ganda.
        return Cache::lock('sianida-sso:'.$siswa->userId, 10)->block(5, function () use ($siswa) {
            return DB::transaction(fn () => $this->provisionLocked($siswa));
        });
    }

    private function provisionLocked(SianidaSiswa $siswa): User
    {
        // Akun aktif didahulukan; akun terhapus hanya dipakai untuk menolak login.
        $user = User::withTrashed()
            ->where('sianida_user_id', $siswa->userId)
            ->orderByRaw('deleted_at is null desc')
            ->first();

        if ($user?->trashed()) {
            throw ValidationException::withMessages([
                'login' => 'Akun LMS Anda telah dihapus. Hubungi admin sekolah.',
            ]);
        }

        if ($user && ! $user->isActive()) {
            throw ValidationException::withMessages([
                'login' => 'Akun Anda dinonaktifkan. Hubungi admin sekolah.',
            ]);
        }

        $this->releaseStaleUsername($siswa, $user);

        if ($user) {
            $user->forceFill([
                'username' => $siswa->username,
                'name' => $siswa->name,
                'email' => $this->emailFor($siswa, $user),
                'nis' => $siswa->nis,
                'nisn' => $siswa->nisn,
                'sianida_synced_at' => now(),
            ])->save();

            return $user;
        }

        $user = new User;
        $user->forceFill([
            'name' => $siswa->name,
            'email' => $this->emailFor($siswa, null),
            'username' => $siswa->username,
            'sianida_user_id' => $siswa->userId,
            'nis' => $siswa->nis,
            'nisn' => $siswa->nisn,
            // Tidak pernah dipakai: kredensial siswa selalu dicek ke Sianida.
            'password' => Hash::make(Str::random(64)),
            // Identitas sudah diverifikasi Sianida.
            'email_verified_at' => now(),
            'sianida_synced_at' => now(),
        ])->save();

        $user->assignRole(Role::Siswa->value);

        return $user;
    }

    /**
     * Username di Sianida bisa diganti lalu dipakai akun lain. Lepaskan username dari
     * akun LMS lama (milik akun Sianida berbeda); akun itu mendapat username barunya
     * saat login berikutnya.
     */
    private function releaseStaleUsername(SianidaSiswa $siswa, ?User $current): void
    {
        User::query()
            ->where('username', $siswa->username)
            ->when($current, fn ($q) => $q->whereKeyNot($current->getKey()))
            ->get()
            ->each(fn (User $stale) => $stale->forceFill(['username' => null])->save());
    }

    /**
     * Email Sianida bila valid dan belum dipakai akun aktif lain; selain itu email
     * pengganti yang tidak bisa dikirimi. Email akun yang sudah ada dipertahankan bila
     * Sianida tidak memberi email yang bisa dipakai.
     */
    private function emailFor(SianidaSiswa $siswa, ?User $user): string
    {
        $email = $siswa->email !== null ? Str::lower(trim($siswa->email)) : null;

        if ($email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) && ! $this->emailTaken($email, $user)) {
            return $email;
        }

        if ($user !== null) {
            return $user->email;
        }

        $local = Str::slug((string) preg_replace('/[_\s]+/', '-', $siswa->username), '.') ?: 'siswa';
        $placeholder = "{$local}@".self::PLACEHOLDER_DOMAIN;

        if ($this->emailTaken($placeholder, null)) {
            $placeholder = "{$local}.".Str::lower(Str::substr($siswa->userId, 0, 8)).'@'.self::PLACEHOLDER_DOMAIN;
        }

        return $placeholder;
    }

    private function emailTaken(string $email, ?User $except): bool
    {
        return User::query()
            ->where('email', $email)
            ->when($except, fn ($q) => $q->whereKeyNot($except->getKey()))
            ->exists();
    }
}
