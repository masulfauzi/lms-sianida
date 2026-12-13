<?php

namespace App\Http\Modules\Course\Support;

use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Models\CourseMember;
use App\Models\User;

/**
 * Bentuk data course untuk halaman Inertia (kartu dan ringkasan).
 */
final class CoursePresenter
{
    /**
     * Butuh relasi guruMembers.user, members (milik $user), dan siswa_count yang sudah dimuat.
     *
     * @return array{id: string, nama: string, kode: string|null, deskripsi: string|null, status: string, status_label: string, guru: list<string>, siswa_count: int, peran_saya: string|null, deleted_at: string|null}
     */
    public static function card(Course $course, User $user): array
    {
        /** @var CourseMember|null $mine */
        $mine = $course->members->firstWhere('user_id', $user->id);

        return [
            'id' => $course->id,
            'nama' => $course->nama,
            'kode' => $course->kode,
            'deskripsi' => $course->deskripsi,
            'status' => $course->status->value,
            'status_label' => $course->status->label(),
            'guru' => array_values($course->guruMembers
                ->map(fn (CourseMember $m) => (string) $m->user?->name)
                ->filter()
                ->all()),
            'siswa_count' => (int) $course->siswa_count,
            'peran_saya' => $mine?->peran->value,
            'deleted_at' => $course->deleted_at?->toIso8601String(),
        ];
    }

    /**
     * @return array{id: string, nama: string, kode: string|null, deskripsi: string|null, status: string, status_label: string}
     */
    public static function summary(Course $course): array
    {
        return [
            'id' => $course->id,
            'nama' => $course->nama,
            'kode' => $course->kode,
            'deskripsi' => $course->deskripsi,
            'status' => $course->status->value,
            'status_label' => $course->status->label(),
        ];
    }
}
