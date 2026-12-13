<?php

use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\NotificationController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');

    // Unduh lampiran (materi, tugas, jawaban); otorisasi per pemilik lewat AttachmentPolicy.
    Route::get('lampiran/{attachment}', [AttachmentController::class, 'download'])
        ->name('lampiran.unduh')
        ->whereUuid('attachment');

    // Pratinjau PDF berkas Office (Tahap E): otorisasi sama dengan unduh berkas aslinya.
    Route::get('lampiran/{attachment}/pratinjau', [AttachmentController::class, 'preview'])
        ->name('lampiran.pratinjau')
        ->whereUuid('attachment');
    Route::get('lampiran/{attachment}/pratinjau/status', [AttachmentController::class, 'previewStatus'])
        ->name('lampiran.pratinjau.status')
        ->middleware('throttle:60,1')
        ->whereUuid('attachment');

    // Notifikasi di aplikasi (lonceng); hanya milik pengguna yang login.
    Route::prefix('notifikasi')->name('notifikasi.')->controller(NotificationController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/terbaru', 'latest')->name('terbaru');
        Route::patch('/baca-semua', 'markAllRead')->name('baca-semua');
        Route::get('/{notification}/buka', 'open')->name('buka')->whereUuid('notification');
        Route::patch('/{notification}/baca', 'markRead')->name('baca')->whereUuid('notification');
    });
});

require __DIR__.'/settings.php';
