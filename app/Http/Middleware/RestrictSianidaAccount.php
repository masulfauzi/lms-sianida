<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Akun SSO Sianida (siswa/guru) tidak punya kata sandi LMS yang dipakai, sehingga fitur
 * yang bergantung pada kata sandi lokal ditutup: ganti/konfirmasi kata sandi, 2FA,
 * pendaftaran passkey, halaman keamanan, serta ubah/hapus profil (data profil
 * disinkronkan dari Sianida setiap login).
 */
class RestrictSianidaAccount
{
    public const string MESSAGE = 'Akun ini dikelola di Sianida. Ubah profil dan kata sandi melalui Sianida.';

    /** @var list<string> */
    public const array BLOCKED_ROUTES = [
        'security.edit',
        'user-password.update',
        'profile.update',
        'profile.destroy',
        'password.confirm',
        'password.confirm.store',
        'password.confirmation',
        'two-factor.enable',
        'two-factor.confirm',
        'two-factor.disable',
        'two-factor.qr-code',
        'two-factor.secret-key',
        'two-factor.recovery-codes',
        'two-factor.regenerate-recovery-codes',
        'passkey.store',
        'passkey.registration-options',
        'passkey.confirm',
        'passkey.confirm-options',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! $user->isSianidaAccount() || ! $request->routeIs(...self::BLOCKED_ROUTES)) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            abort(403, self::MESSAGE);
        }

        Inertia::flash('toast', ['type' => 'error', 'message' => self::MESSAGE]);

        return redirect()->route('profile.edit');
    }
}
