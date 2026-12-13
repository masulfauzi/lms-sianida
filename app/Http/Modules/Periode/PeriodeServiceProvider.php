<?php

namespace App\Http\Modules\Periode;

use App\Http\Modules\Periode\Services\PeriodeAktif;
use Illuminate\Support\ServiceProvider;
use Inertia\Inertia;

/**
 * Didaftarkan lewat "providers" di module.json.
 */
class PeriodeServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Prop bersama `periode`: periode aktif, apakah default, boleh pindah, dan daftar pilihan.
        // Closure: hanya dievaluasi saat respons Inertia dibuat (dan dilewati pada partial reload lain).
        Inertia::share('periode', fn () => $this->app->make(PeriodeAktif::class)->sharedProps());
    }
}
