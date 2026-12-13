<?php

use App\Http\Modules\Kalender\Controllers\CalendarController;
use Illuminate\Support\Facades\Route;

// Middleware web + auth + verified dipasang otomatis oleh ModuleServiceProvider.
// Permission kalender.lihat; setiap sumber kejadian menyaring sendiri sesuai aturan tampil modulnya.
Route::prefix('kalender')->name('kalender.')->controller(CalendarController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/kejadian', 'events')->name('kejadian');
});
