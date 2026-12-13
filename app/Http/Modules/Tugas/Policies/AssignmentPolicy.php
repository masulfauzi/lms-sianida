<?php

namespace App\Http\Modules\Tugas\Policies;

use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Models\CourseSection;
use App\Http\Modules\Course\Services\CourseService;
use App\Http\Modules\Tugas\Models\Assignment;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Ditemukan otomatis (Models\Assignment => Policies\AssignmentPolicy).
 *
 * Mengikuti aturan tampil course (CourseService::isVisibleTo, termasuk periode aktif sesi):
 * - pengelola (guru course atau admin) melihat semua tugas, termasuk draf dan di periode lama;
 *   kelola tugas butuh tugas.kelola, menilai/tracking/rekap butuh tugas.nilai;
 * - siswa anggota hanya melihat tugas terbit di section yang tampil dan sudah dibuka, setelah
 *   dibuka_pada; mengumpulkan butuh tugas.kumpul dan tugas daring (bukan luring).
 *
 * Tidak boleh dilihat dijawab 404 (keberadaannya tidak bocor); terlihat tetapi tidak boleh 403.
 */
class AssignmentPolicy
{
    public function __construct(protected CourseService $courses) {}

    public function view(User $user, Assignment $assignment): Response
    {
        if (! $user->can('tugas.lihat')) {
            return Response::deny();
        }

        [$section, $course] = $this->context($assignment);

        if (! $section || ! $course || ! $this->courses->isVisibleTo($user, $course)) {
            return Response::denyAsNotFound();
        }

        if ($this->isStaff($user, $course)) {
            return Response::allow();
        }

        return $assignment->terbit && $section->isVisibleToSiswa() && $assignment->isOpened()
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    /**
     * Unduh berkas instruksi (route lampiran core): sama dengan melihat tugas.
     */
    public function downloadAttachments(User $user, Assignment $assignment): Response
    {
        return $this->view($user, $assignment);
    }

    /**
     * Mengumpulkan/menyimpan jawaban sendiri. Jendela waktu dan status diperiksa SubmissionService
     * (pesan validasi), bukan di sini.
     */
    public function submit(User $user, Assignment $assignment): Response
    {
        $view = $this->view($user, $assignment);

        if ($view->denied()) {
            return $view;
        }

        [, $course] = $this->context($assignment);

        return $course
            && $user->can('tugas.kumpul')
            && $this->courses->isSiswaMember($user, $course)
            && $assignment->cara_kumpul->isOnline()
            ? Response::allow()
            : Response::deny();
    }

    public function create(User $user, CourseSection $section): Response
    {
        $course = $section->course;

        return $course ? $this->manage($user, $course, 'tugas.kelola') : Response::denyAsNotFound();
    }

    public function update(User $user, Assignment $assignment): Response
    {
        return $this->manageAssignment($user, $assignment, 'tugas.kelola');
    }

    public function delete(User $user, Assignment $assignment): Response
    {
        return $this->manageAssignment($user, $assignment, 'tugas.kelola');
    }

    /**
     * Pulihkan: tugas terhapus yang section-nya masih aktif.
     */
    public function restore(User $user, Assignment $assignment): Response
    {
        if (! $assignment->trashed()) {
            return Response::denyAsNotFound();
        }

        return $this->manageAssignment($user, $assignment, 'tugas.kelola');
    }

    public function viewTrashed(User $user, Course $course): Response
    {
        return $this->manage($user, $course, 'tugas.kelola');
    }

    /**
     * Tracking, lihat jawaban, menilai, dan mengembalikan.
     */
    public function grade(User $user, Assignment $assignment): Response
    {
        return $this->manageAssignment($user, $assignment, 'tugas.nilai');
    }

    public function viewRecap(User $user, Course $course): Response
    {
        return $this->manage($user, $course, 'tugas.nilai');
    }

    /**
     * Guru course atau admin dengan salah satu permission pengelola tugas.
     */
    public function isStaff(User $user, Course $course): bool
    {
        return $this->courses->canManage($user, $course, 'tugas.kelola')
            || $this->courses->canManage($user, $course, 'tugas.nilai');
    }

    protected function manageAssignment(User $user, Assignment $assignment, string $permission): Response
    {
        [, $course] = $this->context($assignment);

        return $course ? $this->manage($user, $course, $permission) : Response::denyAsNotFound();
    }

    protected function manage(User $user, Course $course, string $permission): Response
    {
        if (! $this->courses->isVisibleTo($user, $course)) {
            return Response::denyAsNotFound();
        }

        if (! $user->can('tugas.lihat') || ! $user->can($permission)) {
            return Response::deny();
        }

        return $this->courses->canManage($user, $course, $permission) ? Response::allow() : Response::deny();
    }

    /**
     * Section dan course aktif tugas (null bila salah satunya terhapus).
     *
     * @return array{0: CourseSection|null, 1: Course|null}
     */
    public function context(Assignment $assignment): array
    {
        $assignment->loadMissing('section.course');
        $section = $assignment->section;

        return [$section, $section?->course];
    }
}
