<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mengeluarkan pengguna yang akunnya dinonaktifkan admin, termasuk sesi yang sudah berjalan
 * dan login lewat passkey.
 *
 * Akun yang dihapus (soft delete) sudah tidak ditemukan oleh user provider sehingga sesinya
 * otomatis menjadi tamu; pemeriksaan trashed() di sini hanya pengaman tambahan.
 */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && (! $user->isActive() || $user->trashed())) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                abort(403, 'Akun Anda dinonaktifkan.');
            }

            return redirect()->route('login')->with('status', 'Akun Anda dinonaktifkan. Hubungi admin sekolah.');
        }

        return $next($request);
    }
}
