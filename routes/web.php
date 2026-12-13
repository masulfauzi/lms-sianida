<?php

use App\Http\Controllers\AttachmentController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');

    // Unduh lampiran (materi, tugas, jawaban); otorisasi per pemilik lewat AttachmentPolicy.
    Route::get('lampiran/{attachment}', [AttachmentController::class, 'download'])
        ->name('lampiran.unduh')
        ->whereUuid('attachment');
});

require __DIR__.'/settings.php';
