<?php

use App\Http\Modules\Course\Controllers\CourseController;
use App\Http\Modules\Course\Controllers\CourseCopyController;
use App\Http\Modules\Course\Controllers\CourseMemberController;
use App\Http\Modules\Course\Controllers\CourseSectionController;
use App\Http\Modules\Course\Controllers\JoinCourseController;
use Illuminate\Support\Facades\Route;

// Middleware web + auth + verified dipasang otomatis oleh ModuleServiceProvider.
// Otorisasi per aksi lewat CoursePolicy (permission course.* + keanggotaan + periode aktif).
Route::prefix('course')->name('course.')->group(function () {
    Route::get('/', [CourseController::class, 'index'])->name('index');
    Route::get('/create', [CourseController::class, 'create'])->name('create');
    Route::post('/', [CourseController::class, 'store'])->name('store');

    Route::get('/gabung', [JoinCourseController::class, 'create'])->name('gabung.create');
    Route::post('/gabung', [JoinCourseController::class, 'store'])->name('gabung.store');

    Route::patch('/{course}/restore', [CourseController::class, 'restore'])->name('restore')->withTrashed()->whereUuid('course');

    Route::prefix('/{course}')->whereUuid('course')->scopeBindings()->group(function () {
        Route::get('/', [CourseController::class, 'show'])->name('show');
        Route::get('/pengaturan', [CourseController::class, 'edit'])->name('edit');
        Route::put('/', [CourseController::class, 'update'])->name('update');
        Route::delete('/', [CourseController::class, 'destroy'])->name('destroy');
        Route::post('/kode-gabung', [CourseController::class, 'regenerateJoinCode'])->name('kode-gabung');
        Route::patch('/gabung-aktif', [CourseController::class, 'setJoinEnabled'])->name('gabung-aktif');
        Route::post('/salin', [CourseCopyController::class, 'store'])->name('salin');

        Route::get('/anggota', [CourseMemberController::class, 'index'])->name('anggota.index');
        Route::post('/anggota', [CourseMemberController::class, 'store'])->name('anggota.store');
        Route::delete('/anggota/{member}', [CourseMemberController::class, 'destroy'])->name('anggota.destroy')->whereUuid('member');

        Route::post('/section', [CourseSectionController::class, 'store'])->name('section.store');
        Route::put('/section/{section}', [CourseSectionController::class, 'update'])->name('section.update')->whereUuid('section');
        Route::patch('/section/{section}/tampil', [CourseSectionController::class, 'setVisible'])->name('section.tampil')->whereUuid('section');
        Route::patch('/section/{section}/pindah', [CourseSectionController::class, 'move'])->name('section.pindah')->whereUuid('section');
        Route::delete('/section/{section}', [CourseSectionController::class, 'destroy'])->name('section.destroy')->whereUuid('section');
    });
});
