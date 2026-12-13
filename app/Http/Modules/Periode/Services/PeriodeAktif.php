<?php

namespace App\Http\Modules\Periode\Services;

use App\Http\Modules\Periode\Models\TahunAjaran;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Menentukan periode (tahun ajaran) aktif untuk request ini. API publik untuk modul lain:
 *
 * - guru/admin (permission periode.pindah): pilihan di sesi bila tahun ajarannya masih ada,
 *   selain itu default;
 * - siswa (tanpa periode.pindah): selalu default, isi sesi diabaikan;
 * - belum ada default: null.
 *
 * Pilihan hanya disimpan di sesi (satu kunci), sehingga hilang saat logout karena sesi
 * di-invalidate. Hasil di-cache per request (atribut request), bukan antar request.
 */
class PeriodeAktif
{
    public const string SESSION_KEY = 'periode_aktif';

    protected const string CACHE_KEY = 'periode.aktif';

    public function __construct(protected TahunAjaranService $tahunAjaran) {}

    public function get(): ?TahunAjaran
    {
        $request = $this->request();

        if ($request->attributes->has(self::CACHE_KEY)) {
            /** @var TahunAjaran|null */
            return $request->attributes->get(self::CACHE_KEY);
        }

        $periode = $this->resolve($request);
        $request->attributes->set(self::CACHE_KEY, $periode);

        return $periode;
    }

    public function id(): ?string
    {
        return $this->get()?->id;
    }

    /**
     * Apakah periode aktif adalah default (false bila belum ada periode sama sekali).
     */
    public function isDefault(): bool
    {
        $active = $this->get();

        return $active !== null && $active->is_default;
    }

    public function canSwitch(?User $user): bool
    {
        return $user?->can('switch', TahunAjaran::class) ?? false;
    }

    /**
     * Simpan pilihan di sesi. Otorisasi dilakukan pemanggil (policy `switch`).
     */
    public function switchTo(TahunAjaran $tahunAjaran): void
    {
        $this->request()->session()->put(self::SESSION_KEY, $tahunAjaran->id);
        $this->forget();
    }

    /**
     * Kembali ke default.
     */
    public function reset(): void
    {
        $this->request()->session()->forget(self::SESSION_KEY);
        $this->forget();
    }

    public function forget(): void
    {
        $this->request()->attributes->remove(self::CACHE_KEY);
    }

    /**
     * Prop Inertia bersama `periode` (null untuk tamu). Daftar pilihan hanya untuk yang boleh pindah.
     *
     * @return array{active: array{id: string, nama: string, is_default: bool}|null, is_default: bool, can_switch: bool, can_manage: bool, options: list<array{id: string, nama: string, is_default: bool}>}|null
     */
    public function sharedProps(): ?array
    {
        $user = $this->user();

        if (! $user) {
            return null;
        }

        $active = $this->get();
        $canSwitch = $this->canSwitch($user);

        return [
            'active' => $active?->toSummary(),
            'is_default' => $active !== null && $active->is_default,
            'can_switch' => $canSwitch,
            'can_manage' => $user->can('viewAny', TahunAjaran::class),
            'options' => $canSwitch
                ? array_values($this->tahunAjaran->options()->map(fn (TahunAjaran $t) => $t->toSummary())->all())
                : [],
        ];
    }

    protected function resolve(Request $request): ?TahunAjaran
    {
        $user = $this->user();

        if ($user && $request->hasSession() && $this->canSwitch($user)) {
            $chosen = $request->session()->get(self::SESSION_KEY);

            if (is_string($chosen) && $chosen !== '') {
                $periode = $this->tahunAjaran->find($chosen);

                if ($periode) {
                    return $periode;
                }

                // Periode pilihan sudah dihapus: kembali ke default dan buang pilihan lama.
                $request->session()->forget(self::SESSION_KEY);
            }
        }

        return $this->tahunAjaran->default();
    }

    protected function user(): ?User
    {
        $user = Auth::user();

        return $user instanceof User ? $user : null;
    }

    protected function request(): Request
    {
        return request();
    }
}
