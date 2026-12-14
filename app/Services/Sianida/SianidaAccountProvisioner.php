<?php

namespace App\Services\Sianida;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Menyiapkan akun LMS untuk siswa/guru yang kredensialnya sudah diverifikasi Sianida:
 * memperbarui akun yang sudah tertaut, menautkan akun guru LMS lama (berdasarkan
 * email), atau membuat akun baru.
 *
 * Akun admin tidak pernah ditautkan: admin tetap login lokal dengan email.
 */
class SianidaAccountProvisioner
{
    /** Domain email pengganti; `.invalid` tidak pernah bisa dikirimi (RFC 2606). */
    public const string PLACEHOLDER_DOMAIN = 'siswa.sianida.invalid';

    public const string GURU_PLACEHOLDER_DOMAIN = 'guru.sianida.invalid';

    public const string MSG_ADMIN = 'Akun admin masuk dengan email dan kata sandi LMS.';

    public const string MSG_PERAN = 'Peran akun Anda di LMS tidak sesuai dengan Sianida. Hubungi admin sekolah.';

    /**
     * @throws ValidationException akun LMS dihapus/dinonaktifkan, akun admin, atau peran tidak cocok
     */
    public function provision(SianidaAkun $akun): User
    {
        // Kunci per akun Sianida agar dua login paralel tidak membuat akun ganda.
        return Cache::lock('sianida-sso:'.$akun->userId, 10)->block(5, function () use ($akun) {
            return DB::transaction(fn () => $this->provisionLocked($akun));
        });
    }

    /**
     * Kandidat akun guru LMS lama untuk ditautkan: aktif, ber-role guru, bukan admin,
     * belum tertaut, dan email-nya sama (tanpa membedakan huruf besar/kecil).
     */
    public function guruCandidateByEmail(?string $email): ?User
    {
        $email = $this->normalizeEmail($email);

        if ($email === null) {
            return null;
        }

        $user = User::query()->whereRaw('lower(email) = ?', [$email])->first();

        return $user && $this->isLinkableGuru($user) ? $user : null;
    }

    public function isLinkableGuru(User $user): bool
    {
        return $user->sianida_user_id === null
            && $user->isActive()
            && $user->hasRole(Role::Guru->value)
            && ! $user->hasRole(Role::Admin->value);
    }

    /**
     * Tautkan akun guru LMS lama ke akun Sianida. Course dan data lain tetap miliknya;
     * kata sandi lokal tidak lagi dipakai.
     */
    public function linkGuru(User $user, string $sianidaUserId, string $username, ?string $nip): void
    {
        $this->releaseStaleUsername($username, $user);

        $user->forceFill([
            'sianida_user_id' => $sianidaUserId,
            'username' => $username,
            'nip' => $nip,
            'email_verified_at' => $user->email_verified_at ?? now(),
        ])->save();
    }

    private function provisionLocked(SianidaAkun $akun): User
    {
        // Akun aktif didahulukan; akun terhapus hanya dipakai untuk menolak login.
        $user = User::withTrashed()
            ->where('sianida_user_id', $akun->userId)
            ->orderByRaw('deleted_at is null desc')
            ->first();

        if ($user?->trashed()) {
            $this->fail('Akun LMS Anda telah dihapus. Hubungi admin sekolah.');
        }

        if ($user && ! $user->isActive()) {
            $this->fail('Akun Anda dinonaktifkan. Hubungi admin sekolah.');
        }

        if ($user === null && $akun->isGuru()) {
            $user = $this->linkExistingGuru($akun);
        }

        if ($user) {
            $this->ensureRoleMatches($user, $akun);
            $this->releaseStaleUsername($akun->username, $user);

            $user->forceFill([
                'username' => $akun->username,
                'name' => $akun->name,
                'email' => $this->emailFor($akun, $user),
                ...$this->identityColumns($akun),
                'sianida_synced_at' => now(),
            ])->save();

            return $user;
        }

        $this->releaseStaleUsername($akun->username, null);

        $user = new User;
        $user->forceFill([
            'name' => $akun->name,
            'email' => $this->emailFor($akun, null),
            'username' => $akun->username,
            'sianida_user_id' => $akun->userId,
            ...$this->identityColumns($akun),
            // Tidak pernah dipakai: kredensial selalu dicek ke Sianida.
            'password' => Hash::make(Str::random(64)),
            // Identitas sudah diverifikasi Sianida.
            'email_verified_at' => now(),
            'sianida_synced_at' => now(),
        ])->save();

        $user->assignRole($akun->peran->value);

        return $user;
    }

    /**
     * Guru yang belum tertaut: tautkan ke akun guru LMS lama dengan email yang sama.
     * Email milik akun admin → tolak (admin login lokal).
     */
    private function linkExistingGuru(SianidaAkun $akun): ?User
    {
        $email = $this->normalizeEmail($akun->email);
        $owner = $email ? User::query()->whereRaw('lower(email) = ?', [$email])->first() : null;

        if ($owner?->hasRole(Role::Admin->value) && $owner->sianida_user_id === null) {
            $this->fail(self::MSG_ADMIN);
        }

        if ($owner === null || ! $this->isLinkableGuru($owner)) {
            return null;
        }

        $this->linkGuru($owner, $akun->userId, $akun->username, $akun->nip);

        Log::info('sianida-sso: akun guru LMS lama ditautkan saat login', ['user_id' => $owner->getKey()]);

        return $owner;
    }

    private function ensureRoleMatches(User $user, SianidaAkun $akun): void
    {
        if ($user->hasRole(Role::Admin->value)) {
            $this->fail(self::MSG_ADMIN);
        }

        if (! $user->hasRole($akun->peran->value)) {
            Log::warning('sianida-sso: peran akun LMS tidak cocok dengan Sianida', [
                'user_id' => $user->getKey(),
                'peran_sianida' => $akun->peran->value,
            ]);

            $this->fail(self::MSG_PERAN);
        }
    }

    /**
     * @return array<string, string|null>
     */
    private function identityColumns(SianidaAkun $akun): array
    {
        return $akun->isGuru()
            ? ['nip' => $akun->nip]
            : ['nis' => $akun->nis, 'nisn' => $akun->nisn];
    }

    /**
     * Username di Sianida bisa diganti lalu dipakai akun lain. Lepaskan username dari
     * akun LMS lain; akun itu mendapat username barunya saat login berikutnya.
     */
    private function releaseStaleUsername(string $username, ?User $current): void
    {
        User::query()
            ->where('username', $username)
            ->when($current, fn ($q) => $q->whereKeyNot($current->getKey()))
            ->get()
            ->each(fn (User $stale) => $stale->forceFill(['username' => null])->save());
    }

    /**
     * Email Sianida bila valid dan belum dipakai akun aktif lain; selain itu email
     * pengganti yang tidak bisa dikirimi. Email akun yang sudah ada dipertahankan bila
     * Sianida tidak memberi email yang bisa dipakai.
     */
    private function emailFor(SianidaAkun $akun, ?User $user): string
    {
        $email = $this->normalizeEmail($akun->email);

        if ($email !== null && ! $this->emailTaken($email, $user)) {
            return $email;
        }

        if ($user !== null) {
            return $user->email;
        }

        $domain = $akun->isGuru() ? self::GURU_PLACEHOLDER_DOMAIN : self::PLACEHOLDER_DOMAIN;
        $local = Str::slug((string) preg_replace('/[_\s]+/', '-', $akun->username), '.') ?: $akun->peran->value;
        $placeholder = "{$local}@{$domain}";

        if ($this->emailTaken($placeholder, null)) {
            $placeholder = "{$local}.".Str::lower(Str::substr($akun->userId, 0, 8))."@{$domain}";
        }

        return $placeholder;
    }

    private function normalizeEmail(?string $email): ?string
    {
        $email = $email !== null ? Str::lower(trim($email)) : null;

        return $email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }

    private function emailTaken(string $email, ?User $except): bool
    {
        return User::query()
            ->whereRaw('lower(email) = ?', [$email])
            ->when($except, fn ($q) => $q->whereKeyNot($except->getKey()))
            ->exists();
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['login' => $message]);
    }
}
