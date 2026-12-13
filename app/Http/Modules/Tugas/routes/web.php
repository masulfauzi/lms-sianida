<?php

use App\Http\Modules\Tugas\Controllers\AssignmentController;
use App\Http\Modules\Tugas\Controllers\GradingController;
use App\Http\Modules\Tugas\Controllers\SubmissionController;
use Illuminate\Support\Facades\Route;

// Middleware web + auth + verified dipasang otomatis oleh ModuleServiceProvider.
// Otorisasi per aksi lewat AssignmentPolicy/SubmissionPolicy (permission tugas.* + aturan tampil course).
// Unduh lampiran (berkas tugas dan jawaban) ada di core: route lampiran.unduh (routes/web.php).
Route::name('tugas.')->group(function () {
    Route::prefix('course/{course}')->whereUuid('course')->scopeBindings()->group(function () {
        Route::get('/section/{section}/tugas/create', [AssignmentController::class, 'create'])->name('create')->whereUuid('section');
        Route::post('/section/{section}/tugas', [AssignmentController::class, 'store'])->name('store')->whereUuid('section');
        Route::get('/tugas-terhapus', [AssignmentController::class, 'trashed'])->name('terhapus');
        Route::get('/rekap-tugas', [GradingController::class, 'recap'])->name('rekap');
        Route::get('/rekap-tugas/excel', [GradingController::class, 'exportRecap'])->name('rekap.excel');
    });

    Route::patch('/tugas/{assignment}/restore', [AssignmentController::class, 'restore'])->name('restore')->withTrashed()->whereUuid('assignment');

    Route::prefix('tugas/{assignment}')->whereUuid('assignment')->group(function () {
        Route::get('/', [AssignmentController::class, 'show'])->name('show');
        Route::get('/edit', [AssignmentController::class, 'edit'])->name('edit');
        Route::put('/', [AssignmentController::class, 'update'])->name('update');
        Route::delete('/', [AssignmentController::class, 'destroy'])->name('destroy');
        Route::patch('/terbit', [AssignmentController::class, 'setPublished'])->name('terbit');
        Route::patch('/pindah', [AssignmentController::class, 'move'])->name('pindah');
        Route::delete('/lampiran/{attachment}', [AssignmentController::class, 'destroyFile'])->name('lampiran.destroy')->whereUuid('attachment')->scopeBindings();

        // Siswa: simpan draf / kumpulkan (multipart, termasuk lepas berkas lewat hapus_berkas[]).
        Route::post('/jawaban', [SubmissionController::class, 'save'])->name('jawaban.simpan');

        // Guru/admin: tracking dan penilaian.
        Route::get('/tracking', [GradingController::class, 'tracking'])->name('tracking');
        Route::get('/jawaban/{siswa}', [GradingController::class, 'submission'])->name('jawaban.show')->whereUuid('siswa');
        Route::put('/nilai/{siswa}', [GradingController::class, 'grade'])->name('nilai')->whereUuid('siswa');
        Route::patch('/kembalikan/{siswa}', [GradingController::class, 'returnForRevision'])->name('kembalikan')->whereUuid('siswa');
    });
});
