<?php

namespace App\Actions\Fortify;

use App\Models\User;
use App\Services\Sianida\SianidaAccessDeniedException;
use App\Services\Sianida\SianidaAccountProvisioner;
use App\Services\Sianida\SianidaClient;
use App\Services\Sianida\SianidaUnavailableException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Fortify;

/**
 * Autentikasi login (dipasang lewat Fortify::authenticateUsing).
 *
 * - Input berisi "@": login lokal dengan email + password LMS (admin, serta guru
 *   yang belum tertaut ke Sianida).
 * - Selain itu: username Sianida (siswa/guru); password diverifikasi ke Sianida,
 *   lalu akun LMS diperbarui, ditautkan (guru lama), atau dibuat.
 *
 * Fortify memanggil callback dua kali per login bila fitur 2FA aktif
 * (RedirectIfTwoFactorAuthenticatable lalu AttemptToAuthenticate), sehingga hasilnya
 * disimpan per request agar Sianida hanya dihubungi sekali.
 */
class AuthenticateUser
{
    private const string MEMO = 'auth.authenticated-user';

    public function __construct(
        private readonly SianidaClient $sianida,
        private readonly SianidaAccountProvisioner $provisioner,
    ) {}

    public function __invoke(Request $request): ?User
    {
        if ($request->attributes->has(self::MEMO)) {
            return $request->attributes->get(self::MEMO);
        }

        $login = trim((string) $request->input(Fortify::username()));
        $password = (string) $request->input('password');

        $user = str_contains($login, '@')
            ? $this->viaLocalPassword($login, $password)
            : $this->viaSianida($login, $password);

        $request->attributes->set(self::MEMO, $user);

        return $user;
    }

    private function viaLocalPassword(string $email, string $password): ?User
    {
        $provider = Auth::guard('web')->getProvider();
        $credentials = ['email' => $email, 'password' => $password];

        $user = $provider->retrieveByCredentials(['email' => $email]);

        if (! $user instanceof User || ! $provider->validateCredentials($user, $credentials)) {
            return null;
        }

        // Akun siswa SSO tidak punya password lokal yang dipakai.
        if ($user->isSianidaAccount()) {
            return null;
        }

        if (config('hashing.rehash_on_login', true)) {
            $provider->rehashPasswordIfRequired($user, $credentials);
        }

        return $user;
    }

    private function viaSianida(string $username, string $password): ?User
    {
        try {
            $akun = $this->sianida->verify($username, $password);
        } catch (SianidaUnavailableException) {
            throw ValidationException::withMessages([
                Fortify::username() => 'Layanan Sianida sedang tidak dapat dihubungi. Coba lagi beberapa saat.',
            ]);
        } catch (SianidaAccessDeniedException $e) {
            throw ValidationException::withMessages([
                Fortify::username() => match ($e->reason) {
                    SianidaAccessDeniedException::LULUS => 'Akun siswa yang sudah lulus tidak dapat masuk LMS.',
                    SianidaAccessDeniedException::GURU_NONAKTIF => 'Akun guru Anda tidak aktif di Sianida. Hubungi admin sekolah.',
                    default => 'Hanya akun siswa dan guru Sianida yang dapat masuk dengan username. Admin masuk dengan email.',
                },
            ]);
        }

        return $akun ? $this->provisioner->provision($akun) : null;
    }
}
