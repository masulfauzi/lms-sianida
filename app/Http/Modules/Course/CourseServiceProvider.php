<?php

namespace App\Http\Modules\Course;

use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Notifications\SalinanCourseNotification;
use App\Http\Modules\Course\Services\CourseService;
use App\Http\Modules\Course\Support\CoursePresenter;
use App\Http\Modules\Periode\Models\TahunAjaran;
use App\Http\Modules\Periode\Services\TahunAjaranService;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Support\ServiceProvider;
use Inertia\Inertia;

/**
 * Didaftarkan lewat "providers" di module.json.
 */
class CourseServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Course ikut soft delete/pulih berantai bersama tahun ajarannya. Course (hilir) yang
        // mendaftar ke Periode (hulu), sehingga Periode tidak mengimpor kelas Course.
        TahunAjaranService::registerChildren(
            'courses',
            fn (TahunAjaran $tahunAjaran) => $tahunAjaran->hasMany(Course::class, 'tahun_ajaran_id'),
        );

        // Jenis notifikasi milik Course: hasil "Salin course" untuk penggunanya.
        NotificationService::registerType(SalinanCourseNotification::type(), 'Salinan course', 'Saat salinan course yang Anda minta selesai atau gagal.', ['guru']);

        // Slot dashboard "Course saya": hanya dihitung di halaman dashboard.
        Inertia::share('courseSaya', function () {
            $user = request()->user();

            if (! $user instanceof User || ! request()->routeIs('dashboard') || ! $user->can('viewAny', Course::class)) {
                return null;
            }

            return [
                'semua' => $user->can('course.semua'),
                'items' => $this->app->make(CourseService::class)->latestFor($user)
                    ->map(fn (Course $course) => CoursePresenter::card($course, $user))
                    ->values()
                    ->all(),
            ];
        });
    }
}
