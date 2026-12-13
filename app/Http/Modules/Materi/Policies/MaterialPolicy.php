<?php

namespace App\Http\Modules\Materi\Policies;

use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Models\CourseSection;
use App\Http\Modules\Course\Services\CourseService;
use App\Http\Modules\Materi\Models\Material;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Ditemukan otomatis (Models\Material => Policies\MaterialPolicy).
 *
 * Mengikuti aturan tampil course (CourseService::isVisibleTo, termasuk periode aktif sesi):
 * - pengelola (guru course atau admin, permission materi.kelola) melihat dan mengelola semua materi,
 *   termasuk di periode lama;
 * - pengguna lain yang boleh melihat course (siswa anggota) hanya melihat materi terbit di section
 *   yang tampil dan sudah dibuka.
 *
 * Materi/course yang tidak boleh dilihat dijawab 404 (keberadaannya tidak bocor); terlihat tetapi
 * tidak boleh dikelola dijawab 403.
 */
class MaterialPolicy
{
    public function __construct(protected CourseService $courses) {}

    public function view(User $user, Material $material): Response
    {
        if (! $user->can('materi.lihat')) {
            return Response::deny();
        }

        [$section, $course] = $this->context($material);

        if (! $section || ! $course || ! $this->courses->isVisibleTo($user, $course)) {
            return Response::denyAsNotFound();
        }

        if ($this->courses->canManage($user, $course, 'materi.kelola')) {
            return Response::allow();
        }

        return $material->terbit && $section->isVisibleToSiswa() ? Response::allow() : Response::denyAsNotFound();
    }

    /**
     * Dipakai route unduh lampiran core (AttachmentPolicy): sama dengan melihat materi.
     */
    public function downloadAttachments(User $user, Material $material): Response
    {
        return $this->view($user, $material);
    }

    /**
     * Tandai selesai: hanya siswa anggota yang boleh melihat materi.
     */
    public function complete(User $user, Material $material): Response
    {
        $view = $this->view($user, $material);

        if ($view->denied()) {
            return $view;
        }

        [, $course] = $this->context($material);

        return $course && $this->courses->isSiswaMember($user, $course) ? Response::allow() : Response::deny();
    }

    public function create(User $user, CourseSection $section): Response
    {
        $course = $section->course;

        return $course ? $this->manage($user, $course, 'materi.kelola') : Response::denyAsNotFound();
    }

    public function update(User $user, Material $material): Response
    {
        return $this->manageMaterial($user, $material, 'materi.kelola');
    }

    public function delete(User $user, Material $material): Response
    {
        return $this->manageMaterial($user, $material, 'materi.kelola');
    }

    /**
     * Pulihkan: materi terhapus yang section-nya masih aktif.
     */
    public function restore(User $user, Material $material): Response
    {
        if (! $material->trashed()) {
            return Response::denyAsNotFound();
        }

        return $this->manageMaterial($user, $material, 'materi.kelola');
    }

    public function viewTrashed(User $user, Course $course): Response
    {
        return $this->manage($user, $course, 'materi.kelola');
    }

    public function viewTracking(User $user, Material $material): Response
    {
        return $this->manageMaterial($user, $material, 'materi.tracking');
    }

    public function viewProgress(User $user, Course $course): Response
    {
        return $this->manage($user, $course, 'materi.tracking');
    }

    protected function manageMaterial(User $user, Material $material, string $permission): Response
    {
        [, $course] = $this->context($material);

        return $course ? $this->manage($user, $course, $permission) : Response::denyAsNotFound();
    }

    protected function manage(User $user, Course $course, string $permission): Response
    {
        if (! $user->can('materi.lihat') || ! $user->can($permission)) {
            return $this->courses->isVisibleTo($user, $course) ? Response::deny() : Response::denyAsNotFound();
        }

        if (! $this->courses->isVisibleTo($user, $course)) {
            return Response::denyAsNotFound();
        }

        return $this->courses->canManage($user, $course, $permission) ? Response::allow() : Response::deny();
    }

    /**
     * Section dan course aktif materi (null bila salah satunya terhapus).
     *
     * @return array{0: CourseSection|null, 1: Course|null}
     */
    protected function context(Material $material): array
    {
        $material->loadMissing('section.course');
        $section = $material->section;

        return [$section, $section?->course];
    }
}
