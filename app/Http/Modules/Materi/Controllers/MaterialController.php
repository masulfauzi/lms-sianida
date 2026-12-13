<?php

namespace App\Http\Modules\Materi\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Modules\Course\Models\Course;
use App\Http\Modules\Course\Models\CourseSection;
use App\Http\Modules\Course\Services\CourseService;
use App\Http\Modules\Course\Support\CoursePresenter;
use App\Http\Modules\Materi\Enums\MaterialType;
use App\Http\Modules\Materi\Models\Material;
use App\Http\Modules\Materi\Requests\MaterialActionRequest;
use App\Http\Modules\Materi\Requests\MaterialRequest;
use App\Http\Modules\Materi\Services\MaterialService;
use App\Http\Modules\Materi\Services\MaterialViewService;
use App\Http\Modules\Materi\Support\MaterialPresenter;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Halaman dan aksi materi. Otorisasi lewat MaterialPolicy (aturan tampil course + permission materi.*).
 */
class MaterialController extends Controller
{
    public function __construct(
        protected MaterialService $materials,
        protected MaterialViewService $views,
        protected CourseService $courses,
    ) {}

    public function create(Course $course, CourseSection $section): Response
    {
        Gate::authorize('create', [Material::class, $section]);

        return Inertia::render('Materi::Form', [
            ...$this->formProps($course, $section),
            'material' => null,
        ]);
    }

    public function store(MaterialRequest $request, Course $course, CourseSection $section): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        /** @var array{judul: string, jenis: string, isi?: string|null, url?: string|null, terbit?: bool} $data */
        $data = $request->safe()->except('berkas');

        $material = $this->materials->create($section, $actor, $data, $this->files($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => "Materi {$material->judul} ditambahkan."]);

        return to_route('course.show', $course);
    }

    public function show(Request $request, Material $material): Response
    {
        Gate::authorize('view', $material);

        /** @var User $actor */
        $actor = $request->user();
        [$section, $course] = $this->context($material);
        $isSiswa = $this->courses->isSiswaMember($actor, $course);

        // Siswa membuka materi: catat (idempoten). Guru/admin tidak dicatat.
        $view = $isSiswa ? $this->views->recordOpen($material, $actor) : null;

        $material->load('attachments');

        return Inertia::render('Materi::Show', [
            'course' => CoursePresenter::summary($course),
            'section' => ['id' => $section->id, 'judul' => $section->judul],
            'material' => MaterialPresenter::detail($material),
            'progress' => $view ? [
                'pertama_dibuka' => $view->pertama_dibuka->toIso8601String(),
                'selesai_pada' => $view->selesai_pada?->toIso8601String(),
            ] : null,
            'can' => [
                'update' => $actor->can('update', $material),
                'delete' => $actor->can('delete', $material),
                'tracking' => $actor->can('viewTracking', $material),
                'complete' => $isSiswa,
            ],
        ]);
    }

    public function edit(Material $material): Response
    {
        Gate::authorize('update', $material);

        [$section, $course] = $this->context($material);
        $material->load('attachments');

        return Inertia::render('Materi::Form', [
            ...$this->formProps($course, $section),
            'material' => MaterialPresenter::detail($material),
        ]);
    }

    public function update(MaterialRequest $request, Material $material): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        /** @var array{judul: string, isi?: string|null, url?: string|null, terbit?: bool} $data */
        $data = $request->safe()->except('berkas');

        $this->materials->update($material, $actor, $data, $this->files($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Materi disimpan.']);

        return to_route('materi.show', $material);
    }

    public function setPublished(MaterialActionRequest $request, Material $material): RedirectResponse
    {
        $this->materials->setPublished($material, $request->boolean('aktif'));

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $material->terbit ? 'Materi diterbitkan.' : 'Materi disembunyikan dari siswa (draf).',
        ]);

        return back();
    }

    public function move(MaterialActionRequest $request, Material $material): RedirectResponse
    {
        $this->materials->move($material, $request->string('arah')->toString());

        return back();
    }

    public function complete(MaterialActionRequest $request, Material $material): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $selesai = $request->boolean('aktif');

        $this->views->setCompleted($material, $actor, $selesai);

        Inertia::flash('toast', ['type' => 'success', 'message' => $selesai ? 'Materi ditandai selesai.' : 'Tanda selesai dibatalkan.']);

        return back();
    }

    public function destroy(Material $material): RedirectResponse
    {
        Gate::authorize('delete', $material);

        [, $course] = $this->context($material);
        $this->materials->delete($material);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Materi {$material->judul} dihapus."]);

        return to_route('course.show', $course);
    }

    public function trashed(Request $request, Course $course): Response
    {
        Gate::authorize('viewTrashed', [Material::class, $course]);

        /** @var User $actor */
        $actor = $request->user();

        return Inertia::render('Materi::Trashed', [
            'course' => CoursePresenter::summary($course),
            'items' => $this->materials->trashedIn($course)->map(fn (Material $m) => [
                'id' => $m->id,
                'judul' => $m->judul,
                'jenis_label' => $m->jenis->label(),
                'section' => $m->section?->judul,
                'deleted_at' => $m->deleted_at?->toIso8601String(),
            ])->values(),
            'can' => [
                'update' => $actor->can('update', $course),
                'manageMembers' => $actor->can('manageMembers', $course),
                'manageSections' => $actor->can('manageSections', $course),
                'delete' => $actor->can('delete', $course),
            ],
        ]);
    }

    public function restore(Material $material): RedirectResponse
    {
        Gate::authorize('restore', $material);

        $this->materials->restore($material);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Materi {$material->judul} dipulihkan."]);

        return back();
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
            'jenisOptions' => MaterialType::options(),
            'lampiran' => [
                'ekstensi' => $ekstensi,
                'maks_kb' => (int) config('lampiran.maks_kb'),
                'maks_per_unggah' => (int) config('lampiran.maks_per_unggah'),
            ],
        ];
    }

    /**
     * Section dan course aktif materi (policy sudah memastikan keduanya ada).
     *
     * @return array{0: CourseSection, 1: Course}
     */
    protected function context(Material $material): array
    {
        $material->loadMissing('section.course');
        $section = $material->section;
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
