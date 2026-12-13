<?php

namespace App\Http\Modules\Course\Policies;

use App\Enums\Role;
use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Services\CourseService;
use App\Http\Modules\Periode\Services\PeriodeAktif;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Ditemukan otomatis oleh policy guesser modul (Models\X => Policies\XPolicy).
 *
 * Course yang tidak terlihat oleh pengguna (aturan "tampil" di CourseService) dijawab 404,
 * termasuk lewat URL langsung, agar keberadaannya tidak bocor. Terlihat tetapi tidak boleh
 * dikelola dijawab 403.
 */
class CoursePolicy
{
    public function __construct(protected CourseService $courses, protected PeriodeAktif $periode) {}

    public function viewAny(User $user): bool
    {
        return $user->can('course.lihat');
    }

    public function view(User $user, Course $course): Response
    {
        if (! $user->can('course.lihat')) {
            return Response::deny();
        }

        return $this->courses->isVisibleTo($user, $course) ? Response::allow() : Response::denyAsNotFound();
    }

    public function create(User $user): bool
    {
        return $user->can('course.tambah') && $this->periode->id() !== null;
    }

    /**
     * Admin wajib memilih guru pengampu saat membuat course; guru otomatis menjadi pengampu.
     */
    public function assignGuru(User $user): bool
    {
        return $user->can('course.semua');
    }

    public function update(User $user, Course $course): Response
    {
        return $this->manage($user, $course, 'course.ubah');
    }

    public function manageMembers(User $user, Course $course): Response
    {
        return $this->manage($user, $course, 'course.anggota');
    }

    public function manageSections(User $user, Course $course): Response
    {
        return $this->manage($user, $course, 'course.section');
    }

    /**
     * Salin course ke tahun ajaran lain: guru course dan admin (permission course.salin).
     */
    public function copy(User $user, Course $course): Response
    {
        return $this->manage($user, $course, 'course.salin');
    }

    public function delete(User $user, Course $course): Response
    {
        return $this->manage($user, $course, 'course.hapus');
    }

    public function viewTrashed(User $user): bool
    {
        return $user->can('course.pulihkan');
    }

    /**
     * Course terhapus hanya bisa dipulihkan dari periode aktif sesi yang sama.
     */
    public function restore(User $user, Course $course): bool
    {
        return $user->can('course.pulihkan')
            && $course->trashed()
            && $course->tahun_ajaran_id === $this->periode->id();
    }

    /**
     * Bergabung dengan kode: hanya akun berperan siswa.
     */
    public function join(User $user): bool
    {
        return $user->can('course.gabung') && $user->hasRole(Role::Siswa->value);
    }

    protected function manage(User $user, Course $course, string $permission): Response
    {
        if (! $user->can('course.lihat')) {
            return Response::deny();
        }

        if (! $this->courses->isVisibleTo($user, $course)) {
            return Response::denyAsNotFound();
        }

        return $this->courses->canManage($user, $course, $permission) ? Response::allow() : Response::deny();
    }
}
