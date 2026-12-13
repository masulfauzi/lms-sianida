<?php

namespace App\Http\Modules\Tugas\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Models\CourseSection;
use App\Http\Modules\Course\Services\CourseService;
use App\Http\Modules\Course\Support\CoursePresenter;
use App\Http\Modules\Tugas\Enums\CaraKumpul;
use App\Http\Modules\Tugas\Models\Assignment;
use App\Http\Modules\Tugas\Requests\AssignmentActionRequest;
use App\Http\Modules\Tugas\Requests\AssignmentRequest;
use App\Http\Modules\Tugas\Services\AssignmentService;
use App\Http\Modules\Tugas\Services\AssignmentTrackingService;
use App\Http\Modules\Tugas\Services\SubmissionService;
use App\Http\Modules\Tugas\Support\AssignmentPresenter;
use App\Models\Attachment;
use App\Models\User;
use App\Services\AttachmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Halaman dan aksi tugas untuk guru/admin (kelola) dan siswa (lihat). Otorisasi lewat
 * AssignmentPolicy (aturan tampil course + permission tugas.*).
 */
class AssignmentController extends Controller
{
    public function __construct(
        protected AssignmentService $assignments,
        protected SubmissionService $submissions,
        protected AssignmentTrackingService $tracking,
        protected CourseService $courses,
    ) {}

    public function create(Course $course, CourseSection $section): Response
    {
        Gate::authorize('create', [Assignment::class, $section]);

        return Inertia::render('Tugas::Form', [
            ...$this->formProps($course, $section),
            'assignment' => null,
        ]);
    }

    public function store(AssignmentRequest $request, Course $course, CourseSection $section): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $assignment = $this->assignments->create($section, $actor, $request->safe()->except('berkas'), $this->files($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => "Tugas {$assignment->judul} ditambahkan."]);

        return to_route('tugas.show', $assignment);
    }

    public function show(Request $request, Assignment $assignment): Response
    {
        Gate::authorize('view', $assignment);

        /** @var User $actor */
        $actor = $request->user();
        [$section, $course] = $this->context($assignment);
        $assignment->load('attachments');

        $canGrade = $actor->can('grade', $assignment);
        $canSubmit = $actor->can('submit', $assignment);
        $isSiswa = $this->courses->isSiswaMember($actor, $course);
        $submission = $isSiswa ? $this->submissions->find($assignment, $actor)?->load('attachments') : null;

        return Inertia::render('Tugas::Show', [
            'course' => CoursePresenter::summary($course),
            'section' => ['id' => $section->id, 'judul' => $section->judul],
            'assignment' => AssignmentPresenter::detail($assignment),
            'submission' => $submission ? AssignmentPresenter::forSiswa($submission) : null,
            'counts' => $canGrade ? $this->tracking->forAssignment($assignment, $course)['counts'] : null,
            'now' => now()->toIso8601String(),
            'can' => [
                'update' => $actor->can('update', $assignment),
                'grade' => $canGrade,
                'submit' => $canSubmit,
                'edit_jawaban' => $canSubmit && $this->submissions->canEdit($assignment, $submission),
                'siswa' => $isSiswa,
            ],
        ]);
    }

    public function edit(Assignment $assignment): Response
    {
        Gate::authorize('update', $assignment);

        [$section, $course] = $this->context($assignment);
        $assignment->load('attachments');

        return Inertia::render('Tugas::Form', [
            ...$this->formProps($course, $section),
            'assignment' => AssignmentPresenter::detail($assignment),
        ]);
    }

    public function update(AssignmentRequest $request, Assignment $assignment): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $this->assignments->update($assignment, $actor, $request->safe()->except('berkas'), $this->files($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Tugas disimpan.']);

        return to_route('tugas.show', $assignment);
    }

    public function setPublished(AssignmentActionRequest $request, Assignment $assignment): RedirectResponse
    {
        $this->assignments->setPublished($assignment, $request->boolean('aktif'));

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $assignment->terbit ? 'Tugas diterbitkan.' : 'Tugas disembunyikan dari siswa (draf).',
        ]);

        return back();
    }

    public function move(AssignmentActionRequest $request, Assignment $assignment): RedirectResponse
    {
        $this->assignments->move($assignment, $request->string('arah')->toString());

        return back();
    }

    public function destroy(Assignment $assignment): RedirectResponse
    {
        Gate::authorize('delete', $assignment);

        [, $course] = $this->context($assignment);
        $this->assignments->delete($assignment);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Tugas {$assignment->judul} dihapus."]);

        return to_route('course.show', $course);
    }

    /**
     * Lepas berkas instruksi. Route scoped: lampiran milik tugas lain menghasilkan 404.
     */
    public function destroyFile(Assignment $assignment, Attachment $attachment): RedirectResponse
    {
        Gate::authorize('update', $assignment);

        $this->assignments->removeFile($attachment);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Berkas {$attachment->nama_asli} dilepas."]);

        return back();
    }

    public function trashed(Request $request, Course $course): Response
    {
        Gate::authorize('viewTrashed', [Assignment::class, $course]);

        /** @var User $actor */
        $actor = $request->user();

        return Inertia::render('Tugas::Trashed', [
            'course' => CoursePresenter::summary($course),
            'items' => $this->assignments->trashedIn($course)->map(fn (Assignment $a) => [
                'id' => $a->id,
                'judul' => $a->judul,
                'cara_kumpul_label' => $a->cara_kumpul->label(),
                'section' => $a->section?->judul,
                'deleted_at' => $a->deleted_at?->toIso8601String(),
            ])->values(),
            'can' => $this->courseAbilities($actor, $course),
        ]);
    }

    public function restore(Assignment $assignment): RedirectResponse
    {
        Gate::authorize('restore', $assignment);

        $this->assignments->restore($assignment);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Tugas {$assignment->judul} dipulihkan."]);

        return back();
    }

    /**
     * @return array<string, bool>
     */
    public static function courseAbilities(User $actor, Course $course): array
    {
        return [
            'update' => $actor->can('update', $course),
            'manageMembers' => $actor->can('manageMembers', $course),
            'manageSections' => $actor->can('manageSections', $course),
            'delete' => $actor->can('delete', $course),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function formProps(Course $course, CourseSection $section): array
    {
        /** @var list<string> $ekstensi */
        $ekstensi = config('lampiran.ekstensi', []);

        return [
            'course' => CoursePresenter::summary($course),
            'section' => ['id' => $section->id, 'judul' => $section->judul],
            'caraOptions' => CaraKumpul::options(),
            'lampiran' => [
                'ekstensi' => $ekstensi,
                'maks_kb' => (int) config('lampiran.maks_kb'),
                'maks_per_unggah' => AttachmentService::maxFilesPerUpload(),
            ],
            'maksNilai' => AssignmentRequest::MAX_NILAI_MAKS,
        ];
    }

    /**
     * Section dan course aktif tugas (policy sudah memastikan keduanya ada).
     *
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

    /**
     * @return list<UploadedFile>
     */
    protected function files(Request $request): array
    {
        $files = $request->file('berkas');

        return is_array($files) ? array_values($files) : [];
    }
}
