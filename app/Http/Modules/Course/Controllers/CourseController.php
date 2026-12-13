<?php

namespace App\Http\Modules\Course\Controllers;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Modules\Course\Enums\CourseStatus;
use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Models\CourseMember;
use App\Http\Modules\Course\Models\CourseSection;
use App\Http\Modules\Course\Requests\CourseRequest;
use App\Http\Modules\Course\Requests\ToggleRequest;
use App\Http\Modules\Course\Services\CourseCopyService;
use App\Http\Modules\Course\Services\CourseSectionService;
use App\Http\Modules\Course\Services\CourseService;
use App\Http\Modules\Course\Services\SectionItemService;
use App\Http\Modules\Course\Support\CoursePresenter;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class CourseController extends Controller
{
    public function __construct(
        protected CourseService $courses,
        protected CourseSectionService $sections,
        protected SectionItemService $sectionItems,
        protected CourseCopyService $copies,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Course::class);

        /** @var User $actor */
        $actor = $request->user();
        $trashed = $request->string('status')->toString() === 'deleted';

        if ($trashed) {
            Gate::authorize('viewTrashed', Course::class);
        }

        $search = $request->string('search')->trim()->limit(100, '')->toString();

        $items = $this->courses
            ->paginateFor($actor, $search, $trashed)
            ->through(fn (Course $course) => [
                ...CoursePresenter::card($course, $actor),
                'can' => ['restore' => $trashed && $actor->can('restore', $course)],
            ]);

        return Inertia::render('Course::Index', [
            'items' => $items,
            'filters' => ['search' => $search, 'status' => $trashed ? 'deleted' : null],
            'can' => [
                'create' => $actor->can('create', Course::class),
                'join' => $actor->can('join', Course::class),
                'viewTrashed' => $actor->can('viewTrashed', Course::class),
                'viewAll' => $actor->can('course.semua'),
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', Course::class);

        $assignGuru = $request->user()?->can('assignGuru', Course::class) ?? false;

        return Inertia::render('Course::Create', [
            'statuses' => CourseStatus::options(),
            'assignGuru' => $assignGuru,
            'gurus' => $assignGuru
                ? User::query()->active()->role(Role::Guru->value)->orderBy('name')->get(['id', 'name', 'email'])
                : [],
        ]);
    }

    public function store(CourseRequest $request): RedirectResponse
    {
        Gate::authorize('create', Course::class);

        /** @var User $actor */
        $actor = $request->user();
        /** @var array{nama: string, kode?: string|null, deskripsi?: string|null, status: string, guru_ids?: list<string>} $data */
        $data = $request->validated();

        $guruIds = $actor->can('assignGuru', Course::class) ? ($data['guru_ids'] ?? []) : [$actor->id];
        $course = $this->courses->create($actor, $data, $guruIds);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Course {$course->nama} berhasil dibuat."]);

        return to_route('course.show', $course);
    }

    public function show(Request $request, Course $course): Response
    {
        Gate::authorize('view', $course);

        /** @var User $actor */
        $actor = $request->user();
        $canManageSections = $actor->can('manageSections', $course);
        $sections = $this->sections->forCourse($course, $canManageSections);
        // Isi section (materi, tugas) dari modul hilir, diurutkan bersama lewat `urutan`.
        $items = $this->sectionItems->forSections($course, $sections, $actor);

        return Inertia::render('Course::Show', [
            'course' => [
                ...CoursePresenter::summary($course),
                'disalin_dari' => $actor->can('update', $course) ? $this->copiedFrom($course) : null,
                'guru' => array_values($course->guruMembers()->whereHas('user')->with('user:id,name')->get()
                    ->map(fn (CourseMember $m) => (string) $m->user?->name)->all()),
            ],
            'sections' => $sections
                ->map(fn (CourseSection $section) => [
                    'id' => $section->id,
                    'judul' => $section->judul,
                    'deskripsi' => $section->deskripsi,
                    'urutan' => $section->urutan,
                    'tampil' => $section->tampil,
                    'tampil_mulai' => $section->tampil_mulai?->toIso8601String(),
                    'terlihat_siswa' => $section->isVisibleToSiswa(),
                    'items' => $items[$section->id] ?? [],
                ])->values(),
            'can' => $this->courseAbilities($actor, $course),
        ]);
    }

    public function edit(Request $request, Course $course): Response
    {
        Gate::authorize('update', $course);

        /** @var User $actor */
        $actor = $request->user();

        return Inertia::render('Course::Settings', [
            'course' => [
                ...CoursePresenter::summary($course),
                'kode_gabung' => $course->kode_gabung,
                'gabung_aktif' => $course->gabung_aktif,
            ],
            'statuses' => CourseStatus::options(),
            'can' => $this->courseAbilities($actor, $course),
            'salin' => $actor->can('copy', $course) ? $this->copyForm($actor, $course) : null,
        ]);
    }

    public function update(CourseRequest $request, Course $course): RedirectResponse
    {
        Gate::authorize('update', $course);

        /** @var array{nama: string, kode?: string|null, deskripsi?: string|null, status: string} $data */
        $data = $request->validated();
        $this->courses->update($course, $data);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pengaturan course disimpan.']);

        return back();
    }

    public function regenerateJoinCode(Course $course): RedirectResponse
    {
        Gate::authorize('update', $course);

        $this->courses->regenerateJoinCode($course);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Kode gabung baru: {$course->kode_gabung}. Kode lama tidak berlaku lagi."]);

        return back();
    }

    public function setJoinEnabled(ToggleRequest $request, Course $course): RedirectResponse
    {
        Gate::authorize('update', $course);

        $this->courses->setJoinEnabled($course, $request->boolean('aktif'));

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $course->gabung_aktif ? 'Gabung dengan kode diaktifkan.' : 'Gabung dengan kode dimatikan.',
        ]);

        return back();
    }

    public function destroy(Course $course): RedirectResponse
    {
        Gate::authorize('delete', $course);

        $this->courses->delete($course);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Course {$course->nama} berhasil dihapus."]);

        return to_route('course.index');
    }

    public function restore(Course $course): RedirectResponse
    {
        Gate::authorize('restore', $course);

        $this->courses->restore($course);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Course {$course->nama} berhasil dipulihkan."]);

        return back();
    }

    /**
     * @return array{update: bool, manageMembers: bool, manageSections: bool, delete: bool, copy: bool}
     */
    protected function courseAbilities(User $actor, Course $course): array
    {
        return [
            'update' => $actor->can('update', $course),
            'manageMembers' => $actor->can('manageMembers', $course),
            'manageSections' => $actor->can('manageSections', $course),
            'delete' => $actor->can('delete', $course),
            'copy' => $actor->can('copy', $course),
        ];
    }

    /**
     * Data form "Salin ke tahun ajaran…": pilihan tujuan dengan pergeseran tanggalnya, dan guru (admin).
     *
     * @return array<string, mixed>
     */
    protected function copyForm(User $actor, Course $course): array
    {
        $assignGuru = $actor->can('assignGuru', Course::class);

        return [
            'tahun_ajaran' => $this->copies->periodeOf($course)?->nama,
            'options' => $this->copies->targetOptions($course),
            'assignGuru' => $assignGuru,
            'gurus' => $assignGuru
                ? User::query()->active()->role(Role::Guru->value)->orderBy('name')->get(['id', 'name', 'email'])
                : [],
            'pending' => $this->copies->isPending($course, $actor),
        ];
    }

    /**
     * Asal salinan (course bisa sudah dihapus): nama dan tahun ajarannya.
     *
     * @return array{nama: string, tahun_ajaran: string|null}|null
     */
    protected function copiedFrom(Course $course): ?array
    {
        $source = $course->copiedFrom()->with('tahunAjaran:id,nama')->first();

        return $source ? ['nama' => $source->nama, 'tahun_ajaran' => $source->tahunAjaran?->nama] : null;
    }
}
