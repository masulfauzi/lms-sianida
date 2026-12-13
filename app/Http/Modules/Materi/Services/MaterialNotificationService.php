<?php

namespace App\Http\Modules\Materi\Services;

use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Services\CourseService;
use App\Http\Modules\Materi\Jobs\AnnounceMaterial;
use App\Http\Modules\Materi\Models\Material;
use App\Http\Modules\Materi\Notifications\MateriBaruNotification;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Notifikasi "materi baru" (docs/RENCANA-FITUR-2.md Tahap B), tanpa sesi (antrean/scheduler).
 *
 * Materi diumumkan sekali (materials.diumumkan_pada diisi atomik) saat pertama kali terlihat siswa:
 * terbit, section tampil dan sudah dibuka, course terbit di tahun ajaran default. Terbit/buat-terbit
 * mengantrekan AnnounceMaterial; bila belum terlihat, pemindai tiap jam (materi:umumkan) mengumumkannya
 * setelah terlihat. Penerima: siswa anggota aktif (akun aktif, belum dihapus) saat diumumkan.
 */
class MaterialNotificationService
{
    public const int CHUNK = 200;

    public function __construct(protected CourseService $courses) {}

    public function queueAnnouncement(Material $material): void
    {
        if ($material->terbit && $material->diumumkan_pada === null) {
            AnnounceMaterial::dispatch($material->id)->afterCommit();
        }
    }

    /**
     * @return int jumlah penerima yang diproses (0 bila tidak diumumkan)
     */
    public function announce(string $materialId): int
    {
        return DB::transaction(function () use ($materialId) {
            $material = Material::query()->with('section.course')->find($materialId);
            $course = $material ? $this->openCourse($material) : null;

            if (! $material || ! $course) {
                return 0;
            }

            $claimed = Material::query()
                ->whereKey($material->id)
                ->whereNull('diumumkan_pada')
                ->update(['diumumkan_pada' => Date::now()]);

            if ($claimed !== 1) {
                return 0;
            }

            $notification = new MateriBaruNotification($material->id, $material->judul, $course->nama);
            $count = 0;

            $this->courses->activeSiswaQuery($course)->chunkById(self::CHUNK, function (Collection $users) use ($notification, &$count) {
                Notification::sendNow($users, $notification);
                $count += $users->count();
            });

            return $count;
        });
    }

    /**
     * @return int jumlah job yang diantrekan
     */
    public function queuePendingAnnouncements(): int
    {
        $ids = Material::query()
            ->where('terbit', true)
            ->whereNull('diumumkan_pada')
            ->whereIn('section_id', $this->courses->openSectionsQuery()->select('course_sections.id'))
            ->pluck('id');

        $ids->each(fn (string $id) => AnnounceMaterial::dispatch($id));

        return $ids->count();
    }

    /**
     * Course materi bila materi ini sekarang terlihat oleh siswa anggota, selain itu null.
     */
    public function openCourse(Material $material): ?Course
    {
        $section = $material->section;
        $course = $section?->course;

        if ($material->trashed() || ! $material->terbit || ! $section || ! $course) {
            return null;
        }

        return $section->isVisibleToSiswa() && $this->courses->isOpenToSiswa($course) ? $course : null;
    }
}
