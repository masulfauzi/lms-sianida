<?php

namespace App\Http\Modules\Materi;

use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Models\CourseSection;
use App\Http\Modules\Course\Services\CourseCopyService;
use App\Http\Modules\Course\Services\CourseSectionService;
use App\Http\Modules\Course\Services\SectionItemService;
use App\Http\Modules\Materi\Models\Material;
use App\Http\Modules\Materi\Notifications\MateriBaruNotification;
use App\Http\Modules\Materi\Support\MaterialCourseCopy;
use App\Http\Modules\Materi\Support\MaterialSectionItems;
use App\Models\User;
use App\Services\AttachmentService;
use App\Services\NotificationService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;
use Inertia\Inertia;

/**
 * Didaftarkan lewat "providers" di module.json. Semua kaitan ke Course dibuat dari sini
 * (Materi -> Course), sehingga Course tidak mengimpor kelas Materi.
 */
class MateriServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Lampiran materi: alias morph pendek "materi" (bukan nama kelas) di attachments.attachable_type.
        AttachmentService::registerAttachable(Material::MORPH_ALIAS, Material::class);

        // Materi ikut soft delete/pulih berantai bersama section-nya (lalu lampiran dan catatan baca).
        CourseSectionService::registerChildren(
            'materials',
            fn (CourseSection $section) => $section->hasMany(Material::class, 'section_id'),
        );

        // Materi tampil di halaman course, diurutkan bersama tugas lewat `urutan`.
        SectionItemService::register('Materi', MaterialSectionItems::class);

        // Isi materi ikut "Salin course" (Course tidak mengimpor kelas Materi).
        CourseCopyService::register('Materi', MaterialCourseCopy::class);

        // Jenis notifikasi milik Materi.
        NotificationService::registerType(MateriBaruNotification::type(), 'Materi baru', 'Saat materi baru terbit di course yang Anda ikuti.', ['siswa']);

        // Scheduler: umumkan materi yang baru terlihat siswa (tiap jam, tidak tumpang tindih).
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('materi:umumkan')->hourly()->withoutOverlapping();
        });

        // Kemampuan materi untuk slot di halaman course (tombol tambah materi, tab Progress).
        Inertia::share('materiCourse', function () {
            $user = request()->user();
            $course = request()->route('course');

            if (! $user instanceof User || ! $course instanceof Course) {
                return null;
            }

            return [
                'kelola' => $user->can('viewTrashed', [Material::class, $course]),
                'tracking' => $user->can('viewProgress', [Material::class, $course]),
            ];
        });
    }
}
