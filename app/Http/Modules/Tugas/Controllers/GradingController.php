<?php

namespace App\Http\Modules\Tugas\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Models\CourseSection;
use App\Http\Modules\Course\Services\CourseService;
use App\Http\Modules\Course\Support\CoursePresenter;
use App\Http\Modules\Tugas\Models\Assignment;
use App\Http\Modules\Tugas\Requests\GradeRequest;
use App\Http\Modules\Tugas\Services\AssignmentTrackingService;
use App\Http\Modules\Tugas\Services\RecapExportService;
use App\Http\Modules\Tugas\Services\SubmissionService;
use App\Http\Modules\Tugas\Support\AssignmentPresenter;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Exporter;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Tracking per tugas, jawaban satu siswa, menilai, mengembalikan, dan rekap course (juga unduh Excel)
 * (AssignmentPolicy::grade / viewRecap: guru course atau admin dengan tugas.nilai).
 * {siswa} harus anggota siswa aktif course; selain itu 404.
 */
class GradingController extends Controller
{
    public function __construct(
        protected AssignmentTrackingService $tracking,
        protected SubmissionService $submissions,
        protected CourseService $courses,
    ) {}

    public function tracking(Assignment $assignment): Response
    {
        Gate::authorize('grade', $assignment);

        [$section, $course] = $this->context($assignment);

        return Inertia::render('Tugas::Tracking', [
            'course' => CoursePresenter::summary($course),
            'section' => ['id' => $section->id, 'judul' => $section->judul],
            'assignment' => [
                'id' => $assignment->id,
                'judul' => $assignment->judul,
                'terbit' => $assignment->terbit,
                'cara_kumpul' => $assignment->cara_kumpul->value,
                'cara_kumpul_label' => $assignment->cara_kumpul->label(),
                'tenggat' => $assignment->tenggat?->toIso8601String(),
                'nilai_maks' => $assignment->nilai_maks,
            ],
            ...$this->tracking->forAssignment($assignment, $course),
        ]);
    }

    public function submission(Assignment $assignment, User $siswa): Response
    {
        Gate::authorize('grade', $assignment);

        [$section, $course] = $this->context($assignment);
        $this->ensureMember($siswa, $course);

        $submission = $this->submissions->find($assignment, $siswa)?->load(['attachments', 'grader:id,name']);
        $assignment->load('attachments');

        return Inertia::render('Tugas::Submission', [
            'course' => CoursePresenter::summary($course),
            'section' => ['id' => $section->id, 'judul' => $section->judul],
            'assignment' => AssignmentPresenter::detail($assignment),
            'siswa' => ['id' => $siswa->id, 'name' => $siswa->name, 'email' => $siswa->email],
            'submission' => $submission ? AssignmentPresenter::forGrader($submission) : null,
        ]);
    }

    public function grade(GradeRequest $request, Assignment $assignment, User $siswa): RedirectResponse
    {
        [, $course] = $this->context($assignment);
        $this->ensureMember($siswa, $course);

        /** @var User $actor */
        $actor = $request->user();
        $umpanBalik = $request->input('umpan_balik');

        $this->submissions->grade($assignment, $siswa, $actor, (float) $request->input('nilai'), is_string($umpanBalik) ? $umpanBalik : null);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Nilai {$siswa->name} disimpan."]);

        return back();
    }

    public function returnForRevision(GradeRequest $request, Assignment $assignment, User $siswa): RedirectResponse
    {
        [, $course] = $this->context($assignment);
        $this->ensureMember($siswa, $course);

        /** @var User $actor */
        $actor = $request->user();

        $this->submissions->returnForRevision($assignment, $siswa, $actor, $request->string('umpan_balik')->toString());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Jawaban {$siswa->name} dikembalikan untuk revisi."]);

        return back();
    }

    public function recap(Request $request, Course $course): Response
    {
        Gate::authorize('viewRecap', [Assignment::class, $course]);

        /** @var User $actor */
        $actor = $request->user();

        return Inertia::render('Tugas::Recap', [
            'course' => CoursePresenter::summary($course),
            ...$this->tracking->recap($course),
            'can' => AssignmentController::courseAbilities($actor, $course),
        ]);
    }

    /**
     * Unduh rekap nilai sebagai .xlsx; otorisasi sama persis dengan halaman rekap.
     */
    public function exportRecap(Course $course, RecapExportService $export, Exporter $excel): BinaryFileResponse
    {
        Gate::authorize('viewRecap', [Assignment::class, $course]);

        $at = now();

        return $excel->download($export->build($course, $at), $export->fileName($course, $at));
    }

    protected function ensureMember(User $siswa, Course $course): void
    {
        abort_unless($this->courses->isSiswaMember($siswa, $course), 404);
    }

    /**
     * @return array{0: CourseSection, 1: Course}
     */
    protected function context(Assignment $assignment): array
    {
        $assignment->loadMissing('section.course');
        $section = $assignment->section;
        $course = $section?->course;
        abort_if(! $section || ! $course, 404);

        return [$section, $course];
    }
}
