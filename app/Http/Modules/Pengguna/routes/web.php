<?php

use App\Http\Modules\Pengguna\Controllers\UserController;
use Illuminate\Support\Facades\Route;

// Middleware web + auth + verified dipasang otomatis oleh ModuleServiceProvider.
// Otorisasi per aksi lewat UserPolicy (permission pengguna.*).
Route::prefix('pengguna')->name('pengguna.')->group(function () {
    Route::get('/', [UserController::class, 'index'])->name('index');
    Route::get('/create', [UserController::class, 'create'])->name('create');
    Route::post('/', [UserController::class, 'store'])->name('store');
    Route::get('/{user}/edit', [UserController::class, 'edit'])->name('edit');
    Route::put('/{user}', [UserController::class, 'update'])->name('update');
    Route::patch('/{user}/status', [UserController::class, 'updateStatus'])->name('status');
    Route::delete('/{user}', [UserController::class, 'destroy'])->name('destroy');
    Route::patch('/{user}/restore', [UserController::class, 'restore'])->name('restore')->withTrashed();
});
