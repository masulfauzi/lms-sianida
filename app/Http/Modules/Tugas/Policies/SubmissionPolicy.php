<?php

namespace App\Http\Modules\Tugas\Policies;

use App\Http\Modules\Course\Services\CourseService;
use App\Http\Modules\Tugas\Models\Assignment;
use App\Http\Modules\Tugas\Models\Submission;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Ditemukan otomatis (Models\Submission => Policies\SubmissionPolicy).
 *
 * Jawaban (dan berkasnya) hanya untuk siswa pemiliknya selama ia masih boleh melihat tugas dan masih
 * anggota siswa course, serta untuk guru course/admin yang boleh menilai tugas itu. Selain itu 404.
 */
class SubmissionPolicy
{
    public function __construct(protected CourseService $courses) {}

    public function view(User $user, Submission $submission): Response
    {
        $assignment = $submission->assignment;

        if (! $assignment instanceof Assignment) {
            return Response::denyAsNotFound();
        }

        $gate = Gate::forUser($user);

        if ($gate->allows('grade', $assignment)) {
            return Response::allow();
        }

        if ($submission->siswa_id !== $user->id || $gate->denies('view', $assignment)) {
            return Response::denyAsNotFound();
        }

        $course = $assignment->section?->course;

        return $course && $this->courses->isSiswaMember($user, $course) ? Response::allow() : Response::denyAsNotFound();
    }

    /**
     * Dipakai route unduh lampiran core (AttachmentPolicy).
     */
    public function downloadAttachments(User $user, Submission $submission): Response
    {
        return $this->view($user, $submission);
    }
}
