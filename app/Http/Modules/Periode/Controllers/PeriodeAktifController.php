<?php

namespace App\Http\Modules\Periode\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Modules\Periode\Models\TahunAjaran;
use App\Http\Modules\Periode\Requests\SwitchPeriodeRequest;
use App\Http\Modules\Periode\Services\PeriodeAktif;
use App\Http\Modules\Periode\Services\TahunAjaranService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Pindah periode aktif di sesi sendiri (guru/admin) dan kembali ke default.
 */
class PeriodeAktifController extends Controller
{
    public function __construct(
        protected PeriodeAktif $periodeAktif,
        protected TahunAjaranService $tahunAjaran,
    ) {}

    public function update(SwitchPeriodeRequest $request): RedirectResponse
    {
        $tahunAjaran = $this->tahunAjaran->find($request->string('tahun_ajaran_id')->toString());

        abort_if($tahunAjaran === null, 404);

        $this->periodeAktif->switchTo($tahunAjaran);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $tahunAjaran->is_default
                ? "Periode aktif: {$tahunAjaran->nama} (default)."
                : "Periode aktif: {$tahunAjaran->nama} (bukan default).",
        ]);

        return back();
    }

    public function destroy(): RedirectResponse
    {
        Gate::authorize('switch', TahunAjaran::class);

        $this->periodeAktif->reset();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Periode aktif kembali ke default.']);

        return back();
    }
}
