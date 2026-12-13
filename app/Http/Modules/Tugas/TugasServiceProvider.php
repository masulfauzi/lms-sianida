<?php

namespace App\Http\Modules\Tugas;

use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Models\CourseSection;
use App\Http\Modules\Course\Services\CourseCopyService;
use App\Http\Modules\Course\Services\CourseSectionService;
use App\Http\Modules\Course\Services\SectionItemService;
use App\Http\Modules\Kalender\Services\CalendarService;
use App\Http\Modules\Tugas\Models\Assignment;
use App\Http\Modules\Tugas\Models\Submission;
use App\Http\Modules\Tugas\Notifications\JawabanMasukNotification;
use App\Http\Modules\Tugas\Notifications\NilaiKeluarNotification;
use App\Http\Modules\Tugas\Notifications\PengingatTenggatNotification;
use App\Http\Modules\Tugas\Notifications\TugasBaruNotification;
use App\Http\Modules\Tugas\Notifications\TugasDikembalikanNotification;
use App\Http\Modules\Tugas\Services\AssignmentTrackingService;
use App\Http\Modules\Tugas\Support\AssignmentCalendarEvents;
use App\Http\Modules\Tugas\Support\AssignmentCourseCopy;
use App\Http\Modules\Tugas\Support\AssignmentSectionItems;
use App\Models\User;
use App\Services\AttachmentService;
use App\Services\NotificationService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;
use Inertia\Inertia;

/**
 * Didaftarkan lewat "providers" di module.json. Semua kaitan ke Course, Kalender, dan lampiran core dibuat
 * dari sini (Tugas -> Course, Tugas -> Kalender), sehingga Course dan Kalender tidak mengimpor kelas Tugas.
 * Tugas tidak mengenal Materi.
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

        // Isi tugas ikut "Salin course" (Course tidak mengimpor kelas Tugas).
        CourseCopyService::register('Tugas', AssignmentCourseCopy::class);

        // Tenggat tugas tampil di halaman Kalender.
        CalendarService::register('Tugas', AssignmentCalendarEvents::class);

        // Jenis notifikasi milik Tugas (label untuk lonceng dan halaman Pengaturan > Notifikasi).
        NotificationService::registerType(TugasBaruNotification::type(), 'Tugas baru', 'Saat tugas baru terbit di course yang Anda ikuti.', ['siswa']);
        NotificationService::registerType(NilaiKeluarNotification::type(), 'Nilai keluar', 'Saat guru menilai tugas Anda.', ['siswa']);
        NotificationService::registerType(TugasDikembalikanNotification::type(), 'Tugas dikembalikan', 'Saat guru mengembalikan jawaban Anda untuk revisi.', ['siswa']);
        NotificationService::registerType(PengingatTenggatNotification::type(), 'Pengingat tenggat', 'Pengingat 24 jam dan 3 jam sebelum tenggat tugas yang belum Anda kumpulkan.', ['siswa']);
        NotificationService::registerType(JawabanMasukNotification::type(), 'Jawaban masuk', 'Ringkasan jawaban siswa yang masuk, satu notifikasi per tugas sampai dibaca.', ['guru']);

        // Scheduler (container `scheduler`, php artisan schedule:work): tiap jam, tidak tumpang tindih.
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('tugas:umumkan')->hourly()->withoutOverlapping();
            $schedule->command('tugas:pengingat-tenggat')->hourly()->withoutOverlapping();
        });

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
