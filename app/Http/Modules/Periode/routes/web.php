<?php

use App\Http\Modules\Periode\Controllers\PeriodeAktifController;
use App\Http\Modules\Periode\Controllers\TahunAjaranController;
use Illuminate\Support\Facades\Route;

// Middleware web + auth + verified dipasang otomatis oleh ModuleServiceProvider.
// Otorisasi per aksi lewat TahunAjaranPolicy (permission periode.*).
Route::prefix('periode')->name('periode.')->group(function () {
    Route::get('/', [TahunAjaranController::class, 'index'])->name('index');
    Route::get('/create', [TahunAjaranController::class, 'create'])->name('create');
    Route::post('/', [TahunAjaranController::class, 'store'])->name('store');
    Route::get('/{tahunAjaran}/edit', [TahunAjaranController::class, 'edit'])->name('edit');
    Route::put('/{tahunAjaran}', [TahunAjaranController::class, 'update'])->name('update');
    Route::patch('/{tahunAjaran}/default', [TahunAjaranController::class, 'setDefault'])->name('default');
    Route::delete('/{tahunAjaran}', [TahunAjaranController::class, 'destroy'])->name('destroy');
    Route::patch('/{tahunAjaran}/restore', [TahunAjaranController::class, 'restore'])->name('restore')->withTrashed();
});

// Periode aktif per sesi (guru/admin). POST/DELETE sehingga dilindungi CSRF.
Route::post('/periode-aktif', [PeriodeAktifController::class, 'update'])->name('periode-aktif.update');
Route::delete('/periode-aktif', [PeriodeAktifController::class, 'destroy'])->name('periode-aktif.destroy');
