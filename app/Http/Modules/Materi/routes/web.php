<?php

use App\Http\Modules\Materi\Controllers\MaterialAttachmentController;
use App\Http\Modules\Materi\Controllers\MaterialController;
use App\Http\Modules\Materi\Controllers\MaterialTrackingController;
use Illuminate\Support\Facades\Route;

// Middleware web + auth + verified dipasang otomatis oleh ModuleServiceProvider.
// Otorisasi per aksi lewat MaterialPolicy (permission materi.* + aturan tampil course).
// Unduh lampiran ada di core: route lampiran.unduh (routes/web.php).
Route::name('materi.')->group(function () {
    Route::prefix('course/{course}')->whereUuid('course')->scopeBindings()->group(function () {
        Route::get('/section/{section}/materi/create', [MaterialController::class, 'create'])->name('create')->whereUuid('section');
        Route::post('/section/{section}/materi', [MaterialController::class, 'store'])->name('store')->whereUuid('section');
        Route::get('/materi-terhapus', [MaterialController::class, 'trashed'])->name('terhapus');
        Route::get('/progress', [MaterialTrackingController::class, 'progress'])->name('progress');
    });

    Route::patch('/materi/{material}/restore', [MaterialController::class, 'restore'])->name('restore')->withTrashed()->whereUuid('material');

    Route::prefix('materi/{material}')->whereUuid('material')->scopeBindings()->group(function () {
        Route::get('/', [MaterialController::class, 'show'])->name('show');
        Route::get('/edit', [MaterialController::class, 'edit'])->name('edit');
        Route::put('/', [MaterialController::class, 'update'])->name('update');
        Route::delete('/', [MaterialController::class, 'destroy'])->name('destroy');
        Route::patch('/terbit', [MaterialController::class, 'setPublished'])->name('terbit');
        Route::patch('/pindah', [MaterialController::class, 'move'])->name('pindah');
        Route::patch('/selesai', [MaterialController::class, 'complete'])->name('selesai');
        Route::get('/tracking', [MaterialTrackingController::class, 'material'])->name('tracking');
        Route::post('/lampiran', [MaterialAttachmentController::class, 'store'])->name('lampiran.store');
        Route::delete('/lampiran/{attachment}', [MaterialAttachmentController::class, 'destroy'])->name('lampiran.destroy')->whereUuid('attachment');
    });
});
