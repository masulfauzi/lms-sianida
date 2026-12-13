<?php

namespace App\Http\Modules\Tugas;

use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Models\CourseSection;
use App\Http\Modules\Course\Services\CourseSectionService;
use App\Http\Modules\Course\Services\SectionItemService;
use App\Http\Modules\Tugas\Models\Assignment;
use App\Http\Modules\Tugas\Models\Submission;
use App\Http\Modules\Tugas\Services\AssignmentTrackingService;
use App\Http\Modules\Tugas\Support\AssignmentSectionItems;
use App\Models\User;
use App\Services\AttachmentService;
use Illuminate\Support\ServiceProvider;
use Inertia\Inertia;

/**
 * Didaftarkan lewat "providers" di module.json. Semua kaitan ke Course dan lampiran core dibuat dari
 * sini (Tugas -> Course), sehingga Course tidak mengimpor kelas Tugas. Tugas tidak mengenal Materi.
 */
class TugasServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Lampiran: alias morph pendek, bukan nama kelas, di attachments.attachable_type.
        AttachmentService::registerAttachable(Assignment::MORPH_ALIAS, Assignment::class);
        AttachmentService::registerAttachable(Submission::MORPH_ALIAS, Submission::class);

        // Tugas ikut soft delete/pulih berantai bersama section-nya (lalu jawaban dan lampiran).
        CourseSectionService::registerChildren(
            'assignments',
            fn (CourseSection $section) => $section->hasMany(Assignment::class, 'section_id'),
        );

        // Tugas tampil di halaman course, diurutkan bersama materi lewat `urutan`.
        SectionItemService::register('Tugas', AssignmentSectionItems::class);

        // Kemampuan tugas untuk slot di halaman course (tombol tambah tugas, tab rekap/terhapus).
        Inertia::share('tugasCourse', function () {
            $user = request()->user();
            $course = request()->route('course');

            if (! $user instanceof User || ! $course instanceof Course) {
                return null;
            }

            return [
                'kelola' => $user->can('viewTrashed', [Assignment::class, $course]),
                'nilai' => $user->can('viewRecap', [Assignment::class, $course]),
            ];
        });

        // Slot dashboard: tenggat terdekat (siswa) dan jawaban menunggu dinilai (guru/admin).
        Inertia::share('tugasDashboard', function () {
            $user = request()->user();

            if (! $user instanceof User || ! request()->routeIs('dashboard') || ! $user->can('tugas.lihat')) {
                return null;
            }

            $tracking = $this->app->make(AssignmentTrackingService::class);

            return [
                'tenggat' => $user->can('tugas.kumpul') && ! $user->can('tugas.nilai') ? $tracking->upcomingFor($user) : null,
                'menunggu' => $user->can('tugas.nilai') ? $tracking->toGradeFor($user) : null,
            ];
        });
    }
}
